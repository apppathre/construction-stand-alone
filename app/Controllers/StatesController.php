<?php

namespace App\Controllers;

class StatesController extends MasterController
{
    protected function cfg(): array
    {
        return [
            'table'    => 'states',
            'singular' => 'State',
            'subtitle' => 'Indian states / UTs (GST state code)',
            'icon'     => 'bi-map',
            'order'    => 't.name ASC',
            'columns'  => [
                ['key' => 'name', 'label' => 'State'],
                ['key' => 'code', 'label' => 'GST code'],
                ['key' => 'alpha', 'label' => 'Alpha'],
                ['key' => 'is_active', 'label' => 'Active', 'type' => 'bool'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'State name', 'required' => true, 'max' => 80],
                ['name' => 'code', 'label' => 'GST state code', 'type' => 'number', 'required' => true, 'unique' => true, 'min' => 1, 'max' => 99],
                ['name' => 'alpha', 'label' => 'Alpha code', 'null' => true, 'max' => 8],
                ['name' => 'is_active', 'label' => 'Active', 'type' => 'checkbox', 'default' => 1],
            ],
            'refs' => [['districts', 'state_id'], ['vendors', 'state_id'], ['customers', 'state_id']],
        ];
    }
}
