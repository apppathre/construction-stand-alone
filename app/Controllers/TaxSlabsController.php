<?php

namespace App\Controllers;

class TaxSlabsController extends MasterController
{
    protected function cfg(): array
    {
        return [
            'table'    => 'tax_slabs',
            'singular' => 'GST slab',
            'subtitle' => 'GST rate slabs linked from HSN and items',
            'icon'     => 'bi-percent',
            'order'    => 't.rate ASC',
            'columns'  => [
                ['key' => 'code', 'label' => 'Code'],
                ['key' => 'name', 'label' => 'Name'],
                ['key' => 'rate', 'label' => 'Rate %', 'type' => 'percent'],
                ['key' => 'is_active', 'label' => 'Active', 'type' => 'bool'],
            ],
            'fields' => [
                ['name' => 'code', 'label' => 'Code', 'required' => true, 'unique' => true, 'max' => 20],
                ['name' => 'name', 'label' => 'Name', 'required' => true, 'max' => 80],
                ['name' => 'rate', 'label' => 'GST %', 'type' => 'percent', 'required' => true, 'default' => 0],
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
