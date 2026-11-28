<?php

namespace App\Controllers;

use App\Services\MaterialIssueService;
use App\Services\VoucherService;

class MaterialIssueController extends VoucherController
{
    protected function service(): VoucherService
    {
        return new MaterialIssueService();
    }

    protected function uiConfig(): array
    {
        $actions = $this->workflowActions(true);
        $actions['IN_TRANSIT'] = [
            ['label' => 'Receive', 'url' => 'receive', 'icon' => 'bi-box-arrow-in-down', 'level' => 2, 'class' => 'btn-primary', 'confirm' => 'Confirm site receipt of issued quantities?'],
            ['label' => 'Cancel', 'url' => 'postStatus', 'params' => ['status' => 'CANCELLED'], 'icon' => 'bi-x-circle', 'level' => 2, 'confirm' => 'Cancel issue and return stock to the store?'],
        ];

        return [
            'singular'    => 'Material issue',
            'subtitle'    => 'Dispatch deducts store stock (in transit). Receive confirms site qty; shortfall returns to store. Attach photos on dispatch or receive.',
            'attachLabel' => 'Issue slip / site photo (optional)',
            'statuses'    => ['DRAFT', 'SUBMITTED', 'APPROVED', 'IN_TRANSIT', 'RECEIVED', 'CANCELLED'],
            'headerFields' => [
                ['name' => 'project_id', 'label' => 'Project', 'type' => 'select', 'options' => $this->opts('projects', "CONCAT(code, ' — ', name)", [], 'code ASC')],
                ['name' => 'location_id', 'label' => 'Issue from', 'type' => 'select', 'required' => true, 'options' => $this->locationOptions()],
                ['name' => 'issued_to_contractor_id', 'label' => 'Contractor', 'type' => 'select', 'options' => $this->opts('contractors', 'name', ['is_active' => 1])],
                ['name' => 'issued_to_name', 'label' => 'Or issued to (name)', 'type' => 'text'],
                ['name' => 'work_area', 'label' => 'Work area', 'type' => 'text'],
                ['name' => 'issue_date', 'label' => 'Issue date', 'type' => 'date', 'required' => true, 'default' => date('Y-m-d')],
            ],
            'lineColumns' => [
                ['key' => 'item_id', 'type' => 'item', 'label' => 'Item'],
                ['key' => 'unit_code', 'type' => 'unit', 'label' => 'Unit'],
                ['key' => 'qty_issued', 'type' => 'number', 'label' => 'Qty', 'step' => '0.001'],
                ['key' => 'unit_cost', 'type' => 'number', 'label' => 'Unit cost (0 = auto)', 'step' => '0.01'],
            ],
            'listColumns' => [
                ['key' => 'issue_no', 'label' => 'Issue no.'],
                ['key' => 'issue_date', 'label' => 'Date'],
                ['key' => 'project_name', 'label' => 'Project'],
                ['key' => 'location_name', 'label' => 'From'],
                ['key' => 'contractor_name', 'label' => 'Contractor'],
                ['key' => 'issued_to_name', 'label' => 'Issued to'],
                ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
            ],
            'actions'     => $actions,
            'editable'    => ['DRAFT'],
            'receive'     => true,
            'onhandField' => 'location_id',
        ];
    }
}
