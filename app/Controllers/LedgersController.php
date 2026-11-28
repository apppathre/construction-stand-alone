<?php

namespace App\Controllers;

use App\Services\LedgerMasterService;

class LedgersController extends BaseController
{
    public function index()
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }

        return $this->page('accounts/ledgers', [
            'title'       => 'Ledgers',
            'subtitle'    => 'Chart of accounts — Bank, UPI, Cash, TDS and general books. Opening lives on the ledger; movements are ledger_entries only.',
            'icon'        => 'bi-bookmark',
            'rows'        => (new LedgerMasterService())->list(),
            'kinds'       => LedgerMasterService::KINDS,
            'tdsSections' => LedgerMasterService::TDS_SECTIONS,
            'canWrite'    => $this->can(self::ACL_WRITE),
        ]);
    }

    public function get(int $id)
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }
        $row = (new LedgerMasterService())->get($id);
        if ($row === null) {
            return $this->jsonFail('Ledger not found.', 404);
        }
        $kind = (string) ($row['account_kind'] ?? 'general');
        if ($kind === '' || $kind === 'general') {
            if (! empty($row['is_cash_bank'])) {
                $code = strtoupper((string) ($row['code'] ?? ''));
                $kind = $code === 'CASH' ? 'cash' : 'bank';
            } else {
                $kind = 'general';
            }
        }
        $row['account_kind'] = $kind;

        return $this->jsonOk(['row' => $row]);
    }

    public function save()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $id  = (int) $this->request->getPost('id');
        $res = (new LedgerMasterService())->save($this->request->getPost(), $id ?: null);

        return ($res['ok'] ?? false) ? $this->jsonOk($res) : $this->jsonFail($res['message'] ?? 'Failed', 422);
    }
}
