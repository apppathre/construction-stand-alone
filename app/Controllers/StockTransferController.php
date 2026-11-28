<?php

namespace App\Controllers;

use App\Services\StockTransferService;
use App\Services\VoucherService;

class StockTransferController extends VoucherController
{
    protected function service(): VoucherService
    {
        return new StockTransferService();
    }

    protected function uiConfig(): array
    {
        $loc = $this->locationOptions();

        return [
            'singular'    => 'Stock transfer',
            'subtitle'    => 'Dispatch deducts the source immediately (in transit). Receiving adds stock at the destination.',
            'attachLabel' => 'Dispatch slip / e-way bill (optional)',
            'statuses'    => ['IN_TRANSIT', 'RECEIVED', 'CANCELLED'],
            'headerFields' => [
                ['name' => 'from_location_id', 'label' => 'From site', 'type' => 'select', 'required' => true, 'options' => $loc],
                ['name' => 'to_location_id', 'label' => 'To site', 'type' => 'select', 'required' => true, 'options' => $loc],
                ['name' => 'transfer_date', 'label' => 'Transfer date', 'type' => 'date', 'required' => true, 'default' => date('Y-m-d')],
            ],
            'lineColumns' => [
                ['key' => 'item_id', 'type' => 'item', 'label' => 'Item'],
                ['key' => 'unit_code', 'type' => 'unit', 'label' => 'Unit'],
                ['key' => 'qty_sent', 'type' => 'number', 'label' => 'Qty to send', 'step' => '0.001'],
            ],
            'listColumns' => [
                ['key' => 'transfer_no', 'label' => 'Transfer no.'],
                ['key' => 'transfer_date', 'label' => 'Date'],
                ['key' => 'from_name', 'label' => 'From'],
                ['key' => 'to_name', 'label' => 'To'],
                ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
            ],
            'actions' => [
                'IN_TRANSIT' => [
                    ['label' => 'Receive all', 'url' => 'receive', 'icon' => 'bi-box-arrow-in-down', 'level' => 2, 'class' => 'btn-primary', 'confirm' => 'Receive all quantities at the destination?'],
                    ['label' => 'Cancel', 'url' => 'postStatus', 'params' => ['status' => 'CANCELLED'], 'icon' => 'bi-x-circle', 'level' => 2, 'confirm' => 'Cancel transfer and return stock to the source?'],
                ],
            ],
            'editable'    => [],
            'receive'     => true,
            'onhandField' => 'from_location_id',
        ];
    }
}
