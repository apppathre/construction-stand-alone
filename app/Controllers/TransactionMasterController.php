<?php

namespace App\Controllers;

use App\Services\FinancialYearService;
use App\Services\TransactionMasterService;
use Config\TransactionMaster as TmConfig;

class TransactionMasterController extends BaseController
{
    public function index()
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        $fySvc = new FinancialYearService();
        $tm    = new TransactionMasterService();
        $fyId  = (int) ($this->request->getGet('fy_id') ?: $fySvc->activeId());
        $ready = $tm->readiness($fyId ?: null);

        return $this->page('masters/transaction_master', [
            'title'    => 'Transaction Master',
            'subtitle' => 'Number series per financial year. Seed all types, then edit prefix / template.',
            'icon'     => 'bi-hash',
            'years'    => $fySvc->list(),
            'fyId'     => $fyId,
            'rows'     => $tm->listForFy($fyId ?: null),
            'ready'    => $ready,
            'types'    => TmConfig::types(),
            'template' => TmConfig::defaultTemplate(),
            'canWrite' => $this->can(self::ACL_WRITE),
        ]);
    }

    public function save()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $id  = (int) $this->request->getPost('id');
        $res = (new TransactionMasterService())->save($this->request->getPost(), $id ?: null);

        return ($res['ok'] ?? false) ? $this->jsonOk($res) : $this->jsonFail($res['message'] ?? 'Failed', 422);
    }

    public function seedMissing()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $fyId = (int) ($this->request->getPost('fy_id') ?: 0);
        $n    = (new TransactionMasterService())->seedMissing($fyId ?: null);

        return $this->jsonOk(['message' => 'Seeded ' . $n . ' missing series.', 'added' => $n]);
    }
}
