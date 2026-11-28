<?php

namespace App\Controllers;

/**
 * In-site locations — floors, racks, shelves, rooms, zones inside a Site.
 * Stock balances stay on the Site (locations table); these rows organise space within it.
 */
class SiteLocationsController extends MasterController
{
    private const TYPES = [
        'FLOOR' => 'Floor',
        'ZONE'  => 'Zone / bay',
        'ROOM'  => 'Room / godown',
        'RACK'  => 'Rack',
        'SHELF' => 'Shelf / bin',
        'OTHER' => 'Other',
    ];

    protected function cfg(): array
    {
        $sites = $this->siteOptions();

        return [
            'table'    => 'site_locations',
            'singular' => 'Location',
            'title'    => 'Locations',
            'subtitle' => 'In-site places for a construction store — floor, zone, room, rack, shelf. Stock stays on the Site; these organise space professionally.',
            'icon'     => 'bi-diagram-3',
            'select'   => 's.name AS site_name, IF(s.is_central = 1, \'Central hub\', COALESCE(p.name, \'Project site\')) AS site_kind, parent.name AS parent_name',
            'joins'    => [
                ['locations s', 's.id = t.site_id'],
                ['projects p', 'p.id = s.project_id'],
                ['site_locations parent', 'parent.id = t.parent_id'],
            ],
            'order'      => 's.is_central DESC, s.name ASC, t.sort_order ASC, t.name ASC',
            'searchKeys' => ['code', 'name', 'site_name', 'location_type'],
            'headerActions' => [
                ['url' => 'locations', 'label' => 'Manage sites', 'icon' => 'bi-geo-alt'],
            ],
            'filters' => [
                [
                    'name'    => 'site_id',
                    'label'   => 'Site',
                    'column'  => 't.site_id',
                    'options' => $sites,
                ],
                [
                    'name'    => 'location_type',
                    'label'   => 'Type',
                    'column'  => 't.location_type',
                    'options' => self::TYPES,
                ],
                [
                    'name'    => 'is_active',
                    'label'   => 'Status',
                    'column'  => 't.is_active',
                    'default' => '1',
                    'options' => ['1' => 'Active', '0' => 'Inactive', 'all' => 'All'],
                ],
            ],
            'columns' => [
                ['key' => 'name', 'label' => 'Location', 'type' => 'stack', 'sub' => 'code'],
                ['key' => 'location_type', 'label' => 'Type', 'type' => 'badge'],
                ['key' => 'site_name', 'label' => 'Site'],
                ['key' => 'parent_name', 'label' => 'Under'],
                ['key' => 'sort_order', 'label' => 'Sort'],
                ['key' => 'is_active', 'label' => 'Status', 'type' => 'bool'],
            ],
            'fields' => [
                ['name' => 'site_id', 'label' => 'Site', 'type' => 'select', 'required' => true, 'options' => $sites, 'help' => 'Which site store this place belongs to.'],
                ['name' => 'location_type', 'label' => 'Type', 'type' => 'select', 'required' => true, 'cast' => 'string', 'options' => self::TYPES, 'default' => 'RACK'],
                ['name' => 'code', 'label' => 'Code', 'required' => true, 'max' => 40, 'help' => 'Short code unique within the site (e.g. F1, R-A3).'],
                ['name' => 'name', 'label' => 'Name', 'required' => true, 'max' => 200, 'span' => true, 'help' => 'e.g. Floor 1, Rack A, Shelf B2'],
                ['name' => 'parent_id', 'label' => 'Parent location', 'type' => 'select', 'null' => true, 'options' => $this->parentOptions(), 'help' => 'Optional: rack under a floor, shelf under a rack. Must be the same site.'],
                ['name' => 'sort_order', 'label' => 'Sort order', 'type' => 'number', 'default' => 0, 'min' => 0],
                ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'null' => true, 'span' => true],
                ['name' => 'is_active', 'label' => 'Active', 'type' => 'checkbox', 'default' => 1],
            ],
            'refs' => [
                ['site_locations', 'parent_id'],
            ],
            'softDelete' => true,
        ];
    }

    protected function prepare(array $data, ?int $id, array $cfg): array|string
    {
        $siteId = (int) ($data['site_id'] ?? 0);
        if ($siteId <= 0 || ! $this->crud->get('locations', $siteId)) {
            return 'Choose a valid site.';
        }

        $data['code'] = strtoupper(trim((string) ($data['code'] ?? '')));
        $data['name'] = trim((string) ($data['name'] ?? ''));
        if ($data['code'] === '') {
            return 'Location code is required.';
        }
        if ($data['name'] === '') {
            return 'Location name is required.';
        }

        $type = strtoupper((string) ($data['location_type'] ?? ''));
        if (! isset(self::TYPES[$type])) {
            return 'Choose a valid location type.';
        }
        $data['location_type'] = $type;
        $data['sort_order']    = max(0, (int) ($data['sort_order'] ?? 0));
        $data['is_active']     = (int) ($data['is_active'] ?? 0) === 1 ? 1 : 0;

        $parentId = ! empty($data['parent_id']) ? (int) $data['parent_id'] : null;
        if ($parentId !== null) {
            if ($id !== null && $parentId === $id) {
                return 'A location cannot be its own parent.';
            }
            $parent = $this->crud->get('site_locations', $parentId);
            if ($parent === null) {
                return 'Parent location was not found.';
            }
            if ((int) $parent['site_id'] !== $siteId) {
                return 'Parent location must belong to the same site.';
            }
            if ($this->wouldCreateCycle($parentId, $id)) {
                return 'That parent would create a circular hierarchy.';
            }
            $depth = $this->ancestorDepth($parentId);
            if ($depth >= 3) {
                return 'Location nesting is limited to 3 levels (e.g. floor → rack → shelf).';
            }
            $data['parent_id'] = $parentId;
        } else {
            $data['parent_id'] = null;
        }

        if ($this->isDuplicateOnSite($siteId, $data['code'], $id)) {
            return 'Code "' . $data['code'] . '" already exists on this site.';
        }

        return $data;
    }

    /** @return array<int,string> */
    private function siteOptions(): array
    {
        return $this->crud->options(
            'locations',
            "CONCAT(name, IF(is_central = 1, ' (central)', ''))",
            [],
            'is_central DESC, name ASC'
        );
    }

    /** @return array<int,string> */
    private function parentOptions(): array
    {
        $db  = db_connect();
        $out = [];
        if (! $db->tableExists('site_locations')) {
            return $out;
        }
        $rows = $db->table('site_locations t')
            ->select('t.id, t.code, t.name, t.location_type, s.name AS site_name', false)
            ->join('locations s', 's.id = t.site_id', 'left')
            ->where('t.is_active', 1)
            ->orderBy('s.name', 'asc')
            ->orderBy('t.sort_order', 'asc')
            ->orderBy('t.name', 'asc')
            ->get()->getResult();
        foreach ($rows as $r) {
            $out[(int) $r->id] = $r->site_name . ' · ' . $r->code . ' — ' . $r->name . ' (' . $r->location_type . ')';
        }

        return $out;
    }

    private function isDuplicateOnSite(int $siteId, string $code, ?int $id): bool
    {
        $b = db_connect()->table('site_locations')->where(['site_id' => $siteId, 'code' => $code]);
        if ($id !== null) {
            $b->where('id !=', $id);
        }

        return $b->countAllResults() > 0;
    }

    private function ancestorDepth(int $parentId): int
    {
        $db    = db_connect();
        $depth = 0;
        $cur   = $parentId;
        while ($cur > 0 && $depth < 10) {
            $row = $db->table('site_locations')->select('parent_id')->where('id', $cur)->get()->getRow();
            if ($row === null) {
                break;
            }
            $depth++;
            $cur = (int) ($row->parent_id ?? 0);
        }

        return $depth;
    }

    private function wouldCreateCycle(int $parentId, ?int $id): bool
    {
        if ($id === null) {
            return false;
        }
        $db  = db_connect();
        $cur = $parentId;
        $seen = 0;
        while ($cur > 0 && $seen < 20) {
            if ($cur === $id) {
                return true;
            }
            $row = $db->table('site_locations')->select('parent_id')->where('id', $cur)->get()->getRow();
            if ($row === null) {
                break;
            }
            $cur = (int) ($row->parent_id ?? 0);
            $seen++;
        }

        return false;
    }
}
