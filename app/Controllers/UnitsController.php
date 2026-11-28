<?php

namespace App\Controllers;

class UnitsController extends MasterController
{
    protected function cfg(): array
    {
        return [
            'table'    => 'units',
            'singular' => 'Unit',
            'subtitle' => 'Measurement units used on items and stock buckets',
            'icon'     => 'bi-rulers',
            'order'    => 't.code ASC',
            'columns'  => [
                ['key' => 'code', 'label' => 'Code'],
                ['key' => 'name', 'label' => 'Name'],
                ['key' => 'symbol', 'label' => 'Symbol'],
                ['key' => 'is_active', 'label' => 'Active', 'type' => 'bool'],
            ],
            'fields' => [
                ['name' => 'code', 'label' => 'Code', 'required' => true, 'unique' => true, 'max' => 20],
                ['name' => 'name', 'label' => 'Name', 'required' => true, 'max' => 80],
                ['name' => 'symbol', 'label' => 'Symbol', 'null' => true, 'max' => 20],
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
