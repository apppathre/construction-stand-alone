<?php

namespace App\Controllers;

use App\Services\MaterialReturnService;
use App\Services\VoucherService;

class MaterialReturnController extends VoucherController
{
    protected function service(): VoucherService
    {
        return new MaterialReturnService();
    }

    /** GET materialReturn/issueLines/{issueId}: issued lines with returnable qty. */
    public function issueLines($issueId = 0)
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }
        $data = (new MaterialReturnService())->issueLines((int) $issueId);
        if ($data === null) {
            return $this->jsonFail('Issue not found.', 404);
        }

        return $this->jsonOk($data);
    }

    protected function uiConfig(): array
    {
        $issues = [];
        foreach ((new MaterialReturnService())->postedIssues() as $i) {
            $issues[(int) $i['id']] = $i['issue_no'] . ($i['project_name'] ? ' — ' . $i['project_name'] : '');
        }

        return [
            'singular'    => 'Material return',
            'subtitle'    => 'Unused material from site. Stock posts on save (in transit); Receive confirms with optional photo.',
            'attachLabel' => 'Return slip / photo (optional)',
            'statuses'    => ['IN_TRANSIT', 'RECEIVED', 'CANCELLED'],
            'headerFields' => [
                ['name' => 'return_type', 'label' => 'Return type', 'type' => 'select', 'required' => true, 'default' => 'SITE_TO_STORE', 'options' => ['SITE_TO_STORE' => 'Site → store (stock in)', 'STORE_TO_VENDOR' => 'Store → vendor (stock out)']],
                ['name' => 'reference_id', 'label' => 'Against issue (optional)', 'type' => 'select', 'options' => $issues],
                ['name' => 'location_id', 'label' => 'Site store', 'type' => 'select', 'required' => true, 'options' => $this->locationOptions()],
                ['name' => 'return_date', 'label' => 'Return date', 'type' => 'date', 'required' => true, 'default' => date('Y-m-d')],
                ['name' => 'reason', 'label' => 'Reason', 'type' => 'text'],
            ],
            'lineColumns' => [
                ['key' => 'item_id', 'type' => 'item', 'label' => 'Item'],
                ['key' => 'unit_code', 'type' => 'unit', 'label' => 'Unit'],
                ['key' => 'issued_qty', 'type' => 'info', 'label' => 'Issued'],
                ['key' => 'returnable', 'type' => 'info', 'label' => 'Returnable'],
                ['key' => 'qty_returned', 'type' => 'number', 'label' => 'Returned qty', 'step' => '0.001'],
                ['key' => 'unit_rate', 'type' => 'number', 'label' => 'Rate', 'step' => '0.01'],
            ],
            'listColumns' => [
                ['key' => 'return_no', 'label' => 'Return no.'],
                ['key' => 'return_date', 'label' => 'Date'],
                ['key' => 'return_type', 'label' => 'Type', 'type' => 'badge'],
                ['key' => 'issue_no', 'label' => 'Issue'],
                ['key' => 'location_name', 'label' => 'Site'],
                ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
                ['key' => 'reason', 'label' => 'Reason'],
            ],
            'actions' => [
                'IN_TRANSIT' => [
                    ['label' => 'Receive', 'url' => 'receive', 'icon' => 'bi-box-arrow-in-down', 'level' => 2, 'class' => 'btn-primary'],
                    ['label' => 'Cancel', 'url' => 'postStatus', 'params' => ['status' => 'CANCELLED'], 'icon' => 'bi-x-circle', 'level' => 2, 'confirm' => 'Cancel return and reverse stock?'],
                ],
            ],
            'editable' => [],
            'receive'  => true,
            'linked'   => [
                'field'     => 'reference_id',
                'url'       => 'issueLines',
                'headerKey' => 'issue',
                'headerMap' => ['location_id' => 'location_id'],
                'lineMap'   => ['qty_returned' => 'returnable'],
            ],
            'onhandField' => 'location_id',
        ];
    }
}
