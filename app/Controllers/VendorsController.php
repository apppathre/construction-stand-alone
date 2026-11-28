<?php

namespace App\Controllers;

class VendorsController extends MasterController
{
    protected function cfg(): array
    {
        return [
            'table'    => 'vendors',
            'singular' => 'Vendor',
            'subtitle' => 'Suppliers for purchase orders',
            'order'    => 't.name ASC',
            'columns'  => [
                ['key' => 'name', 'label' => 'Vendor'],
                ['key' => 'gstin', 'label' => 'GSTIN'],
                ['key' => 'state_name', 'label' => 'State'],
                ['key' => 'district_name', 'label' => 'District'],
                ['key' => 'phone', 'label' => 'Phone'],
                ['key' => 'is_active', 'label' => 'Active', 'type' => 'bool'],
            ],
            'select' => 'st.name AS state_name, dt.name AS district_name',
            'joins'  => [
                ['states st', 'st.id = t.state_id', 'left'],
                ['districts dt', 'dt.id = t.district_id', 'left'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Vendor name', 'required' => true, 'max' => 200],
                ['name' => 'gstin', 'label' => 'GSTIN', 'null' => true, 'max' => 20],
                ['name' => 'state_id', 'label' => 'State', 'type' => 'select', 'null' => true, 'options' => $this->crud->options('states', 'name', ['is_active' => 1], 'name ASC')],
                ['name' => 'district_id', 'label' => 'District', 'type' => 'select', 'null' => true, 'options' => $this->crud->options('districts', 'name', ['is_active' => 1], 'name ASC'), 'help' => 'Pick state first; cascade also available via geography API'],
                ['name' => 'phone', 'label' => 'Phone', 'null' => true, 'max' => 20],
                ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'null' => true],
                ['name' => 'opening_balance', 'label' => 'Opening balance', 'type' => 'money', 'default' => 0],
                ['name' => 'is_active', 'label' => 'Active', 'type' => 'checkbox', 'default' => 1],
                ['name' => 'address', 'label' => 'Address', 'type' => 'textarea', 'null' => true],
            ],
            'refs' => [['purchase_orders', 'vendor_id'], ['grns', 'vendor_id'], ['purchase_returns', 'vendor_id']],
        ];
    }
}
