<?php

namespace App\Controllers;

/** Daily-wage labourers master. */
class LabourersController extends MasterController
{
    protected function cfg(): array
    {
        $projects = $this->crud->options('projects', "CONCAT(code, ' — ', name)", [], 'code ASC');

        return [
            'table'    => 'labourers',
            'singular' => 'Labourer',
            'subtitle' => 'Site wage workers (day rate)',
            'order'    => 't.name ASC',
            'select'   => 'p.name AS project_name',
            'joins'    => [['projects p', 'p.id = t.project_id']],
            'filters'  => [['name' => 'project_id', 'label' => 'Project', 'column' => 't.project_id', 'options' => $projects]],
            'columns'  => [
                ['key' => 'name', 'label' => 'Name'],
                ['key' => 'trade', 'label' => 'Trade'],
                ['key' => 'phone', 'label' => 'Phone'],
                ['key' => 'day_rate', 'label' => 'Day rate', 'type' => 'money'],
                ['key' => 'pay_basis', 'label' => 'Pay basis', 'type' => 'badge'],
                ['key' => 'project_name', 'label' => 'Default project'],
                ['key' => 'is_active', 'label' => 'Active', 'type' => 'bool'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Name', 'required' => true, 'max' => 160],
                ['name' => 'trade', 'label' => 'Trade', 'null' => true, 'max' => 80],
                ['name' => 'phone', 'label' => 'Phone', 'null' => true, 'max' => 20],
                ['name' => 'day_rate', 'label' => 'Day rate (₹)', 'type' => 'money', 'required' => true, 'min' => 0],
                [
                    'name'    => 'pay_basis',
                    'label'   => 'Pay basis',
                    'type'    => 'select',
                    'cast'    => 'string',
                    'required'=> true,
                    'default' => 'wage',
                    'options' => ['wage' => 'Daily wage (muster)', 'salary' => 'Salary (not in muster pay)'],
                    'help'    => 'Chowkidar / guard / supervisor on salary stay out of wage pay runs.',
                ],
                ['name' => 'project_id', 'label' => 'Default project', 'type' => 'select', 'null' => true, 'options' => $projects],
                ['name' => 'is_active', 'label' => 'Active', 'type' => 'checkbox', 'default' => 1],
            ],
            'refs' => [
                ['labour_attendance', 'labourer_id'],
                ['labour_wage_payment_lines', 'labourer_id'],
            ],
        ];
    }
}
