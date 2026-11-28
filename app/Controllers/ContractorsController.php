<?php

namespace App\Controllers;

class ContractorsController extends MasterController
{
    protected function cfg(): array
    {
        return [
            'table'    => 'contractors',
            'singular' => 'Contractor',
            'subtitle' => 'Labour contractors and sub-contractors',
            'order'    => 't.name ASC',
            'columns'  => [
                ['key' => 'name', 'label' => 'Contractor'],
                ['key' => 'trade', 'label' => 'Trade'],
                ['key' => 'phone', 'label' => 'Phone'],
                ['key' => 'upi_id', 'label' => 'UPI'],
                ['key' => 'pan', 'label' => 'PAN'],
                ['key' => 'is_active', 'label' => 'Active', 'type' => 'bool'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Contractor name', 'required' => true, 'max' => 200],
                ['name' => 'trade', 'label' => 'Trade', 'null' => true, 'max' => 80, 'help' => 'Mason, Electrical, Plumbing …'],
                ['name' => 'phone', 'label' => 'Phone', 'null' => true, 'max' => 20],
                ['name' => 'bank_account', 'label' => 'Bank account', 'null' => true, 'max' => 60],
                ['name' => 'upi_id', 'label' => 'UPI ID', 'null' => true, 'max' => 80],
                ['name' => 'pan', 'label' => 'PAN', 'null' => true, 'max' => 20],
                ['name' => 'is_active', 'label' => 'Active', 'type' => 'checkbox', 'default' => 1],
            ],
            'refs' => [
                ['contractor_work_orders', 'contractor_id'], ['contractor_payments', 'contractor_id'],
                ['material_issues', 'issued_to_contractor_id'],
            ],
        ];
    }
}
