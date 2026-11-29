<?php

namespace App\Controllers;

use App\Services\AccountMoneyService;
use App\Services\AccountReportService;
use App\Services\FinancialYearService;
use App\Services\OrgSpecService;

class AccountReportController extends BaseController
{
    public function dayBook()
    {
        return $this->show('dayBook', 'Day book');
    }

    public function ledger()
    {
        return $this->show('ledger', 'Account ledger');
    }

    public function profitLoss()
    {
        return $this->show('profitLoss', 'Profit & loss');
    }

    public function balanceSheet()
    {
        return $this->show('balanceSheet', 'Balance sheet');
    }

    public function trialBalance()
    {
        return $this->show('trialBalance', 'Trial balance');
    }

    public function cashBankBook()
    {
        return $this->show('cashBankBook', 'Cash / Bank book');
    }

    public function creditorsOutstanding()
    {
        return $this->show('creditorsOutstanding', 'Creditors outstanding');
    }

    public function debtorsOutstanding()
    {
        return $this->show('debtorsOutstanding', 'Debtors outstanding');
    }

    public function paymentRegister()
    {
        return $this->show('paymentRegister', 'Payment register');
    }

    public function receiptRegister()
    {
        return $this->show('receiptRegister', 'Receipt register');
    }

    private function show(string $report, string $title)
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        $fySvc = new FinancialYearService();
        $range = $fySvc->reportRange(
            $this->request->getGet('from') ? (string) $this->request->getGet('from') : null,
            $this->request->getGet('to') ? (string) $this->request->getGet('to') : null
        );
        $from = $range['from'];
        $to   = $range['to'];
        if ($this->request->getGet('from') && ! $this->request->getGet('to')) {
            $from = (string) $this->request->getGet('from');
            $to   = $range['to'];
        } elseif ($this->request->getGet('to') && ! $this->request->getGet('from')) {
            $to   = (string) $this->request->getGet('to');
            $from = $range['from'];
        } elseif ($this->request->getGet('from') && $this->request->getGet('to')) {
            $from = (string) $this->request->getGet('from');
            $to   = (string) $this->request->getGet('to');
        }
        $asOf = (string) ($this->request->getGet('as_of') ?: $to);
        $ledgerId = (int) ($this->request->getGet('ledger_id') ?: 0);
        $svc = new AccountReportService();
        $data = ['ok' => true, 'rows' => []];
        if ($report === 'dayBook') {
            $data = $svc->dayBook($from, $to);
        } elseif ($report === 'ledger') {
            $data = $ledgerId > 0 ? $svc->ledgerStatement($ledgerId, $from, $to) : ['ok' => true, 'rows' => [], 'opening' => 0, 'closing' => 0];
        } elseif ($report === 'profitLoss') {
            $data = $svc->profitAndLoss($from, $to);
        } elseif ($report === 'balanceSheet') {
            $data = $svc->balanceSheet($asOf);
        } elseif ($report === 'trialBalance') {
            $data = $svc->trialBalance($asOf);
        } elseif ($report === 'cashBankBook') {
            $data = $svc->cashBankBook($from, $to, $ledgerId);
        } elseif ($report === 'creditorsOutstanding') {
            $data = $svc->creditorsOutstanding($asOf);
        } elseif ($report === 'debtorsOutstanding') {
            $data = $svc->debtorsOutstanding($asOf);
        } elseif ($report === 'paymentRegister') {
            $data = $svc->paymentRegister($from, $to);
        } elseif ($report === 'receiptRegister') {
            $data = $svc->receiptRegister($from, $to);
        }

        $org = (new OrgSpecService())->all();
        $fy  = $range['fy'];
        $moneySvc = new AccountMoneyService();
        $cashBank = $moneySvc->ledgerOptions(true);

        return $this->page('accounts/report', [
            'title'     => $title,
            'subtitle'  => $fy
                ? ('FY ' . $fy['name'] . ' · money log only')
                : 'Reads the single money log only.',
            'icon'      => 'bi-graph-up',
            'report'    => $report,
            'from'      => $from,
            'to'        => $to,
            'as_of'     => $asOf,
            'ledger_id' => $ledgerId,
            'ledgers'   => $moneySvc->ledgerOptions(),
            'cash_bank' => $cashBank,
            'data'      => $data,
            'org_name'  => $org['org_name'] ?? ($org['company_name'] ?? 'Organisation'),
            'fy'        => $fy,
        ]);
    }
}
