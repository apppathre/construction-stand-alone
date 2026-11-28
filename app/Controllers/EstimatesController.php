<?php

namespace App\Controllers;

/**
 * Project material estimates (project_estimates). Used as a non-blocking hint on purchase orders.
 */
class EstimatesController extends MasterController
{
    protected function cfg(): array
    {
        $projects = $this->crud->options('projects', "CONCAT(code, ' — ', name)", [], 'code ASC');

        return [
            'table'    => 'project_estimates',
            'singular' => 'Estimate',
            'subtitle' => 'Planned quantities per project. Purchase orders only warn when they exceed these.',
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
                ['key' => 'variance_qty', 'label' => 'Remaining', 'type' => 'qty'],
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
        $ordered = [];
        $q       = db_connect()->query(
            "SELECT po.project_id, pi.item_id, SUM(pi.ordered_qty) AS q
             FROM po_items pi INNER JOIN purchase_orders po ON po.id = pi.po_id
             WHERE po.status <> 'CANCELLED' AND po.project_id IS NOT NULL
             GROUP BY po.project_id, pi.item_id"
        );
        foreach ($q->getResult() as $r) {
            $ordered[$r->project_id . '|' . $r->item_id] = (float) $r->q;
        }
        foreach ($rows as &$row) {
            $o                = $ordered[$row['project_id'] . '|' . $row['item_id']] ?? 0.0;
            $row['ordered_qty']  = $o;
            $row['variance_qty'] = (float) $row['estimated_qty'] - $o;
        }
        unset($row);

        return $rows;
    }
}
