<?php

namespace App\Controllers;

use App\Services\LaborKhataService;
use App\Services\LaborPeriodService;
use App\Services\MasterCrudService;

/** Measurement khata / day log: qty × rate against work orders. */
class LaborKhataController extends BaseController
{
    public function index()
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        $crud = new MasterCrudService();
        $filters = [
            'project_id'    => (int) $this->request->getGet('project_id'),
            'contractor_id' => (int) $this->request->getGet('contractor_id'),
            'work_order_id' => (int) $this->request->getGet('work_order_id'),
            'from'          => (string) ($this->request->getGet('from') ?? ''),
            'to'            => (string) ($this->request->getGet('to') ?? ''),
        ];
        foreach (['from', 'to'] as $k) {
            if ($filters[$k] !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters[$k])) {
                $filters[$k] = '';
            }
        }
        $svc  = new LaborKhataService();
        $data = $svc->listLogs(array_filter($filters, static fn ($v) => $v !== '' && $v !== 0));

        $db = db_connect();
        $orders = $db->table('contractor_work_orders w')
            ->select('w.id, w.wo_number, w.unit, w.rate, w.work_description, w.project_id, w.contractor_id, c.name AS contractor_name, p.name AS project_name')
            ->join('contractors c', 'c.id = w.contractor_id', 'left')
            ->join('projects p', 'p.id = w.project_id', 'left')
            ->orderBy('w.id', 'DESC')->limit(500)->get()->getResultArray();

        return $this->page('labor/khata', [
            'subtitle'    => 'Measurement khata — qty × rate day logs',
            'rows'        => $data['rows'],
            'trial'       => $data['trial'],
            'orders'      => $orders,
            'projects'    => $crud->options('projects', "CONCAT(code, ' — ', name)", [], 'code ASC'),
            'contractors' => $crud->options('contractors', 'name', ['is_active' => 1], 'name ASC'),
            'filters'     => $filters,
            'base'        => site_url('laborKhata'),
            'canWrite'    => $this->can(self::ACL_WRITE),
            'canDelete'   => $this->can(self::ACL_APPROVE),
            'canApprove'  => $this->can(self::ACL_APPROVE),
        ]);
    }

    public function save()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $res = (new LaborKhataService())->saveLog(
            $this->request->getPost() ?? [],
            $this->userId(),
            $this->request->getFile('photo')
        );

        return $res['ok'] ? $this->jsonOk($res) : $this->jsonFail($res['message'], 422);
    }

    public function delete()
    {
        if ($deny = $this->guard(self::ACL_APPROVE, true)) {
            return $deny;
        }
        $res = (new \App\Services\WorkProgressService())->deleteLog((int) $this->request->getPost('id'));

        return $res['ok'] ? $this->jsonOk($res) : $this->jsonFail($res['message'], 404);
    }

    public function unpaid()
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }
        $woId = (int) $this->request->getGet('work_order_id');
        $amt  = (new LaborKhataService())->unpaidKhataForWo($woId);

        return $this->jsonOk(['unpaid' => $amt, 'work_order_id' => $woId]);
    }

    /** POST: period_key, contractor_id, status=APPROVED|REJECTED, reason? */
    public function setPackStatus()
    {
        if ($deny = $this->guard(self::ACL_APPROVE, true)) {
            return $deny;
        }
        $res = (new LaborPeriodService())->setPackStatus(
            (string) $this->request->getPost('period_key'),
            (int) $this->request->getPost('contractor_id'),
            (string) $this->request->getPost('status'),
            $this->userId(),
            $this->request->getPost('reason')
        );

        return $res['ok'] ? $this->jsonOk($res) : $this->jsonFail($res['message'], 422);
    }
}
