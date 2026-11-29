<?php

namespace App\Commands;

use App\Services\AccountReportService;
use App\Services\LaborKhataService;
use App\Services\LaborPaymentService;
use App\Services\LabourWageService;
use App\Services\TemporaryLabourPayService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Books;

/** construction:smoke-labor — schema + muster/khata + temporary labour Day Book smoke. */
class SmokeLabor extends BaseCommand
{
    protected $group       = 'Construction';
    protected $name        = 'construction:smoke-labor';
    protected $description = 'Smoke-test labor khata/muster/wage + temporary labour Day Book labels.';

    public function run(array $params)
    {
        $db   = db_connect();
        $fail = 0;
        $ok   = static function (string $label, bool $pass, string $detail = '') use (&$fail): void {
            CLI::write(($pass ? '[OK] ' : '[FAIL] ') . $label . ($detail !== '' ? ' — ' . $detail : ''), $pass ? 'green' : 'red');
            if (! $pass) {
                $fail++;
            }
        };

        foreach ([
            'labourers', 'labour_attendance', 'labour_wage_payments',
            'labour_wage_payment_lines', 'labour_payment_entries', 'temporary_labour_pays',
        ] as $t) {
            $ok($t, $db->tableExists($t));
        }
        $ok('work_progress_logs.amount', $db->fieldExists('amount', 'work_progress_logs'));
        $ok('WAGE ledger', $db->table('ledgers')->where('code', 'WAGE')->countAllResults() > 0);
        $ok('LW format', $db->table('transaction_formats')->where('type_code', 'LW')->countAllResults() > 0);
        $ok('TL format', $db->table('transaction_formats')->where('type_code', 'TL')->countAllResults() > 0);
        $ok('PV format', $db->table('transaction_formats')->where('type_code', 'PV')->countAllResults() > 0);
        foreach (['laborKhata', 'labourers', 'labourMuster', 'labourWages', 'temporaryLabourPay'] as $m) {
            $ok('menu ' . $m, $db->table('menu_main')->where('menu_key', $m)->countAllResults() > 0);
        }
        $ok('sourceLabel TL', AccountReportService::sourceLabel('TL') === 'Temporary labour');
        $ok('sourceLabel CP', AccountReportService::sourceLabel('CP') === 'Contractor bill');
        $ok('sourceLabel LW', AccountReportService::sourceLabel('LW') === 'Labour wage');

        $khata = new LaborKhataService($db);
        $list  = $khata->listLogs([]);
        $ok('khata listLogs', isset($list['rows'], $list['trial']['balance']));

        $proj = $db->table('projects')->select('id')->orderBy('id')->get()->getRow();
        $pid  = $proj ? (int) $proj->id : 0;
        $ok('project exists', $pid > 0);
        if ($pid <= 0) {
            CLI::error('No project — abort workflow');
            return EXIT_ERROR;
        }

        $wage = new LabourWageService($db);
        $m    = $wage->musterForDate($pid, date('Y-m-d'));
        $ok('musterForDate', isset($m['trial']['headcount']));

        $pay  = new LaborPaymentService($db);
        $cash = $pay->defaultCashLedgerId();
        $ok('default cash ledger', $cash > 0);
        CLI::write('  cashLedgerId=' . $cash);

        // Isolated workflow with cleanup (hard delete smoke rows)
        $tag = 'SMOKE-TL-' . date('ymdHis');
        $lid = $draftId = $tlId = 0;
        try {
            $now = date('Y-m-d H:i:s');
            $db->table('labourers')->insert([
                'name'       => $tag,
                'day_rate'   => 500,
                'project_id' => $pid,
                'is_active'  => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $lid = (int) $db->insertID();
            $ok('insert labourer', $lid > 0);

            $save = $wage->saveMuster($pid, date('Y-m-d'), [[
                'labourer_id' => $lid,
                'present'     => 'Y',
                'day_rate'    => 500,
                'work_note'   => 'smoke',
            ]], 1);
            $ok('saveMuster', ! empty($save['ok']));

            $appr = (new \App\Services\LaborPeriodService($db))->setMusterStatus($pid, date('Y-m-d'), 'APPROVED', 1);
            $ok('approveMuster', ! empty($appr['ok']));

            $draft = $wage->createPayFromMuster($pid, date('Y-m-d'), date('Y-m-d'), 1);
            $ok('createPayFromMuster', ! empty($draft['ok']) && ! empty($draft['id']));
            $draftId = (int) ($draft['id'] ?? 0);
            if ($draftId > 0) {
                CLI::write('  draft=' . ($draft['message'] ?? $draftId));
            } elseif (! empty($draft['message'])) {
                CLI::write('  createPay msg=' . $draft['message'], 'yellow');
            }

            $ok('unpaidKhata(0)=0', $khata->unpaidKhataForWo(0) === 0.0);
            $wo = $db->table('contractor_work_orders')->orderBy('id', 'DESC')->get()->getRow();
            if ($wo) {
                $u = $khata->unpaidKhataForWo((int) $wo->id);
                $ok('unpaidKhata(WO) >= 0', $u >= 0);
                CLI::write('  unpaid WO#' . $wo->id . '=' . $u);
            }

            $ok('users.contractor_id col', $db->fieldExists('contractor_id', 'users'));
            $ok('progress.approval_status', $db->fieldExists('approval_status', 'work_progress_logs'));
            $ok('progress.no_work', $db->fieldExists('no_work', 'work_progress_logs'));
            $ok('attendance.approval_status', $db->fieldExists('approval_status', 'labour_attendance'));
            $ok('labourers.pay_basis', $db->fieldExists('pay_basis', 'labourers'));
            $ok('menu contractorPortal', $db->table('menu_main')->where('menu_key', 'contractorPortal')->countAllResults() > 0);
            $period = new \App\Services\LaborPeriodService($db);
            $p = $period->resolvePeriod(date('Y-m-d'), 'weekly');
            $ok('weekly period 7 days', count($p['dates']) === 7);
            $p2 = $period->resolvePeriod(date('Y-m-d'), 'every_2_days');
            $ok('2-day period', count($p2['dates']) === 2);

            // —— Temporary labour pay → Day Book label ——
            $tlSvc = new TemporaryLabourPayService($db);
            $tlRes = $tlSvc->saveAndPost([
                'pay_date'       => date('Y-m-d'),
                'project_id'     => $pid,
                'person_name'    => $tag . ' Casual',
                'work_note'      => $tag,
                'amount'         => 150.00,
                'cash_ledger_id' => $cash,
            ], 1);
            $ok('TL save+post', ! empty($tlRes['ok']), (string) ($tlRes['message'] ?? ''));
            $tlId = (int) ($tlRes['id'] ?? 0);
            $tlAcc = (int) ($tlRes['acc_voucher_id'] ?? 0);
            $ok('TL acc_voucher', $tlAcc > 0);
            if ($tlAcc > 0) {
                $lines = $db->table(Books::MONEY_TABLE)
                    ->where(['voucher_id' => $tlAcc, 'status' => Books::LOG_ACTIVE])
                    ->get()->getResultArray();
                $dr = $cr = 0.0;
                foreach ($lines as $ln) {
                    if (($ln['side'] ?? '') === Books::SIDE_DR) {
                        $dr += (float) $ln['amount'];
                    } else {
                        $cr += (float) $ln['amount'];
                    }
                }
                $ok('TL money balanced', abs($dr - $cr) < 0.01 && abs($dr - 150) < 0.01, "Dr {$dr} Cr {$cr}");
                $v = $db->table(Books::VOUCHER_TABLE)->where('id', $tlAcc)->get()->getRowArray();
                $ok('TL source_doc_type', ($v['source_doc_type'] ?? '') === 'TL');
            }
            $today = date('Y-m-d');
            $dbook = (new AccountReportService($db))->dayBook($today, $today);
            $foundTl = false;
            foreach ($dbook['vouchers'] ?? [] as $g) {
                if (($g['source_doc_type'] ?? '') === 'TL' && ($g['source_label'] ?? '') === 'Temporary labour') {
                    $foundTl = true;
                    break;
                }
            }
            $ok('Day Book TL label', $foundTl);
            $preg = (new AccountReportService($db))->paymentRegister($today, $today);
            $foundReg = false;
            foreach ($preg['rows'] ?? [] as $r) {
                if (($r['source_doc_type'] ?? '') === 'TL' && ($r['source_label'] ?? '') === 'Temporary labour') {
                    $foundReg = true;
                    break;
                }
            }
            $ok('Payment register TL label', $foundReg);
        } catch (\Throwable $e) {
            $ok('workflow: ' . $e->getMessage(), false);
        }

        // Cleanup smoke artifacts (do not leave drafts/attendance)
        if ($tlId > 0) {
            (new TemporaryLabourPayService($db))->cancel($tlId, 1);
        }
        if ($draftId > 0) {
            $db->table('labour_wage_payment_lines')->where('payment_id', $draftId)->delete();
            $db->table('labour_wage_payments')->where('id', $draftId)->delete();
        }
        if ($lid > 0) {
            $db->table('labour_attendance')->where('labourer_id', $lid)->delete();
            $db->table('labourers')->where('id', $lid)->delete();
        }
        CLI::write('Cleanup done.', 'yellow');

        if ($fail > 0) {
            CLI::error("SMOKE FAIL ($fail)");

            return EXIT_ERROR;
        }
        CLI::write('SMOKE PASS', 'green');

        return EXIT_SUCCESS;
    }
}
