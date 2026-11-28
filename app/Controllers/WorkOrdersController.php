<?php

namespace App\Controllers;

use App\Services\WorkProgressService;

/** Contractor work orders per project, with progress bars from the progress log. */
class WorkOrdersController extends MasterController
{
    protected function cfg(): array
    {
        $projects = $this->crud->options('projects', "CONCAT(code, ' — ', name)", [], 'code ASC');

        return [
            'table'    => 'contractor_work_orders',
            'singular' => 'Work order',
            'subtitle' => 'Labour contracts per project. Progress comes from the Work Progress log.',
            'select'   => 'p.name AS project_name, c.name AS contractor_name',
            'joins'    => [['projects p', 'p.id = t.project_id'], ['contractors c', 'c.id = t.contractor_id']],
            'order'    => 't.id DESC',
            'number'   => ['column' => 'wo_number', 'series' => 'WO'],
            'filters'  => [['name' => 'project_id', 'label' => 'Project', 'column' => 't.project_id', 'options' => $projects]],
            'columns'  => [
                ['key' => 'wo_number', 'label' => 'WO no.'],
                ['key' => 'project_name', 'label' => 'Project'],
                ['key' => 'contractor_name', 'label' => 'Contractor'],
                ['key' => 'work_description', 'label' => 'Work'],
                ['key' => 'billing_type', 'label' => 'Billing', 'type' => 'badge'],
                ['key' => 'total_allocated_amount', 'label' => 'Value', 'type' => 'money'],
                ['key' => 'billed', 'label' => 'Billed', 'type' => 'money'],
                ['key' => 'progress', 'label' => 'Progress', 'type' => 'progress'],
                ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
            ],
            'fields' => [
                ['name' => 'project_id', 'label' => 'Project', 'type' => 'select', 'required' => true, 'options' => $projects],
                ['name' => 'contractor_id', 'label' => 'Contractor', 'type' => 'select', 'required' => true, 'options' => $this->crud->options('contractors', 'name', ['is_active' => 1])],
                ['name' => 'billing_type', 'label' => 'Billing type', 'type' => 'select', 'cast' => 'string', 'required' => true, 'default' => 'LUMP_SUM', 'options' => ['LUMP_SUM' => 'Lump sum', 'UNIT_RATE' => 'Unit rate']],
                ['name' => 'allocated_qty', 'label' => 'Allocated qty', 'type' => 'qty', 'default' => 0, 'min' => 0, 'help' => 'Optional for lump sum; drives progress % when qty is logged.'],
                ['name' => 'unit', 'label' => 'Unit', 'null' => true, 'max' => 20, 'default' => 'Sq Ft', 'help' => 'Default Sq Ft; also Cum, Nos, Rft …'],
                ['name' => 'rate', 'label' => 'Rate', 'type' => 'money', 'default' => 0, 'min' => 0],
                ['name' => 'total_allocated_amount', 'label' => 'Contract value', 'type' => 'money', 'default' => 0, 'min' => 0, 'help' => 'Calculated as qty × rate for unit-rate orders.'],
                ['name' => 'retention_percent', 'label' => 'Retention %', 'type' => 'percent', 'default' => (new \App\Services\OrgSpecService())->float('retention_pct', 5.0)],
                ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'cast' => 'string', 'required' => true, 'default' => 'OPEN', 'options' => ['OPEN' => 'Open', 'IN_PROGRESS' => 'In progress', 'COMPLETED' => 'Completed']],
                ['name' => 'work_description', 'label' => 'Work description', 'type' => 'textarea', 'required' => true],
            ],
            'refs' => [['work_progress_logs', 'work_order_id'], ['contractor_payments', 'work_order_id']],
        ];
    }

    protected function prepare(array $data, ?int $id, array $cfg): array|string
    {
        if ($data['billing_type'] === 'UNIT_RATE') {
            if ((float) $data['allocated_qty'] <= 0 || (float) $data['rate'] <= 0) {
                return 'Unit-rate orders need an allocated quantity and a rate.';
            }
            $data['total_allocated_amount'] = round((float) $data['allocated_qty'] * (float) $data['rate'], 2);
        } elseif ((float) $data['total_allocated_amount'] <= 0) {
            return 'Enter the contract value for a lump-sum order.';
        }
        if ($id === null && (! isset($data['retention_percent']) || (float) $data['retention_percent'] <= 0)) {
            $data['retention_percent'] = (new \App\Services\OrgSpecService())->float('retention_pct', 5.0);
        }

        return $data;
    }

    protected function afterRows(array $rows): array
    {
        $ids      = array_map(static fn ($r) => (int) $r['id'], $rows);
        $progress = (new WorkProgressService())->progressMap($ids);
        $billed   = [];
        if ($ids !== []) {
            foreach (db_connect()->table('contractor_payments')->select('work_order_id, SUM(gross_amount) AS g')
                ->whereIn('work_order_id', $ids)->groupBy('work_order_id')->get()->getResult() as $b) {
                $billed[(int) $b->work_order_id] = (float) $b->g;
            }
        }
        foreach ($rows as &$row) {
            $row['progress'] = $progress[(int) $row['id']] ?? 0;
            $row['billed']   = $billed[(int) $row['id']] ?? 0;
        }
        unset($row);

        return $rows;
    }
}
