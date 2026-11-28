<?php

namespace App\Controllers;

use App\Services\LaborKhataService;
use App\Services\LaborPaymentService;
use App\Services\LaborPeriodService;
use App\Services\MasterCrudService;

/**
 * Contractor self-service: period entry, summary, payment history (scoped by users.contractor_id).
 */
class ContractorPortalController extends BaseController
{
    public function index()
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        $cid = $this->contractorId();
        if ($cid <= 0) {
            return $this->page('labor/contractor_portal', [
                'subtitle' => 'Contractor portal',
                'error'    => 'Your login is not linked to a contractor. Ask admin to set Linked contractor on your user.',
                'tab'      => 'summary',
                'base'     => site_url('contractorPortal'),
            ]);
        }

        return redirect()->to(site_url('contractorPortal/entry'));
    }

    public function entry()
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        $cid = $this->contractorId();
        if ($cid <= 0) {
            return redirect()->to(site_url('contractorPortal'));
        }
        $periodSvc = new LaborPeriodService();
        $start     = (string) ($this->request->getGet('start') ?: date('Y-m-d'));
        try {
            $period = $periodSvc->resolvePeriod($start);
        } catch (\Throwable) {
            $period = $periodSvc->resolvePeriod(date('Y-m-d'));
            $start  = $period['from'];
        }
        $crud = new MasterCrudService();
        $projects = [];
        foreach (db_connect()->table('contractor_work_orders w')
            ->select('w.project_id, p.name, p.code')
            ->join('projects p', 'p.id = w.project_id')
            ->where('w.contractor_id', $cid)
            ->groupBy('w.project_id, p.name, p.code')
            ->get()->getResult() as $r) {
            $projects[(int) $r->project_id] = $r->code . ' — ' . $r->name;
        }
        $projectId = (int) ($this->request->getGet('project_id') ?: (array_key_first($projects) ?: 0));
        $orders = [];
        if ($projectId > 0) {
            foreach (db_connect()->table('contractor_work_orders')
                ->where(['contractor_id' => $cid, 'project_id' => $projectId])
                ->orderBy('id', 'DESC')->get()->getResultArray() as $o) {
                $orders[] = $o;
            }
        }
        $existing = [];
        if ($projectId > 0) {
            foreach (db_connect()->table('work_progress_logs')
                ->where([
                    'contractor_id' => $cid,
                    'project_id'    => $projectId,
                    'period_key'    => $period['period_key'],
                ])->get()->getResultArray() as $row) {
                $existing[$row['log_date']][] = $row;
            }
        }

        return $this->page('labor/contractor_portal', [
            'subtitle'  => 'My period entry',
            'tab'       => 'entry',
            'cid'       => $cid,
            'cadence'   => $periodSvc->cadence(),
            'period'    => $period,
            'start'     => $start,
            'projects'  => $projects,
            'projectId' => $projectId,
            'orders'    => $orders,
            'existing'  => $existing,
            'canWrite'  => $this->can(self::ACL_WRITE),
            'base'      => site_url('contractorPortal'),
        ]);
    }

    public function savePeriod()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $cid = $this->contractorId();
        if ($cid <= 0) {
            return $this->jsonFail('No contractor linked.', 403);
        }
        $raw = $this->request->getPost('days');
        if (is_string($raw)) {
            $raw = json_decode($raw, true) ?: [];
        }
        $payload = [
            'project_id'    => (int) $this->request->getPost('project_id'),
            'contractor_id' => $cid,
            'start_date'    => (string) $this->request->getPost('start_date'),
            'submit'        => (int) $this->request->getPost('submit') === 1,
            'days'          => is_array($raw) ? $raw : [],
        ];
        $res = (new LaborPeriodService())->savePeriodPack($payload, $this->userId());

        return $res['ok'] ? $this->jsonOk($res) : $this->jsonFail($res['message'], 422);
    }

    public function summary()
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        $cid = $this->contractorId();
        if ($cid <= 0) {
            return redirect()->to(site_url('contractorPortal'));
        }
        $from = (string) ($this->request->getGet('from') ?: date('Y-m-01'));
        $to   = (string) ($this->request->getGet('to') ?: date('Y-m-d'));
        $khata = (new LaborKhataService())->listLogs([
            'contractor_id' => $cid,
            'from'          => $from,
            'to'            => $to,
        ]);
        $approved = $logged = 0.0;
        foreach ($khata['rows'] as $r) {
            if (! empty($r['no_work'])) {
                continue;
            }
            $logged += (float) $r['amount'];
            if (($r['approval_status'] ?? '') === 'APPROVED') {
                $approved += (float) $r['amount'];
            }
        }
        $bills = db_connect()->table('contractor_payments')
            ->where('contractor_id', $cid)
            ->where('bill_date >=', $from)
            ->where('bill_date <=', $to)
            ->get()->getResultArray();
        $billed = $paid = 0.0;
        foreach ($bills as $b) {
            $billed += (float) $b['gross_amount'];
            $paid   += (float) $b['paid_amount'];
        }

        return $this->page('labor/contractor_portal', [
            'subtitle' => 'My summary',
            'tab'      => 'summary',
            'from'     => $from,
            'to'       => $to,
            'rows'     => $khata['rows'],
            'trial'    => [
                'amount'   => round($logged, 2),
                'approved' => round($approved, 2),
                'billed'   => round($billed, 2),
                'paid'     => round($paid, 2),
                'balance'  => round($approved - $paid, 2),
            ],
            'base' => site_url('contractorPortal'),
        ]);
    }

    public function payments()
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        $cid = $this->contractorId();
        if ($cid <= 0) {
            return redirect()->to(site_url('contractorPortal'));
        }
        $bills = db_connect()->table('contractor_payments t')
            ->select('t.*, p.name AS project_name, w.wo_number')
            ->join('projects p', 'p.id = t.project_id', 'left')
            ->join('contractor_work_orders w', 'w.id = t.work_order_id', 'left')
            ->where('t.contractor_id', $cid)
            ->orderBy('t.bill_date', 'DESC')
            ->limit(200)->get()->getResultArray();
        $paySvc = new LaborPaymentService();
        foreach ($bills as &$b) {
            $b['entries']   = $paySvc->entriesFor('CP', (int) $b['id']);
            $b['print_url'] = site_url('contractorPayments/print/' . (int) $b['id']);
        }
        unset($b);

        return $this->page('labor/contractor_portal', [
            'subtitle' => 'My payments',
            'tab'      => 'payments',
            'bills'    => $bills,
            'base'     => site_url('contractorPortal'),
        ]);
    }

    private function contractorId(): int
    {
        $uid = $this->userId();
        if ($uid <= 0 || ! db_connect()->fieldExists('contractor_id', 'users')) {
            return 0;
        }
        $row = db_connect()->table('users')->select('contractor_id, role')->where('id', $uid)->get()->getRow();
        if (! $row) {
            return 0;
        }
        // Admins can impersonate via ?contractor_id= for support
        if (strtoupper((string) $row->role) === 'ADMIN') {
            $q = (int) $this->request->getGet('contractor_id');

            return $q > 0 ? $q : (int) ($row->contractor_id ?? 0);
        }

        return (int) ($row->contractor_id ?? 0);
    }
}
