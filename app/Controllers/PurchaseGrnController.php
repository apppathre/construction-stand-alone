<?php

namespace App\Controllers;

use App\Services\PurchaseGrnService;
use App\Services\VoucherService;

class PurchaseGrnController extends VoucherController
{
    protected function service(): VoucherService
    {
        return new PurchaseGrnService();
    }

    /** GET purchaseGrn/poLines/{poId}: open lines of a PO with pending qty. */
    public function poLines($poId = 0)
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }
        $data = (new PurchaseGrnService())->poLines((int) $poId);
        if ($data === null) {
            return $this->jsonFail('Purchase order not found.', 404);
        }

        return $this->jsonOk($data);
    }

    protected function uiConfig(): array
    {
        return [
            'singular'    => 'GRN',
            'subtitle'    => 'Goods received. Stock increases when the GRN is posted.',
            'attachLabel' => 'Delivery challan (photo or camera)',
            'scanLoad'    => true,
            'scanQtyKey'  => 'qty_received',
            'scanTaxKey'  => null,
            'statuses'    => ['DRAFT', 'SUBMITTED', 'APPROVED', 'POSTED', 'CANCELLED'],
            'headerFields' => [
                ['name' => 'po_id', 'label' => 'Purchase order', 'type' => 'select', 'options' => $this->receivablePos()],
                ['name' => 'vendor_id', 'label' => 'Vendor', 'type' => 'select', 'required' => true, 'options' => $this->opts('vendors', 'name', [])],
                ['name' => 'location_id', 'label' => 'Receiving site', 'type' => 'select', 'required' => true, 'options' => $this->locationOptions()],
                ['name' => 'received_date', 'label' => 'Received date', 'type' => 'date', 'required' => true, 'default' => date('Y-m-d')],
                ['name' => 'challan_no', 'label' => 'Challan no.', 'type' => 'text'],
            ],
            'lineColumns' => [
                ['key' => 'po_item_id', 'type' => 'hidden'],
                ['key' => 'item_id', 'type' => 'item', 'label' => 'Item'],
                ['key' => 'unit_code', 'type' => 'unit', 'label' => 'Unit'],
                ['key' => 'ordered_qty', 'type' => 'info', 'label' => 'Ordered'],
                ['key' => 'pending_qty', 'type' => 'info', 'label' => 'Pending'],
                ['key' => 'qty_received', 'type' => 'number', 'label' => 'Received', 'step' => '0.001'],
                ['key' => 'unit_rate', 'type' => 'number', 'label' => 'Rate', 'step' => '0.01'],
            ],
            'listColumns' => [
                ['key' => 'grn_number', 'label' => 'GRN no.'],
                ['key' => 'received_date', 'label' => 'Date'],
                ['key' => 'po_number', 'label' => 'PO'],
                ['key' => 'vendor_name', 'label' => 'Vendor'],
                ['key' => 'location_name', 'label' => 'Site'],
                ['key' => 'challan_no', 'label' => 'Challan'],
                ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
            ],
            'linked' => [
                'field'     => 'po_id',
                'url'       => 'poLines',
                'headerKey' => 'po',
                'headerMap' => ['vendor_id' => 'vendor_id', 'location_id' => 'target_location_id'],
                'lineMap'   => ['qty_received' => 'pending_qty'],
            ],
            'actions'  => $this->workflowActions(true),
            'editable' => ['DRAFT'],
            'warnNoAttachment' => true,
        ];
    }

    /** @return array<int,string> */
    private function receivablePos(): array
    {
        $out = [];
        foreach (db_connect()->table('purchase_orders po')
            ->select("po.id, CONCAT(po.po_number, ' — ', v.name, ' [', po.status, ']') AS label", false)
            ->join('vendors v', 'v.id = po.vendor_id', 'left')
            ->whereIn('po.status', ['APPROVED', 'PARTIAL', 'RECEIVED'])
            ->orderBy('po.id', 'desc')->limit(300)->get()->getResult() as $r) {
            $out[(int) $r->id] = (string) $r->label;
        }

        return $out;
    }
}
