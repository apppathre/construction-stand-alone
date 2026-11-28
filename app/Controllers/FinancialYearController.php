<?php

namespace App\Controllers;

use App\Services\FinancialYearService;
use App\Services\TransactionMasterService;

class FinancialYearController extends BaseController
{
    public function index()
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        $svc = new FinancialYearService();

        return $this->page('masters/financial_year', [
            'title'    => 'Financial Year',
            'subtitle' => 'Active year drives Transaction Master numbering and report defaults (day book, TB, P&L).',
            'icon'     => 'bi-calendar3',
            'rows'     => $svc->list(),
            'active'   => $svc->active(),
            'canWrite' => $this->can(self::ACL_WRITE),
        ]);
    }

    public function save()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $id  = (int) $this->request->getPost('id');
        $res = (new FinancialYearService())->save($this->request->getPost(), $id ?: null);

        return ($res['ok'] ?? false) ? $this->jsonOk($res) : $this->jsonFail($res['message'] ?? 'Failed', 422);
    }

    public function activate()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $id = (int) $this->request->getPost('id');
        $res = (new FinancialYearService())->activate($id, true);

        return ($res['ok'] ?? false) ? $this->jsonOk($res) : $this->jsonFail($res['message'] ?? 'Failed', 422);
    }

    public function createNext()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $res = (new FinancialYearService())->createNext(true);

        return ($res['ok'] ?? false) ? $this->jsonOk($res) : $this->jsonFail($res['message'] ?? 'Failed', 422);
    }
}
