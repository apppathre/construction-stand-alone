<?php

namespace App\Controllers;

use App\Services\LaborPaymentService;
use App\Services\LabourWageService;
use App\Services\MasterCrudService;
use Config\Books;

/** Wage pay runs from muster attendance. */
class LabourWagesController extends BaseController
{
    public function index()
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        $crud      = new MasterCrudService();
        $projectId = (int) $this->request->getGet('project_id');
        $svc       = new LabourWageService();
        $rows      = $svc->listPayments($projectId > 0 ? $projectId : null);
        $total = $posted = 0.0;
        foreach ($rows as &$r) {
            $total += (float) $r['total_amount'];
            if (($r['status'] ?? '') === 'POSTED') {
                $posted += (float) $r['total_amount'];
            }
            $r['print_url'] = site_url('labourWages/print/' . (int) $r['id']);
        }
        unset($r);

        return $this->page('labor/wages', [
            'subtitle'    => 'Wage payments from muster days present',
            'rows'        => $rows,
            'trial'       => [
                'amount'  => round($total, 2),
                'paid'    => round($posted, 2),
                'balance' => round($total - $posted, 2),
            ],
            'projects'    => $crud->options('projects', "CONCAT(code, ' — ', name)", [], 'code ASC'),
            'projectId'   => $projectId,
            'cashLedgers' => $this->cashLedgerOptions(),
            'defaultCash' => (new LaborPaymentService())->defaultCashLedgerId(),
            'base'        => site_url('labourWages'),
            'canWrite'    => $this->can(self::ACL_WRITE),
        ]);
    }

    public function createFromMuster()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $projectId = (int) $this->request->getPost('project_id');
        $from      = (string) $this->request->getPost('period_from');
        $to        = (string) $this->request->getPost('period_to');
        $res       = (new LabourWageService())->createPayFromMuster($projectId, $from, $to, $this->userId());

        return $res['ok'] ? $this->jsonOk($res) : $this->jsonFail($res['message'] ?? 'Failed', 422);
    }

    public function confirm()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $id     = (int) $this->request->getPost('id');
        $cashId = (int) ($this->request->getPost('cash_ledger_id') ?: 0);
        if ($cashId <= 0) {
            $cashId = (new LaborPaymentService())->defaultCashLedgerId();
        }
        $res = (new LabourWageService())->confirmPay($id, $cashId, $this->userId());

        return $res['ok'] ? $this->jsonOk($res) : $this->jsonFail($res['message'] ?? 'Failed', 422);
    }

    public function print(int $id = 0)
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        $got = (new LabourWageService())->getPayment($id);
        if (! ($got['ok'] ?? false)) {
            return redirect()->to(site_url('labourWages'))->with('error', $got['message'] ?? 'Not found');
        }
        $org = $this->orgPrintHeader();

        return view('labor/print_wage', [
            'org'    => $org,
            'header' => $got['header'],
            'lines'  => $got['lines'],
        ]);
    }

    /** @return array<int,string> */
    private function cashLedgerOptions(): array
    {
        $out = [];
        $db  = db_connect();
        if (! $db->tableExists(Books::LEDGER_TABLE)) {
            return $out;
        }
        $b = $db->table(Books::LEDGER_TABLE)->where('is_active', 1)->groupStart();
        if ($db->fieldExists('account_kind', Books::LEDGER_TABLE)) {
            $b->whereIn('account_kind', ['cash', 'bank']);
        } else {
            $b->where('1 = 0', null, false);
        }
        if ($db->fieldExists('is_cash_bank', Books::LEDGER_TABLE)) {
            $b->orWhere('is_cash_bank', 1);
        }
        $b->orWhereIn('code', ['CASH', 'BANK'])->groupEnd()->orderBy('name');
        foreach ($b->get()->getResult() as $r) {
            $out[(int) $r->id] = $r->name . ' (' . $r->code . ')';
        }

        return $out;
    }

    /** @return array{name:string,address:string} */
    private function orgPrintHeader(): array
    {
        $specs = new \App\Services\OrgSpecService();

        return [
            'name'    => (string) ($specs->get('org_name', '') ?: $specs->get('company_name', 'Organisation')),
            'address' => (string) $specs->get('org_address', ''),
        ];
    }
}
