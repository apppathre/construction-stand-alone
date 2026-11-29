<?php

namespace App\Controllers;

use App\Services\DocumentAttachService;
use App\Services\ImageResizeService;

/**
 * Professional project file for civil construction business —
 * style, work scope, contract, consultants, RERA, scale, unit mix, image.
 */
class ProjectsController extends MasterController
{
    private const TYPES = [
        'FLAT'       => 'Apartment / flat',
        'BUNGALOW'   => 'Bungalow',
        'VILLA'      => 'Villa',
        'TOWNSHIP'   => 'Township',
        'PLOTTED'    => 'Plotted development',
        'COMMERCIAL' => 'Commercial',
        'MIXED'      => 'Mixed use',
        'INFRA'      => 'Infrastructure',
        'OTHER'      => 'Other',
    ];

    private const WORK_SCOPE = [
        'CIVIL'      => 'Civil / structure',
        'FINISHING'  => 'Finishing / interiors',
        'MEP'        => 'MEP (mech. / elec. / plumbing)',
        'TURNKEY'    => 'Turnkey / EPC',
        'INFRA'      => 'Infrastructure works',
        'OTHER'      => 'Other',
    ];

    private const CONTRACT = [
        'ITEM_RATE' => 'Item rate / BOQ',
        'LUMPSUM'   => 'Lumpsum',
        'COST_PLUS' => 'Cost plus',
        'LABOUR'    => 'Labour only',
        'CLIENT'    => 'Client supply + labour',
        'OTHER'     => 'Other',
    ];

    private const STATUS = [
        'PLANNING'  => 'Planning',
        'ACTIVE'    => 'Active',
        'ON_HOLD'   => 'On hold',
        'COMPLETED' => 'Completed',
    ];

    private const OWNERSHIP = [
        'OWN'         => 'Own plot',
        'JV'          => 'Joint venture',
        'DEVELOPMENT' => 'Development rights',
        'CLIENT'      => 'Client contract',
    ];

    protected function cfg(): array
    {
        return [
            'table'      => 'projects',
            'singular'   => 'Project',
            'title'      => 'Projects',
            'subtitle'   => 'Civil construction project file — style, work scope, contract, consultants, RERA, unit mix & site identity',
            'icon'       => 'bi-building',
            'drawerClass'=> 'master-drawer--xl',
            'order'      => 't.id DESC',
            'headerActions' => [
                ['url' => 'estimates', 'label' => 'Estimates', 'icon' => 'bi-list-check'],
                ['url' => 'projectExpense', 'label' => 'Project Expense', 'icon' => 'bi-clipboard-data'],
                ['url' => 'reraProjectCheck', 'label' => 'RERA Project Check', 'icon' => 'bi-clipboard-check'],
                ['url' => 'projectUnits', 'label' => 'Unit Allotment Book', 'icon' => 'bi-journal-bookmark'],
            ],
            'rowLinks' => [
                ['key' => 'estimates_url', 'label' => 'Estimates', 'icon' => 'bi-list-check'],
                ['key' => 'expense_url', 'label' => 'Project Expense', 'icon' => 'bi-clipboard-data'],
                ['key' => 'rera_check_url', 'label' => 'RERA Project Check', 'icon' => 'bi-clipboard-check'],
                ['key' => 'unit_book_url', 'label' => 'Unit Allotment Book', 'icon' => 'bi-journal-bookmark'],
            ],
            'searchKeys' => [
                'code', 'name', 'client_name', 'city', 'developer_name', 'rera_no',
                'project_type', 'work_scope', 'architect_name', 'structural_consultant',
            ],
            'columns' => [
                ['key' => 'photo_url', 'label' => '', 'type' => 'thumb'],
                ['key' => 'name', 'label' => 'Project', 'type' => 'stack', 'sub' => 'code'],
                ['key' => 'project_type_label', 'label' => 'Style', 'type' => 'badge'],
                ['key' => 'work_scope_label', 'label' => 'Scope'],
                ['key' => 'units_summary', 'label' => 'Units'],
                ['key' => 'estimated_value', 'label' => 'Est. value', 'type' => 'money'],
                ['key' => 'city', 'label' => 'City'],
                ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
            ],
            'fields' => [
                ['name' => '_sec_identity', 'type' => 'section', 'virtual' => true, 'label' => 'Identity', 'help' => 'Name, code, status and recognising image for the job.'],
                ['name' => 'photo', 'label' => 'Project image', 'type' => 'image', 'virtual' => true, 'span' => true, 'help' => 'Site / elevation photo so the project is easy to recognise (JPG/PNG, max ~5 MB).'],
                ['name' => 'code', 'label' => 'Project code', 'required' => true, 'unique' => true, 'max' => 40],
                ['name' => 'name', 'label' => 'Project name', 'required' => true, 'max' => 200, 'span' => true],
                ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'cast' => 'string', 'options' => self::STATUS, 'required' => true, 'default' => 'PLANNING'],
                ['name' => 'start_date', 'label' => 'Start date', 'type' => 'date', 'null' => true],
                ['name' => 'end_date', 'label' => 'Expected completion', 'type' => 'date', 'null' => true],

                ['name' => '_sec_scope', 'type' => 'section', 'virtual' => true, 'label' => 'Style & work scope', 'help' => 'What kind of development and which civil / construction package you are executing.'],
                ['name' => 'project_type', 'label' => 'Project style', 'type' => 'select', 'cast' => 'string', 'required' => true, 'options' => self::TYPES, 'help' => 'Flat scheme, bungalow, villa, township, plotted, commercial, etc.'],
                ['name' => 'work_scope', 'label' => 'Work scope', 'type' => 'select', 'cast' => 'string', 'null' => true, 'options' => self::WORK_SCOPE, 'help' => 'Civil structure, finishing, MEP, turnkey / EPC, or infrastructure.'],
                ['name' => 'contract_type', 'label' => 'Contract type', 'type' => 'select', 'cast' => 'string', 'null' => true, 'options' => self::CONTRACT],
                ['name' => 'ownership', 'label' => 'Ownership model', 'type' => 'select', 'cast' => 'string', 'null' => true, 'options' => self::OWNERSHIP],
                ['name' => 'estimated_value', 'label' => 'Estimated contract value (₹)', 'type' => 'money', 'null' => true, 'default' => 0, 'min' => 0],

                ['name' => '_sec_scale', 'type' => 'section', 'virtual' => true, 'label' => 'Scale & unit mix', 'help' => 'Towers, floors, plot area, and each saleable / build type with count and built-up.'],
                ['name' => 'towers_wings', 'label' => 'Towers / wings', 'type' => 'number', 'null' => true, 'default' => 0, 'min' => 0],
                ['name' => 'floors_count', 'label' => 'Floors (typical)', 'type' => 'number', 'null' => true, 'default' => 0, 'min' => 0],
                ['name' => 'plot_area_sqft', 'label' => 'Plot area (sq.ft)', 'type' => 'number', 'null' => true, 'step' => '0.01', 'min' => 0],
                [
                    'name'    => 'unit_mix',
                    'label'   => 'Unit mix',
                    'type'    => 'repeater',
                    'virtual' => true,
                    'span'    => true,
                    'help'    => 'Add each type (e.g. 2BHK, Villa A, Shop) with no. of units and built-up sq.ft per unit. Carpet cannot exceed built-up.',
                    'columns' => [
                        ['key' => 'unit_label', 'label' => 'What (type)', 'placeholder' => 'e.g. 2BHK / Villa A'],
                        ['key' => 'unit_count', 'label' => 'No. of units', 'type' => 'number', 'step' => '1', 'min' => '1'],
                        ['key' => 'built_up_sqft', 'label' => 'Built-up sq.ft', 'type' => 'number', 'step' => '0.01', 'min' => '0'],
                        ['key' => 'carpet_sqft', 'label' => 'Carpet sq.ft', 'type' => 'number', 'step' => '0.01', 'min' => '0'],
                    ],
                ],

                ['name' => '_sec_parties', 'type' => 'section', 'virtual' => true, 'label' => 'Parties & consultants', 'help' => 'Client, promoter and professional team for this job.'],
                ['name' => 'client_name', 'label' => 'Client / owner', 'max' => 200, 'null' => true],
                ['name' => 'developer_name', 'label' => 'Developer / promoter', 'max' => 200, 'null' => true],
                ['name' => 'architect_name', 'label' => 'Architect', 'max' => 200, 'null' => true],
                ['name' => 'structural_consultant', 'label' => 'Structural consultant', 'max' => 200, 'null' => true],
                ['name' => 'pmc_name', 'label' => 'PMC / project manager', 'max' => 200, 'null' => true],

                ['name' => '_sec_compliance', 'type' => 'section', 'virtual' => true, 'label' => 'Compliance & site', 'help' => 'RERA no. here; use header “RERA Project Check” / “Unit Allotment Book” after save to collect docs and track flats.'],
                ['name' => 'rera_no', 'label' => 'RERA no.', 'max' => 80, 'null' => true],
                ['name' => 'plot_survey', 'label' => 'Plot / survey / CTS', 'max' => 120, 'null' => true],
                ['name' => 'city', 'label' => 'City / town', 'max' => 120, 'null' => true],
                ['name' => 'site_address', 'label' => 'Site address', 'type' => 'textarea', 'null' => true, 'span' => true],
                ['name' => 'description', 'label' => 'Notes / scope remarks', 'type' => 'textarea', 'null' => true, 'span' => true],
            ],
            'filters' => [
                [
                    'name'    => 'status',
                    'label'   => 'Status',
                    'column'  => 't.status',
                    'options' => self::STATUS + ['all' => 'All'],
                    'default' => 'all',
                ],
                [
                    'name'    => 'project_type',
                    'label'   => 'Style',
                    'column'  => 't.project_type',
                    'options' => self::TYPES,
                ],
                [
                    'name'    => 'work_scope',
                    'label'   => 'Scope',
                    'column'  => 't.work_scope',
                    'options' => self::WORK_SCOPE,
                ],
            ],
            'refs' => [
                ['project_unit_types', 'project_id'],
                ['project_rera_docs', 'project_id'],
                ['project_units', 'project_id'],
                ['locations', 'project_id'], ['purchase_orders', 'project_id'], ['material_issues', 'project_id'],
                ['contractor_work_orders', 'project_id'], ['project_estimates', 'project_id'], ['contractor_payments', 'project_id'],
            ],
        ];
    }

    protected function prepare(array $data, ?int $id, array $cfg): array|string
    {
        $data['code'] = strtoupper(trim((string) ($data['code'] ?? '')));
        if ($data['code'] === '') {
            return 'Project code is required.';
        }
        if ($this->crud->isDuplicate('projects', 'code', $data['code'], $id)) {
            return 'Project code "' . $data['code'] . '" already exists.';
        }

        $type   = strtoupper(trim((string) ($data['project_type'] ?? '')));
        $legacy = [
            'RESIDENTIAL' => 'FLAT',
            'COMMERCIAL'  => 'COMMERCIAL',
            'MIXED'       => 'MIXED',
            'INFRA'       => 'INFRA',
            'OTHER'       => 'OTHER',
        ];
        if (! isset(self::TYPES[$type]) && isset($legacy[$type])) {
            $type = $legacy[$type];
        }
        if ($type === '' || ! isset(self::TYPES[$type])) {
            return 'Choose a project style (flat, bungalow, villa, township, etc.).';
        }
        $data['project_type'] = $type;

        $scope = strtoupper(trim((string) ($data['work_scope'] ?? '')));
        if ($scope !== '' && ! isset(self::WORK_SCOPE[$scope])) {
            return 'Choose a valid work scope.';
        }
        $data['work_scope'] = $scope !== '' ? $scope : null;

        $contract = strtoupper(trim((string) ($data['contract_type'] ?? '')));
        if ($contract !== '' && ! isset(self::CONTRACT[$contract])) {
            return 'Choose a valid contract type.';
        }
        $data['contract_type'] = $contract !== '' ? $contract : null;

        foreach (['estimated_value', 'plot_area_sqft'] as $moneyLike) {
            if (! array_key_exists($moneyLike, $data) || $data[$moneyLike] === null || $data[$moneyLike] === '') {
                $data[$moneyLike] = null;
            } else {
                $val = round((float) $data[$moneyLike], 2);
                if ($val < 0) {
                    return 'Values cannot be negative.';
                }
                $data[$moneyLike] = $val;
            }
        }
        foreach (['towers_wings', 'floors_count'] as $intKey) {
            $data[$intKey] = max(0, (int) ($data[$intKey] ?? 0));
        }

        $mixCheck = $this->parseUnitMix($this->request->getPost('unit_mix'));
        if (is_string($mixCheck)) {
            return $mixCheck;
        }

        unset(
            $data['photo'],
            $data['photo_url'],
            $data['unit_mix'],
            $data['units_summary'],
            $data['project_type_label'],
            $data['work_scope_label']
        );

        return $data;
    }

    protected function afterSave(int $id, array $saved, bool $isNew, array $input): void
    {
        $lines = $this->parseUnitMix($this->request->getPost('unit_mix'));
        if (is_string($lines)) {
            throw new \RuntimeException($lines);
        }
        $this->syncUnitMix($id, $lines);

        $file = $this->request->getFile('photo');
        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return;
        }
        $dir = DocumentAttachService::uploadRoot() . 'projects' . DIRECTORY_SEPARATOR;
        $res = (new ImageResizeService())->saveResized($file, $dir, 'p' . $id, 640);
        if (! ($res['ok'] ?? false)) {
            throw new \RuntimeException($res['message'] ?? 'Could not save project image.');
        }
        $old = db_connect()->table('projects')->select('photo_path')->where('id', $id)->get()->getRow();
        if ($old && ! empty($old->photo_path)) {
            $prev = $dir . $old->photo_path;
            if (is_file($prev)) {
                @unlink($prev);
            }
        }
        db_connect()->table('projects')->where('id', $id)->update(['photo_path' => $res['file']]);
    }

    protected function afterRows(array $rows): array
    {
        $byProject = $this->unitMixByProject(array_map(static fn ($r) => (int) $r['id'], $rows));
        foreach ($rows as &$row) {
            $pid  = (int) $row['id'];
            $path = trim((string) ($row['photo_path'] ?? ''));
            $row['photo_url']          = $path !== '' ? base_url('uploads/projects/' . $path) : '';
            $row['project_type_label'] = self::TYPES[(string) ($row['project_type'] ?? '')] ?? (string) ($row['project_type'] ?? '');
            $row['work_scope_label']   = self::WORK_SCOPE[(string) ($row['work_scope'] ?? '')] ?? (string) ($row['work_scope'] ?? '—');
            $mix                       = $byProject[$pid] ?? [];
            $row['unit_mix']           = $mix;
            $row['estimates_url']      = site_url('estimates?project_id=' . $pid);
            $row['expense_url']        = site_url('projectExpense?project_id=' . $pid);
            $row['rera_check_url']     = site_url('reraProjectCheck?project_id=' . $pid);
            $row['unit_book_url']      = site_url('projectUnits?project_id=' . $pid);
            $total                     = (int) ($row['total_units'] ?? 0);
            if ($total <= 0 && $mix !== []) {
                foreach ($mix as $line) {
                    $total += (int) ($line['unit_count'] ?? 0);
                }
            }
            $built = (float) ($row['total_built_up_sqft'] ?? 0);
            $row['units_summary'] = $total > 0
                ? ($total . ' unit' . ($total === 1 ? '' : 's')
                    . ($mix !== [] ? ' · ' . count($mix) . ' type' . (count($mix) === 1 ? '' : 's') : '')
                    . ($built > 0 ? ' · ' . rtrim(rtrim(number_format($built, 0, '.', ','), '0'), '.') . ' sq.ft' : ''))
                : '—';
        }
        unset($row);

        return $rows;
    }

    protected function beforeDelete(int $id): ?string
    {
        $row = $this->crud->get('projects', $id);
        if ($row && ! empty($row['photo_path'])) {
            $file = DocumentAttachService::uploadRoot() . 'projects' . DIRECTORY_SEPARATOR . $row['photo_path'];
            if (is_file($file)) {
                @unlink($file);
            }
        }
        if (db_connect()->tableExists('project_unit_types')) {
            db_connect()->table('project_unit_types')->where('project_id', $id)->delete();
        }

        return null;
    }

    /**
     * @return list<array{unit_label:string,unit_count:int,built_up_sqft:?float,carpet_sqft:?float}>|string
     */
    private function parseUnitMix(mixed $raw): array|string
    {
        if ($raw === null || $raw === '') {
            return [];
        }
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            if (! is_array($decoded)) {
                return 'Unit mix data is invalid.';
            }
            $raw = $decoded;
        }
        if (! is_array($raw)) {
            return 'Unit mix data is invalid.';
        }

        $out   = [];
        $order = 0;
        foreach ($raw as $line) {
            if (! is_array($line)) {
                continue;
            }
            $label = trim((string) ($line['unit_label'] ?? ''));
            $count = (int) ($line['unit_count'] ?? 0);
            $built = $line['built_up_sqft'] ?? null;
            $carp  = $line['carpet_sqft'] ?? null;
            if ($label === '' && $count <= 0 && ($built === null || $built === '') && ($carp === null || $carp === '')) {
                continue;
            }
            if ($label === '') {
                return 'Each unit mix row needs a type name (e.g. 2BHK, Villa A).';
            }
            if ($count <= 0) {
                return 'Unit "' . $label . '" needs a count of at least 1.';
            }
            $builtUp = ($built === null || $built === '') ? null : round((float) $built, 2);
            $carpet  = ($carp === null || $carp === '') ? null : round((float) $carp, 2);
            if ($builtUp !== null && $builtUp < 0) {
                return 'Built-up for "' . $label . '" cannot be negative.';
            }
            if ($carpet !== null && $carpet < 0) {
                return 'Carpet area for "' . $label . '" cannot be negative.';
            }
            if ($builtUp !== null && $carpet !== null && $carpet > $builtUp) {
                return 'Carpet area for "' . $label . '" cannot exceed built-up.';
            }
            $out[] = [
                'unit_label'    => mb_substr($label, 0, 120),
                'unit_count'    => $count,
                'built_up_sqft' => $builtUp,
                'carpet_sqft'   => $carpet,
                'sort_order'    => $order++,
            ];
        }

        return $out;
    }

    /** @param list<array{unit_label:string,unit_count:int,built_up_sqft:?float,carpet_sqft:?float,sort_order:int}> $lines */
    private function syncUnitMix(int $projectId, array $lines): void
    {
        $db = db_connect();
        if (! $db->tableExists('project_unit_types')) {
            return;
        }
        $db->table('project_unit_types')->where('project_id', $projectId)->delete();
        $now   = date('Y-m-d H:i:s');
        $total = 0;
        $built = 0.0;
        foreach ($lines as $line) {
            $count = (int) $line['unit_count'];
            $total += $count;
            if ($line['built_up_sqft'] !== null) {
                $built += $count * (float) $line['built_up_sqft'];
            }
            $db->table('project_unit_types')->insert([
                'project_id'    => $projectId,
                'unit_label'    => $line['unit_label'],
                'unit_count'    => $count,
                'built_up_sqft' => $line['built_up_sqft'],
                'carpet_sqft'   => $line['carpet_sqft'],
                'sort_order'    => (int) $line['sort_order'],
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
        }
        $update = [];
        if ($db->fieldExists('total_units', 'projects')) {
            $update['total_units'] = $total;
        }
        if ($db->fieldExists('total_built_up_sqft', 'projects')) {
            $update['total_built_up_sqft'] = round($built, 2);
        }
        if ($update !== []) {
            $db->table('projects')->where('id', $projectId)->update($update);
        }
    }

    /**
     * @param list<int> $projectIds
     * @return array<int,list<array<string,mixed>>>
     */
    private function unitMixByProject(array $projectIds): array
    {
        $projectIds = array_values(array_filter(array_map('intval', $projectIds)));
        if ($projectIds === [] || ! db_connect()->tableExists('project_unit_types')) {
            return [];
        }
        $out = [];
        foreach (db_connect()->table('project_unit_types')
            ->whereIn('project_id', $projectIds)
            ->orderBy('sort_order', 'asc')
            ->orderBy('id', 'asc')
            ->get()->getResultArray() as $row) {
            $pid         = (int) $row['project_id'];
            $out[$pid][] = [
                'unit_label'    => (string) $row['unit_label'],
                'unit_count'    => (int) $row['unit_count'],
                'built_up_sqft' => $row['built_up_sqft'] !== null ? (float) $row['built_up_sqft'] : null,
                'carpet_sqft'   => $row['carpet_sqft'] !== null ? (float) $row['carpet_sqft'] : null,
            ];
        }

        return $out;
    }
}
