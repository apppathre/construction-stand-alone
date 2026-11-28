<?php

namespace App\Controllers;

/**
 * Sites — central hub / project site stores.
 * Stock on-hand lives here. Floors, racks and bins are managed under Locations (site_locations).
 */
class LocationsController extends MasterController
{
    protected function cfg(): array
    {
        return [
            'table'    => 'locations',
            'singular' => 'Site',
            'title'    => 'Sites',
            'subtitle' => 'Civil construction stores — central hub and project site godowns. Stock is held here; floors / racks are Locations inside each site.',
            'icon'     => 'bi-geo-alt',
            'select'   => 'p.name AS project_name, u.name AS incharge_name, IF(t.is_central = 1, \'Central hub\', \'Project site\') AS kind,
                (SELECT COUNT(*) FROM site_locations sl WHERE sl.site_id = t.id AND sl.is_active = 1) AS location_count',
            'joins'    => [
                ['projects p', 'p.id = t.project_id'],
                ['users u', 'u.id = t.incharge_user_id'],
            ],
            'order'   => 't.is_central DESC, t.name ASC',
            'headerActions' => [
                ['url' => 'siteLocations', 'label' => 'Manage locations', 'icon' => 'bi-diagram-3'],
            ],
            'columns' => [
                ['key' => 'name', 'label' => 'Site'],
                ['key' => 'kind', 'label' => 'Type'],
                ['key' => 'project_name', 'label' => 'Project'],
                ['key' => 'location_count', 'label' => 'Locations'],
                ['key' => 'incharge_name', 'label' => 'In-charge'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Site name', 'required' => true, 'max' => 200, 'help' => 'e.g. Central godown, Tower A site store'],
                ['name' => 'is_central', 'label' => 'Central hub (not tied to a project)', 'type' => 'checkbox'],
                ['name' => 'project_id', 'label' => 'Project', 'type' => 'select', 'null' => true, 'options' => $this->crud->options('projects', "CONCAT(code, ' — ', name)", [], 'code ASC'), 'help' => 'Required for a project site; leave empty for the central hub.'],
                ['name' => 'incharge_user_id', 'label' => 'Store in-charge', 'type' => 'select', 'null' => true, 'options' => $this->crud->options('users', 'name', ['is_active' => 1])],
            ],
            'refs' => [
                ['site_locations', 'site_id'],
                ['stock_movements', 'location_id'], ['grns', 'location_id'], ['purchase_orders', 'target_location_id'],
                ['stock_transfers', 'from_location_id'], ['stock_transfers', 'to_location_id'], ['material_issues', 'location_id'],
                ['material_returns', 'location_id'], ['material_sales', 'location_id'], ['purchase_returns', 'location_id'],
            ],
        ];
    }

    protected function prepare(array $data, ?int $id, array $cfg): array|string
    {
        $data['name'] = trim((string) ($data['name'] ?? ''));
        if ($data['name'] === '') {
            return 'Site name is required.';
        }
        if ((int) ($data['is_central'] ?? 0) === 1) {
            $data['project_id'] = null;
        } elseif (empty($data['project_id'])) {
            return 'Project is required for a project site.';
        }

        return $data;
    }
}
