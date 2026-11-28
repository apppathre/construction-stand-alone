<?php

namespace App\Controllers;

class ItemsController extends MasterController
{
    protected function cfg(): array
    {
        $groups = $this->crud->options('item_groups', 'name', ['is_active' => 1], 'name ASC', 'code');

        return [
            'table'    => 'items',
            'singular' => 'Item',
            'title'    => 'Item Master',
            'subtitle' => 'Construction materials & consumables — unit, HSN/GST. Each unit is its own stock bucket (no conversion).',
            'icon'     => 'bi-box-seam',
            'order'    => 't.name ASC',
            'headerActions' => [
                ['url' => 'itemGroups', 'label' => 'Manage groups', 'icon' => 'bi-diagram-3'],
                ['url' => 'catalogSeed', 'label' => 'Seed catalog', 'icon' => 'bi-cloud-download'],
            ],
            'searchKeys' => ['sku', 'name', 'group_code', 'hsn_code', 'barcode', 'default_unit'],
            'filters'  => [
                [
                    'name'    => 'group_code',
                    'label'   => 'Group',
                    'column'  => 't.group_code',
                    'options' => $groups,
                ],
                [
                    'name'    => 'is_active',
                    'label'   => 'Status',
                    'column'  => 't.is_active',
                    'default' => '1',
                    'options' => ['1' => 'Active', '0' => 'Inactive', 'all' => 'All'],
                ],
            ],
            'columns'  => [
                ['key' => 'name', 'label' => 'Item', 'type' => 'stack', 'sub' => 'sku'],
                ['key' => 'group_code', 'label' => 'Group'],
                ['key' => 'default_unit', 'label' => 'Unit'],
                ['key' => 'hsn_code', 'label' => 'HSN/SAC'],
                ['key' => 'gst_rate', 'label' => 'GST', 'type' => 'percent'],
                ['key' => 'is_active', 'label' => 'Status', 'type' => 'bool'],
            ],
            'fields' => [
                ['name' => 'sku', 'label' => 'SKU', 'required' => true, 'unique' => true, 'max' => 60],
                ['name' => 'name', 'label' => 'Item name', 'required' => true, 'max' => 200, 'span' => true],
                ['name' => 'group_code', 'label' => 'Item group', 'type' => 'select', 'null' => true, 'options' => $groups],
                ['name' => 'category', 'label' => 'Category', 'null' => true, 'max' => 100],
                ['name' => 'default_unit', 'label' => 'Default unit', 'type' => 'select', 'required' => true, 'default' => 'NOS', 'options' => $this->crud->options('units', "CONCAT(code, ' — ', name)", ['is_active' => 1], 'code ASC', 'code')],
                ['name' => 'extra_units', 'label' => 'Other units', 'virtual' => true, 'null' => true, 'help' => 'Comma separated unit codes. Stock is never converted between units.'],
                ['name' => 'hsn_code', 'label' => 'HSN / SAC', 'type' => 'select', 'null' => true, 'options' => $this->crud->options('hsn_sac', "CONCAT(code, ' — ', name)", ['is_active' => 1], 'code ASC', 'code')],
                ['name' => 'gst_rate', 'label' => 'GST %', 'type' => 'percent', 'default' => 0],
                ['name' => 'barcode', 'label' => 'Barcode / scan code', 'null' => true, 'max' => 40, 'help' => 'Used on PO / GRN scan to auto-add a line'],
                ['name' => 'reorder_level', 'label' => 'Reorder level', 'type' => 'qty', 'default' => 0, 'min' => 0],
                ['name' => 'is_active', 'label' => 'Active', 'type' => 'checkbox', 'default' => 1],
            ],
            'refs' => [
                ['po_items', 'item_id'], ['grn_items', 'item_id'], ['stock_movements', 'item_id'], ['project_estimates', 'item_id'],
                ['material_issue_items', 'item_id'], ['material_sale_items', 'item_id'], ['stock_transfer_items', 'item_id'],
                ['purchase_return_items', 'item_id'], ['material_return_items', 'item_id'],
            ],
        ];
    }

    protected function prepare(array $data, ?int $id, array $cfg): array|string
    {
        $data['sku']          = strtoupper($data['sku']);
        $data['default_unit'] = trim($data['default_unit']) ?: 'Nos';
        if ($this->crud->isDuplicate('items', 'sku', $data['sku'], $id)) {
            return 'SKU "' . $data['sku'] . '" already exists.';
        }

        return $data;
    }

    /** Upserts item_units for the default unit (base) plus any extra units. */
    protected function afterSave(int $id, array $saved, bool $isNew, array $input): void
    {
        $db   = db_connect();
        $base = (string) $saved['default_unit'];

        $db->table('item_units')->where('item_id', $id)->update(['is_base' => 0]);
        $this->upsertUnit($id, $base, 1);

        $extras = preg_split('/[,;]+/', (string) ($input['extra_units'] ?? '')) ?: [];
        foreach ($extras as $unit) {
            $unit = trim($unit);
            if ($unit !== '' && mb_strlen($unit) <= 20 && strcasecmp($unit, $base) !== 0) {
                $this->upsertUnit($id, $unit, 0);
            }
        }
    }

    protected function afterRows(array $rows): array
    {
        $units = [];
        foreach (db_connect()->table('item_units')->orderBy('is_base', 'desc')->orderBy('unit_code')->get()->getResult() as $u) {
            $units[$u->item_id][] = ['code' => $u->unit_code, 'base' => (int) $u->is_base];
        }
        foreach ($rows as &$row) {
            $list               = $units[$row['id']] ?? [];
            $row['units_list']  = implode(', ', array_column($list, 'code'));
            $row['extra_units'] = implode(', ', array_column(array_filter($list, static fn ($u) => $u['base'] === 0), 'code'));
        }
        unset($row);

        return $rows;
    }

    private function upsertUnit(int $itemId, string $unit, int $isBase): void
    {
        $db  = db_connect();
        $row = $db->table('item_units')->where(['item_id' => $itemId, 'unit_code' => $unit])->get()->getRow();
        if ($row) {
            $db->table('item_units')->where('id', $row->id)->update(['is_base' => $isBase, 'factor_to_base' => 1]);

            return;
        }
        $db->table('item_units')->insert([
            'item_id' => $itemId, 'unit_code' => $unit, 'is_base' => $isBase, 'factor_to_base' => 1,
        ]);
    }

    protected function beforeDelete(int $id): ?string
    {
        if (! $this->crud->isReferenced($this->cfg()['refs'], $id)) {
            db_connect()->table('item_units')->where('item_id', $id)->delete();
        }

        return null;
    }
}
