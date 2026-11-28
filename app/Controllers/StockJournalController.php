<?php

namespace App\Controllers;

use App\Services\StockJournalService;
use App\Services\VoucherService;

class StockJournalController extends VoucherController
{
    protected function service(): VoucherService
    {
        return new StockJournalService();
    }

    protected function uiConfig(): array
    {
        return [
            'singular'    => 'Stock journal',
            'subtitle'    => 'Fabrication: consume materials and produce items. Physical: count on hand and post the difference only.',
            'attachLabel' => 'Journal slip / photo (optional)',
            'statuses'    => ['DRAFT', 'SUBMITTED', 'APPROVED', 'POSTED', 'CANCELLED'],
            'headerFields' => [
                ['name' => 'journal_mode', 'label' => 'Mode', 'type' => 'select', 'required' => true, 'default' => 'FABRICATION', 'options' => [
                    'FABRICATION' => 'Fabrication (consume + produce)',
                    'PHYSICAL'    => 'Physical adjustment (count)',
                ]],
                ['name' => 'location_id', 'label' => 'Location', 'type' => 'select', 'required' => true, 'options' => $this->locationOptions()],
                ['name' => 'journal_date', 'label' => 'Date', 'type' => 'date', 'required' => true, 'default' => date('Y-m-d')],
                ['name' => 'narration', 'label' => 'Narration', 'type' => 'text'],
            ],
            'lineColumns' => [
                ['key' => 'direction', 'type' => 'select', 'label' => 'In / Out', 'options' => ['out' => 'Consume (out)', 'in' => 'Produce (in)']],
                ['key' => 'item_id', 'type' => 'item', 'label' => 'Item'],
                ['key' => 'unit_code', 'type' => 'unit', 'label' => 'Unit'],
                ['key' => 'qty', 'type' => 'number', 'label' => 'Qty / Diff', 'step' => '0.001'],
                ['key' => 'counted_qty', 'type' => 'number', 'label' => 'Counted (physical)', 'step' => '0.001'],
                ['key' => 'unit_cost', 'type' => 'number', 'label' => 'Unit cost', 'step' => '0.01'],
            ],
            'listColumns' => [
                ['key' => 'journal_no', 'label' => 'Journal no.'],
                ['key' => 'journal_date', 'label' => 'Date'],
                ['key' => 'journal_mode', 'label' => 'Mode', 'type' => 'badge'],
                ['key' => 'location_name', 'label' => 'Location'],
                ['key' => 'narration', 'label' => 'Narration'],
                ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
            ],
            'actions'     => $this->workflowActions(true),
            'editable'    => ['DRAFT'],
            'onhandField' => 'location_id',
        ];
    }
}
