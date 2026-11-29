<?php

namespace App\Commands;

use App\Services\ProjectExpenseReportService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** construction:smoke-project-expense — project expense summary/detail smoke. */
class SmokeProjectExpense extends BaseCommand
{
    protected $group       = 'Construction';
    protected $name        = 'construction:smoke-project-expense';
    protected $description = 'Smoke-test project expense report aggregations.';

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

        $ok('menu projectExpense', $db->table('menu_main')->where('menu_key', 'projectExpense')->countAllResults() > 0);
        $p = $db->table('projects')->orderBy('id')->get()->getRowArray();
        $ok('project exists', $p !== null);
        if (! $p) {
            return EXIT_ERROR;
        }
        $id  = (int) $p['id'];
        $svc = new ProjectExpenseReportService($db);
        $range = $svc->defaultRange($id);
        $ok('default from', preg_match('/^\d{4}-\d{2}-\d{2}$/', $range['from']) === 1, $range['from']);
        $ok('default to today', $range['to'] === date('Y-m-d'), $range['to']);

        $sum = $svc->report($id, $range['from'], $range['to'], 'summary');
        $ok('summary ok', ! empty($sum['ok']));
        $ok('summary has buckets', isset($sum['summary']['purchase'], $sum['summary']['material'], $sum['summary']['labor'], $sum['summary']['total']));
        $ok('summary has budget/variance', isset($sum['summary']['budget']['budget_total'], $sum['summary']['variance']));

        $det = $svc->report($id, $range['from'], $range['to'], 'detail');
        $ok('detail ok', ! empty($det['ok']) && isset($det['details']['purchase'], $det['details']['material'], $det['details']['labor']));
        $ok('detail estimates key', array_key_exists('estimates', $det['details'] ?? []));
        CLI::write('  project=' . ($p['code'] ?? $id) . ' total=' . ($det['summary']['total'] ?? 0)
            . ' lines p/m/l=' . count($det['details']['purchase'] ?? []) . '/'
            . count($det['details']['material'] ?? []) . '/'
            . count($det['details']['labor'] ?? []));

        $bad = $svc->report(0, $range['from'], $range['to'], 'summary');
        $ok('requires project', empty($bad['ok']));

        CLI::write($fail === 0 ? 'SMOKE PASS' : "SMOKE FAIL ($fail)", $fail === 0 ? 'green' : 'red');

        return $fail === 0 ? EXIT_SUCCESS : EXIT_ERROR;
    }
}
