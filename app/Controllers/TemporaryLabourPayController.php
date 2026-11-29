<?php

namespace App\Controllers;

use App\Services\LaborPaymentService;
use App\Services\MasterCrudService;
use App\Services\TemporaryLabourPayService;
use Config\Books;

/** Cash pays to temporary/casual labour not on the labourers master. */
class TemporaryLabourPayController extends BaseController
{
    public function index()
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        $crud      = new MasterCrudService();
        $projectId = (int) $this->request->getGet('project_id');
        $from      = (string) ($this->request->getGet('from') ?: date('Y-m-01'));
        $to        = (string) ($this->request->getGet('to') ?: date('Y-m-d'));
        $svc       = new TemporaryLabourPayService();
        $rows      = $svc->list($projectId > 0 ? $projectId : null, $from, $to);
        $total = $active = 0.0;
        foreach ($rows as $r) {
            $total += (float) $r['amount'];
            if (($r['status'] ?? '') === 'POSTED') {
                $active += (float) $r['amount'];
            }
        }

        return $this->page('labor/temporary_pay', [
            'title'       => 'Temporary Labour Pay',
            'subtitle'    => 'Cash to casual workers not on the labourers list — posts to Wage expense.',
            'icon'        => 'bi-person-plus',
            'rows'        => $rows,
            'trial'       => [
                'amount'  => round($total, 2),
                'paid'    => round($active, 2),
                'balance' => 0.0,
            ],
            'projects'    => $crud->options('projects', "CONCAT(code, ' — ', name)", [], 'code ASC'),
            'projectId'   => $projectId,
            'from'        => $from,
            'to'          => $to,
            'cashLedgers' => $this->cashLedgerOptions(),
            'defaultCash' => (new LaborPaymentService())->defaultCashLedgerId(),
            'base'        => site_url('temporaryLabourPay'),
            'canWrite'    => $this->can(self::ACL_WRITE),
        ]);
    }

    public function save()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $res = (new TemporaryLabourPayService())->saveAndPost($this->request->getPost(), $this->userId());

        return ($res['ok'] ?? false) ? $this->jsonOk($res) : $this->jsonFail($res['message'] ?? 'Failed', 422);
    }

    public function cancel()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $res = (new TemporaryLabourPayService())->cancel((int) $this->request->getPost('id'), $this->userId());

        return ($res['ok'] ?? false) ? $this->jsonOk($res) : $this->jsonFail($res['message'] ?? 'Failed', 422);
    }

    /** @return array<int,string> */
    private function cashLedgerOptions(): array
    {
        $out = [];
        $db  = db_connect();
        if (! $db->tableExists(Books::LEDGER_TABLE)) {
            return $out;
        }
        $b = $db->table(Books::LEDGER_TABLE)->where('is_active', 1)->orderBy('name');
        if ($db->fieldExists('is_cash_bank', Books::LEDGER_TABLE)) {
            $b->where('is_cash_bank', 1);
        }
        foreach ($b->get()->getResultArray() as $l) {
            $out[(int) $l['id']] = (string) $l['name'];
        }

        return $out;
    }
}
