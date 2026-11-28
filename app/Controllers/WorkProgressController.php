<?php

namespace App\Controllers;

use App\Services\MasterCrudService;
use App\Services\WorkProgressService;

/** Daily progress logs per work order, with % complete per project. */
class WorkProgressController extends BaseController
{
    public function index()
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        $db        = db_connect();
        $crud      = new MasterCrudService();
        $projectId = (int) $this->request->getGet('project_id');
        $woId      = (int) $this->request->getGet('work_order_id');

        $b = $db->table('contractor_work_orders w')
            ->select('w.*, p.name AS project_name, c.name AS contractor_name')
            ->join('projects p', 'p.id = w.project_id', 'left')
            ->join('contractors c', 'c.id = w.contractor_id', 'left')
            ->orderBy('w.id', 'desc');
        if ($projectId > 0) {
            $b->where('w.project_id', $projectId);
        }
        $orders   = $b->limit(500)->get()->getResultArray();
        $service  = new WorkProgressService();
        $progress = $service->progressMap(array_map(static fn ($o) => (int) $o['id'], $orders));
        foreach ($orders as &$o) {
            $o['progress'] = $progress[(int) $o['id']] ?? 0;
        }
        unset($o);

        return $this->page('labor/progress', [
            'subtitle'  => 'Log daily output and track % complete per work order',
            'orders'    => $orders,
            'logs'      => $this->logs($projectId, $woId),
            'projects'  => $crud->options('projects', "CONCAT(code, ' — ', name)", [], 'code ASC'),
            'users'     => $crud->options('users', 'name', ['is_active' => 1]),
            'projectId' => $projectId,
            'woId'      => $woId,
            'base'      => site_url('workProgress'),
            'canWrite'  => $this->can(self::ACL_WRITE),
            'canDelete' => $this->can(self::ACL_APPROVE),
            'meId'      => $this->userId(),
        ]);
    }

    public function list()
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }

        return $this->jsonOk(['rows' => $this->logs((int) $this->request->getGet('project_id'), (int) $this->request->getGet('work_order_id'))]);
    }

    public function save()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $res = (new WorkProgressService())->addLog($this->request->getPost() ?? [], $this->userId(), $this->request->getFile('photo'));

        return $res['ok'] ? $this->jsonOk($res) : $this->jsonFail($res['message'], 422);
    }

    public function delete()
    {
        if ($deny = $this->guard(self::ACL_APPROVE, true)) {
            return $deny;
        }
        $res = (new WorkProgressService())->deleteLog((int) $this->request->getPost('id'));

        return $res['ok'] ? $this->jsonOk($res) : $this->jsonFail($res['message'], 404);
    }

    /** @return list<array<string,mixed>> */
    private function logs(int $projectId, int $woId): array
    {
        $b = db_connect()->table('work_progress_logs l')
            ->select('l.*, w.wo_number, w.unit, c.name AS contractor_name, p.name AS project_name, u.name AS verified_name')
            ->join('contractor_work_orders w', 'w.id = l.work_order_id')
            ->join('contractors c', 'c.id = w.contractor_id', 'left')
            ->join('projects p', 'p.id = w.project_id', 'left')
            ->join('users u', 'u.id = l.verified_by', 'left');
        if ($woId > 0) {
            $b->where('l.work_order_id', $woId);
        } elseif ($projectId > 0) {
            $b->where('w.project_id', $projectId);
        }
        $rows = $b->orderBy('l.log_date', 'desc')->orderBy('l.id', 'desc')->limit(150)->get()->getResultArray();
        foreach ($rows as &$r) {
            $r['photo_url'] = $r['photo_path'] ? base_url('uploads/' . $r['photo_path']) : null;
        }
        unset($r);

        return $rows;
    }
}
