<?php

namespace App\Controllers;

use App\Services\AccountMoneyService;

class AccountBulkController extends BaseController
{
    public function receipt()
    {
        return $this->desk('receipt');
    }

    public function payment()
    {
        return $this->desk('payment');
    }

    private function desk(string $kind)
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        $svc = new AccountMoneyService();

        return $this->page('accounts/bulk', [
            'title'    => $kind === 'receipt' ? 'Bulk receipt' : 'Bulk payment',
            'subtitle' => 'One money voucher per party row against cash/bank (same log as single vouchers).',
            'icon'     => 'bi-list-check',
            'kind'     => $kind,
            'ledgers'  => $svc->ledgerOptions(false),
            'cashBank' => $svc->ledgerOptions(true),
            'canWrite' => $this->can(self::ACL_WRITE),
            'base'     => site_url($kind === 'receipt' ? 'accountBulkReceipt' : 'accountBulkPayment'),
        ]);
    }

    public function receiptSave()
    {
        return $this->save('receipt');
    }

    public function paymentSave()
    {
        return $this->save('payment');
    }

    private function save(string $kind)
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $date = (string) $this->request->getPost('voucher_date');
        $cash = (int) $this->request->getPost('cash_ledger_id');
        $raw  = $this->request->getPost('rows');
        $rows = is_string($raw) ? (json_decode($raw, true) ?: []) : (array) $raw;
        $res  = (new AccountMoneyService())->saveBulk($kind, $date, $cash, $rows, $this->userId());

        return ($res['ok'] ?? false) ? $this->jsonOk($res) : $this->jsonFail($res['message'] ?? 'Failed', 422);
    }
}
