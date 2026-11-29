<?php

namespace App\Controllers;

use App\Services\ProjectEstimateService;

/**
 * Project material estimates (project_estimates). Soft hints on PO / Issue; budget for Project Expense.
 */
class EstimatesController extends MasterController
{
    protected function cfg(): array
    {
        $projects = $this->crud->options('projects', "CONCAT(code, ' — ', name)", [], 'code ASC');

        return [
            'table'    => 'project_estimates',
            'singular' => 'Estimate',
            'subtitle' => 'Planned material qty per project. PO and Issue warn (non-blocking) when they exceed these.',
            'select'   => 'p.name AS project_name, i.name AS item_name, i.default_unit AS unit, (t.estimated_qty * t.estimated_rate) AS amount',
            'joins'    => [['projects p', 'p.id = t.project_id'], ['items i', 'i.id = t.item_id']],
            'order'    => 'p.name ASC, i.name ASC',
            'filters'  => [['name' => 'project_id', 'label' => 'Project', 'column' => 't.project_id', 'options' => $projects]],
            'columns'  => [
                ['key' => 'project_name', 'label' => 'Project'],
                ['key' => 'item_name', 'label' => 'Item'],
                ['key' => 'unit', 'label' => 'Unit'],
                ['key' => 'estimated_qty', 'label' => 'Est. qty', 'type' => 'qty'],
                ['key' => 'estimated_rate', 'label' => 'Est. rate', 'type' => 'money'],
                ['key' => 'amount', 'label' => 'Est. amount', 'type' => 'money'],
                ['key' => 'ordered_qty', 'label' => 'Ordered (PO)', 'type' => 'qty'],
                ['key' => 'issued_qty', 'label' => 'Issued', 'type' => 'qty'],
                ['key' => 'remaining_issue_qty', 'label' => 'Left vs issue', 'type' => 'qty'],
                ['key' => 'variance_qty', 'label' => 'Left vs order', 'type' => 'qty'],
                ['key' => 'notes', 'label' => 'Notes'],
            ],
            'fields' => [
                ['name' => 'project_id', 'label' => 'Project', 'type' => 'select', 'required' => true, 'options' => $projects],
                ['name' => 'item_id', 'label' => 'Item', 'type' => 'select', 'required' => true, 'options' => $this->crud->options('items', "CONCAT(sku, ' — ', name, ' (', default_unit, ')')", [], 'name ASC')],
                ['name' => 'estimated_qty', 'label' => 'Estimated qty', 'type' => 'qty', 'required' => true, 'min' => 0],
                ['name' => 'estimated_rate', 'label' => 'Estimated rate', 'type' => 'money', 'default' => 0, 'min' => 0],
                ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'null' => true],
            ],
        ];
    }

    protected function prepare(array $data, ?int $id, array $cfg): array|string
    {
        $dup = db_connect()->table('project_estimates')
            ->where(['project_id' => $data['project_id'], 'item_id' => $data['item_id']]);
        if ($id) {
            $dup->where('id !=', $id);
        }
        if ($dup->countAllResults() > 0) {
            return 'An estimate for this project and item already exists. Edit that row instead.';
        }

        return $data;
    }

    protected function afterRows(array $rows): array
    {
        return (new ProjectEstimateService())->enrichEstimateRows($rows);
    }
}
