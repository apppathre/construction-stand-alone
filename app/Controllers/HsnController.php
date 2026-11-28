<?php

namespace App\Controllers;

class HsnController extends MasterController
{
    protected function cfg(): array
    {
        $slabs = $this->crud->options('tax_slabs', "CONCAT(code, ' — ', rate, '%')", ['is_active' => 1], 'rate ASC');

        return [
            'table'    => 'hsn_sac',
            'singular' => 'HSN / SAC',
            'subtitle' => 'HSN codes with default GST slab',
            'icon'     => 'bi-upc',
            'order'    => 't.code ASC',
            'columns'  => [
                ['key' => 'code', 'label' => 'HSN'],
                ['key' => 'name', 'label' => 'Description'],
                ['key' => 'slab_code', 'label' => 'GST slab'],
                ['key' => 'kind', 'label' => 'Kind'],
                ['key' => 'is_active', 'label' => 'Active', 'type' => 'bool'],
            ],
            'fields' => [
                ['name' => 'code', 'label' => 'HSN / SAC code', 'required' => true, 'unique' => true, 'max' => 20],
                ['name' => 'name', 'label' => 'Description', 'required' => true, 'max' => 200],
                ['name' => 'kind', 'label' => 'Kind', 'type' => 'select', 'options' => ['hsn' => 'HSN', 'sac' => 'SAC'], 'default' => 'hsn'],
                ['name' => 'slab_code', 'label' => 'Default GST slab', 'type' => 'select', 'null' => true, 'options' => $slabs],
                ['name' => 'is_active', 'label' => 'Active', 'type' => 'checkbox', 'default' => 1],
            ],
        ];
    }
}
