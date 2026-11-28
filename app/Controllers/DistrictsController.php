<?php

namespace App\Controllers;

class DistrictsController extends MasterController
{
    protected function cfg(): array
    {
        $states = $this->crud->options('states', 'name', ['is_active' => 1], 'name ASC');

        return [
            'table'    => 'districts',
            'singular' => 'District',
            'subtitle' => 'Districts under each state',
            'icon'     => 'bi-geo',
            'order'    => 's.name ASC, t.name ASC',
            'select'   => 's.name AS state_name',
            'joins'    => [['states s', 's.id = t.state_id']],
            'columns'  => [
                ['key' => 'state_name', 'label' => 'State'],
                ['key' => 'name', 'label' => 'District'],
                ['key' => 'code', 'label' => 'Code'],
                ['key' => 'is_active', 'label' => 'Active', 'type' => 'bool'],
            ],
            'fields' => [
                ['name' => 'state_id', 'label' => 'State', 'type' => 'select', 'required' => true, 'options' => $states],
                ['name' => 'name', 'label' => 'District name', 'required' => true, 'max' => 80],
                ['name' => 'code', 'label' => 'District code', 'null' => true, 'max' => 10],
                ['name' => 'is_active', 'label' => 'Active', 'type' => 'checkbox', 'default' => 1],
            ],
            'filters' => [
                ['name' => 'state_id', 'label' => 'State', 'column' => 't.state_id', 'options' => $states],
            ],
            'refs' => [['vendors', 'district_id'], ['customers', 'district_id']],
        ];
    }
}
