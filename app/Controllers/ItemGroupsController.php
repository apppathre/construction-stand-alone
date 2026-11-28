<?php

namespace App\Controllers;

class ItemGroupsController extends MasterController
{
    protected function cfg(): array
    {
        return [
            'table'    => 'item_groups',
            'singular' => 'Item group',
            'subtitle' => 'Material groups (cement, steel, electrical…)',
            'icon'     => 'bi-collection',
            'order'    => 't.name ASC',
            'columns'  => [
                ['key' => 'code', 'label' => 'Code'],
                ['key' => 'name', 'label' => 'Group'],
                ['key' => 'is_active', 'label' => 'Active', 'type' => 'bool'],
            ],
            'fields' => [
                ['name' => 'code', 'label' => 'Code', 'required' => true, 'unique' => true, 'max' => 40],
                ['name' => 'name', 'label' => 'Name', 'required' => true, 'max' => 120],
                ['name' => 'is_active', 'label' => 'Active', 'type' => 'checkbox', 'default' => 1],
            ],
        ];
    }

    protected function prepare(array $data, ?int $id, array $cfg): array|string
    {
        $data['code'] = strtoupper(trim((string) $data['code']));

        return $data;
    }
}
