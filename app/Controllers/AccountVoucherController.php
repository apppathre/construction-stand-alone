<?php

namespace App\Controllers;

use App\Services\AccountMoneyService;
use App\Services\BooksPostingService;
use App\Services\OrgSpecService;

class AccountVoucherController extends BaseController
{
    /** Party ledger outstanding for Payment hint (Dr−Cr; credit balance = we owe). */
    public function partyBalance()
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }
        $ledgerId = (int) ($this->request->getGet('ledger_id') ?: 0);
        if ($ledgerId <= 0) {
            return $this->jsonFail('ledger_id required', 422);
        }
        $asOf = $this->request->getGet('as_of') ? (string) $this->request->getGet('as_of') : null;
        $bal  = (new BooksPostingService())->ledgerBalance($ledgerId, $asOf);

        return $this->jsonOk(['balance' => $bal, 'ledger_id' => $ledgerId]);
    }

    public function index(string $kind = 'receipt')
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        if (! isset(AccountMoneyService::KINDS[$kind])) {
            return redirect()->to(site_url('accountReceipt'));
        }
        $svc = new AccountMoneyService();
        $meta = AccountMoneyService::KINDS[$kind];

        return $this->page('accounts/voucher', [
            'title'    => $meta['label'],
            'subtitle' => 'Posts to the single money log (actual cash/bank or journal lines).',
            'icon'     => 'bi-journal-text',
            'kind'     => $kind,
            'meta'     => $meta,
            'ledgers'  => $svc->ledgerOptions(),
            'cashBank' => $svc->ledgerOptions(true),
            'defaults' => $this->defaultLedgers(),
            'from'     => date('Y-m-01'),
            'to'       => date('Y-m-d'),
            'canWrite' => $this->can(self::ACL_WRITE),
            'base'     => site_url($this->kindRoute($kind)),
        ]);
    }

    public function list(string $kind = 'receipt')
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }
        $from = (string) ($this->request->getGet('from') ?: date('Y-m-01'));
        $to   = (string) ($this->request->getGet('to') ?: date('Y-m-d'));

        return $this->jsonOk(['rows' => (new AccountMoneyService())->list($kind, $from, $to)]);
    }

    public function get(string $kind = 'receipt', $id = 0)
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }
        $res = (new AccountMoneyService())->get((int) $id);

        return ($res['ok'] ?? false) ? $this->jsonOk($res) : $this->jsonFail($res['message'] ?? 'Not found', 404);
    }

    public function save(string $kind = 'receipt')
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $id  = (int) $this->request->getPost('id');
        $res = (new AccountMoneyService())->save($kind, $this->request->getPost(), $this->userId(), $id ?: null);

        return ($res['ok'] ?? false) ? $this->jsonOk($res) : $this->jsonFail($res['message'] ?? 'Failed', 422);
    }

    public function cancel(string $kind = 'receipt')
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $res = (new AccountMoneyService())->cancel((int) $this->request->getPost('id'), $this->userId());

        return ($res['ok'] ?? false) ? $this->jsonOk($res) : $this->jsonFail($res['message'] ?? 'Failed', 422);
    }

    /** Route helpers bound in Routes.php */
    public function receipt() { return $this->index('receipt'); }
    public function payment() { return $this->index('payment'); }
    public function contra() { return $this->index('contra'); }
    public function journal() { return $this->index('journal'); }

    public function receiptList() { return $this->list('receipt'); }
    public function paymentList() { return $this->list('payment'); }
    public function contraList() { return $this->list('contra'); }
    public function journalList() { return $this->list('journal'); }

    public function receiptGet($id = 0) { return $this->get('receipt', $id); }
    public function paymentGet($id = 0) { return $this->get('payment', $id); }
    public function contraGet($id = 0) { return $this->get('contra', $id); }
    public function journalGet($id = 0) { return $this->get('journal', $id); }

    public function receiptSave() { return $this->save('receipt'); }
    public function paymentSave() { return $this->save('payment'); }
    public function contraSave() { return $this->save('contra'); }
    public function journalSave() { return $this->save('journal'); }

    public function receiptCancel() { return $this->cancel('receipt'); }
    public function paymentCancel() { return $this->cancel('payment'); }
    public function contraCancel() { return $this->cancel('contra'); }
    public function journalCancel() { return $this->cancel('journal'); }

    private function kindRoute(string $kind): string
    {
        return [
            'receipt' => 'accountReceipt',
            'payment' => 'accountPayment',
            'contra'  => 'accountContra',
            'journal' => 'accountJournal',
        ][$kind] ?? 'accountReceipt';
    }

    /** @return array{cash:int,bank:int,sales:int} */
    private function defaultLedgers(): array
    {
        $specs = new OrgSpecService();
        return [
            'cash'  => (int) $specs->get('default_cash_ledger_id', 0),
            'bank'  => (int) $specs->get('default_bank_ledger_id', 0),
            'sales' => (int) $specs->get('default_sales_ledger_id', 0),
        ];
    }
}
