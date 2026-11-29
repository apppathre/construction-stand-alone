<?php

namespace App\Controllers;

use App\Services\MasterCrudService;
use App\Services\ProjectExpenseReportService;

/** Project-wise expense: purchase + material + labor for a date range. */
class ProjectExpenseController extends BaseController
{
    public function index()
    {
        if ($deny = $this->guard(self::ACL_VIEW, false, 'projectExpense')) {
            return $deny;
        }

        $crud      = new MasterCrudService();
        $svc       = new ProjectExpenseReportService();
        $projectId = (int) ($this->request->getGet('project_id') ?: 0);
        $view      = (string) ($this->request->getGet('view') ?: 'summary');
        if (! in_array($view, ['summary', 'detail'], true)) {
            $view = 'summary';
        }

        $defaults = $svc->defaultRange($projectId);
        $fromGet  = trim((string) ($this->request->getGet('from') ?? ''));
        $toGet    = trim((string) ($this->request->getGet('to') ?? ''));
        // When project changes without dates, use project start → today.
        $from = $fromGet !== '' ? $fromGet : $defaults['from'];
        $to   = $toGet !== '' ? $toGet : $defaults['to'];

        $data = ['ok' => true, 'summary' => null];
        if ($projectId > 0) {
            $data = $svc->report($projectId, $from, $to, $view);
            if (! empty($data['ok'])) {
                $from = (string) ($data['from'] ?? $from);
                $to   = (string) ($data['to'] ?? $to);
            }
        } else {
            $data = ['ok' => true, 'message' => 'Select a project to run the expense report.', 'summary' => null];
        }

        // JSON for JS: project start dates (default range when picker changes).
        $starts = [];
        $db = db_connect();
        if ($db->tableExists('projects')) {
            foreach ($db->table('projects')->select('id, start_date, created_at')->orderBy('code')->get()->getResultArray() as $p) {
                $starts[(int) $p['id']] = ! empty($p['start_date'])
                    ? (string) $p['start_date']
                    : substr((string) ($p['created_at'] ?? date('Y-m-01')), 0, 10);
            }
        }

        return $this->page('projects/expense_report', [
            'title'       => 'Project Expense',
            'subtitle'    => 'Purchase, material consumption and labor for the selected project & dates',
            'icon'        => 'bi-clipboard-data',
            'project_id'  => $projectId,
            'projects'    => $crud->options('projects', "CONCAT(code, ' — ', name)", [], 'code ASC'),
            'projectStarts' => $starts,
            'from'        => $from,
            'to'          => $to,
            'view'        => $view,
            'data'        => $data,
            'base'        => site_url('projectExpense'),
        ]);
    }
}
