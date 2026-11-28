<?php

namespace App\Controllers;

use App\Services\LaborKhataService;
use App\Services\LaborPaymentService;
use App\Services\OrgSpecService;

/**
 * Running-account / wage bills: gross - advance - retention = net payable; payments accumulate in paid_amount.
 */
class ContractorPaymentsController extends MasterController
{
    protected function cfg(): array
    {
        $projects = $this->crud->options('projects', "CONCAT(code, ' — ', name)", [], 'code ASC');
        $orders   = [];
        foreach (db_connect()->table('contractor_work_orders w')
            ->select("w.id, CONCAT(w.wo_number, ' — ', c.name, ' (', p.name, ')') AS label", false)
            ->join('contractors c', 'c.id = w.contractor_id', 'left')
            ->join('projects p', 'p.id = w.project_id', 'left')
            ->orderBy('w.id', 'desc')->get()->getResult() as $o) {
            $orders[(int) $o->id] = (string) $o->label;
        }

        return [
            'table'    => 'contractor_payments',
            'singular' => 'Bill',
            'subtitle' => 'RA / wage bills per work order. Gross defaults from unpaid khata when left blank.',
            'select'   => 'p.name AS project_name, c.name AS contractor_name, w.wo_number, '
                . '(t.net_payable - t.paid_amount) AS balance_due, '
                . 'IF(t.net_payable > 0, LEAST(100, t.paid_amount / t.net_payable * 100), 0) AS paid_pct',
            'joins'    => [
                ['projects p', 'p.id = t.project_id'],
                ['contractors c', 'c.id = t.contractor_id'],
                ['contractor_work_orders w', 'w.id = t.work_order_id'],
            ],
            'order'    => 't.bill_date DESC, t.id DESC',
            'number'   => ['column' => 'bill_no', 'series' => 'CP'],
            'filters'  => [['name' => 'project_id', 'label' => 'Project', 'column' => 't.project_id', 'options' => $projects]],
            'columns'  => [
                ['key' => 'bill_no', 'label' => 'Bill no.'],
                ['key' => 'bill_date', 'label' => 'Date'],
                ['key' => 'project_name', 'label' => 'Project'],
                ['key' => 'wo_number', 'label' => 'WO'],
                ['key' => 'contractor_name', 'label' => 'Contractor'],
                ['key' => 'gross_amount', 'label' => 'Gross', 'type' => 'money'],
                ['key' => 'advance_deducted', 'label' => 'Advance', 'type' => 'money'],
                ['key' => 'retention_held', 'label' => 'Retention', 'type' => 'money'],
                ['key' => 'net_payable', 'label' => 'Net', 'type' => 'money'],
                ['key' => 'paid_amount', 'label' => 'Paid', 'type' => 'money'],
                ['key' => 'balance_due', 'label' => 'Balance', 'type' => 'money'],
                ['key' => 'paid_pct', 'label' => 'Paid %', 'type' => 'progress'],
                ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
            ],
            'fields' => [
                ['name' => 'work_order_id', 'label' => 'Work order', 'type' => 'select', 'required' => true, 'options' => $orders],
                ['name' => 'bill_date', 'label' => 'Bill date', 'type' => 'date', 'required' => true, 'default' => date('Y-m-d')],
                ['name' => 'gross_amount', 'label' => 'Gross amount', 'type' => 'money', 'default' => 0, 'min' => 0, 'help' => 'Leave 0 to bill unpaid khata for this WO.'],
                ['name' => 'advance_deducted', 'label' => 'Advance deducted', 'type' => 'money', 'default' => 0, 'min' => 0],
                ['name' => 'retention_held', 'label' => 'Retention held', 'type' => 'money', 'null' => true, 'min' => 0, 'help' => 'Leave blank to use the work order retention %.'],
                ['name' => 'paid_amount', 'label' => 'Paid so far', 'type' => 'money', 'default' => 0, 'min' => 0],
            ],
            'rowActions' => [
                ['url' => 'pay', 'label' => 'Record payment', 'icon' => 'bi-cash-coin', 'prompt' => 'Amount paid now (₹)?'],
            ],
            'rowLinks' => [
                ['key' => 'print_url', 'label' => 'Print voucher', 'icon' => 'bi-printer'],
            ],
        ];
    }

    protected function afterRows(array $rows): array
    {
        foreach ($rows as &$r) {
            $r['print_url'] = site_url('contractorPayments/print/' . (int) $r['id']);
        }
        unset($r);

        return $rows;
    }

    protected function prepare(array $data, ?int $id, array $cfg): array|string
    {
        $wo = db_connect()->table('contractor_work_orders')->where('id', $data['work_order_id'])->get()->getRow();
        if ($wo === null) {
            return 'Work order not found.';
        }
        $data['contractor_id'] = (int) $wo->contractor_id;
        $data['project_id']    = (int) $wo->project_id;

        $specs = new OrgSpecService();
        if ($specs->bool('wage_requires_progress', false)) {
            $pb = db_connect()->table('work_progress_logs')->where('work_order_id', (int) $wo->id);
            if (db_connect()->fieldExists('approval_status', 'work_progress_logs')) {
                $pb->where('approval_status', 'APPROVED');
            }
            if (db_connect()->fieldExists('no_work', 'work_progress_logs')) {
                $pb->groupStart()->where('no_work', 0)->orWhere('no_work', null)->groupEnd();
            }
            if ($pb->countAllResults() === 0) {
                return 'Organisation settings require approved work progress on this work order before a wage / RA bill.';
            }
        }

        $gross = (float) $data['gross_amount'];
        if ($gross <= 0) {
            $gross = (new LaborKhataService())->unpaidKhataForWo((int) $wo->id);
            $data['gross_amount'] = $gross;
        }
        $advance = (float) $data['advance_deducted'];
        if ($gross <= 0) {
            return 'Gross amount must be greater than zero (no unpaid khata for this WO).';
        }
        $retention = $data['retention_held'];
        if ($retention === null) {
            $pct = (float) $wo->retention_percent;
            if ($pct <= 0) {
                $pct = $specs->float('retention_pct', 5.0);
            }
            $retention = round($gross * $pct / 100, 2);
        }
        $net = round($gross - $advance - (float) $retention, 2);
        if ($net < 0) {
            return 'Advance and retention cannot exceed the gross amount.';
        }
        $paid = (float) $data['paid_amount'];
        if ($paid > $net + 0.005) {
            return 'Paid amount cannot exceed the net payable (₹ ' . number_format($net, 2) . ').';
        }

        $data['retention_held'] = round((float) $retention, 2);
        $data['net_payable']    = $net;
        $data['status']         = $this->statusFor($net, $paid);

        return $data;
    }

    /** POST contractorPayments/pay  id, value = amount paid now; optional cash_ledger_id */
    public function pay()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $id     = (int) $this->request->getPost('id');
        $amount = (float) $this->request->getPost('value');
        $row    = $this->crud->get('contractor_payments', $id);
        if ($row === null) {
            return $this->jsonFail('Bill not found.', 404);
        }
        if ($amount <= 0) {
            return $this->jsonFail('Enter an amount greater than zero.', 422);
        }
        $paid = round((float) $row['paid_amount'] + $amount, 2);
        $net  = (float) $row['net_payable'];
        if ($paid > $net + 0.005) {
            return $this->jsonFail('Payment exceeds the balance due (₹ ' . number_format($net - (float) $row['paid_amount'], 2) . ').', 422);
        }

        $paySvc = new LaborPaymentService();
        $cashId = (int) ($this->request->getPost('cash_ledger_id') ?: 0);
        if ($cashId <= 0) {
            $cashId = $paySvc->defaultCashLedgerId();
        }
        if ($cashId <= 0) {
            return $this->jsonFail('Set a default cash/bank ledger in Org Settings before recording payment.', 422);
        }
        $partyId = $paySvc->ensureContractorLedger((int) $row['contractor_id']);
        if ($partyId <= 0) {
            return $this->jsonFail('Could not resolve contractor ledger.', 422);
        }

        $db = db_connect();
        $db->transBegin();
        try {
            $entry = $paySvc->recordPayment([
                'pay_date'        => date('Y-m-d'),
                'amount'          => $amount,
                'mode'            => (string) ($this->request->getPost('mode') ?: 'cash'),
                'cash_ledger_id'  => $cashId,
                'party_ledger_id' => $partyId,
                'source_type'     => 'CP',
                'source_id'       => $id,
                'narration'       => 'Contractor bill ' . ($row['bill_no'] ?? $id),
            ], $this->userId(), false);

            if (! ($entry['ok'] ?? false)) {
                throw new \RuntimeException($entry['message'] ?? 'Payment posting failed.');
            }

            $this->crud->save('contractor_payments', [
                'paid_amount' => $paid,
                'status'      => $this->statusFor($net, $paid),
            ], $id);
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();

            return $this->jsonFail($e->getMessage(), 422);
        }

        return $this->jsonOk(['message' => 'Payment recorded & posted. Balance ₹ ' . number_format($net - $paid, 2) . '.']);
    }

    public function print(int $id = 0)
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        $db  = db_connect();
        $bill = $db->table('contractor_payments t')
            ->select('t.*, p.name AS project_name, c.name AS contractor_name, w.wo_number')
            ->join('projects p', 'p.id = t.project_id', 'left')
            ->join('contractors c', 'c.id = t.contractor_id', 'left')
            ->join('contractor_work_orders w', 'w.id = t.work_order_id', 'left')
            ->where('t.id', $id)->get()->getRowArray();
        if (! $bill) {
            return redirect()->to(site_url('contractorPayments'))->with('error', 'Bill not found');
        }
        $specs = new OrgSpecService();
        $payments = (new LaborPaymentService())->entriesFor('CP', $id);

        return view('labor/print_contractor', [
            'org' => [
                'name'    => (string) ($specs->get('org_name', '') ?: $specs->get('company_name', 'Organisation')),
                'address' => (string) $specs->get('org_address', ''),
            ],
            'bill'     => $bill,
            'payments' => $payments,
        ]);
    }

    public function unpaidKhata()
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }
        $woId = (int) $this->request->getGet('work_order_id');

        return $this->jsonOk(['unpaid' => (new LaborKhataService())->unpaidKhataForWo($woId)]);
    }

    protected function statusFor(float $net, float $paid): string
    {
        if ($net > 0 && $paid >= $net - 0.005) {
            return 'PAID';
        }

        return $paid > 0 ? 'PARTIAL' : 'PENDING';
    }

    protected function summary(array $rows): array
    {
        $net = $paid = 0.0;
        foreach ($rows as $r) {
            $net  += (float) $r['net_payable'];
            $paid += (float) $r['paid_amount'];
        }

        return [
            ['label' => 'Net payable', 'value' => '₹ ' . number_format($net, 2)],
            ['label' => 'Paid', 'value' => '₹ ' . number_format($paid, 2)],
            ['label' => 'Balance due', 'value' => '₹ ' . number_format($net - $paid, 2)],
        ];
    }
}
