<?php

namespace App\Controllers;

use App\Services\RoleAclService;
use App\Services\SiteContextService;

class UsersController extends MasterController
{
    private ?string $prevUserRole = null;

    protected function cfg(): array
    {
        $sites = $this->crud->options(
            'locations',
            "CONCAT(name, IF(is_central = 1, ' (central)', ''))",
            [],
            'is_central DESC, name ASC'
        );

        return [
            'table'    => 'users',
            'singular' => 'User',
            'title'    => 'Users',
            'subtitle' => 'Portal accounts and site access — Administrators always get all sites; other roles need allocated sites for inventory',
            'icon'     => 'bi-person-gear',
            'order'    => 't.name ASC',
            'hide'     => ['password_hash'],
            'select'   => '(SELECT COUNT(*) FROM user_site_access usa WHERE usa.user_id = t.id) AS site_count',
            'columns'  => [
                ['key' => 'name', 'label' => 'Name'],
                ['key' => 'email', 'label' => 'Email'],
                ['key' => 'role', 'label' => 'Role', 'type' => 'badge'],
                ['key' => 'sites_display', 'label' => 'Sites'],
                ['key' => 'is_active', 'label' => 'Active', 'type' => 'bool'],
                ['key' => 'created_at', 'label' => 'Created'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Full name', 'required' => true, 'max' => 120],
                ['name' => 'email', 'label' => 'Email (login)', 'type' => 'email', 'required' => true, 'unique' => true],
                ['name' => 'role', 'label' => 'Role', 'type' => 'select', 'cast' => 'string', 'required' => true, 'default' => 'STOREKEEPER', 'options' => RoleAclService::ROLES],
                [
                    'name'    => 'contractor_id',
                    'label'   => 'Linked contractor',
                    'type'    => 'select',
                    'null'    => true,
                    'options' => $this->crud->options('contractors', 'name', ['is_active' => 1], 'name ASC'),
                    'help'    => 'Required when role is Contractor — scopes their portal to this party.',
                ],
                ['name' => 'password', 'label' => 'Password', 'type' => 'password', 'virtual' => true, 'help' => 'Required for new users. Leave blank to keep the current password.'],
                [
                    'name'         => 'site_ids',
                    'label'        => 'Allowed sites',
                    'type'         => 'checklist',
                    'virtual'      => true,
                    'span'         => true,
                    'options'      => $sites,
                    'lockWhenRole' => 'ADMIN',
                    'lockMessage'  => 'Administrators always have all sites — no allocation needed.',
                    'help'         => 'Required for staff roles (not Contractor). First ticked site becomes the default working site on login.',
                ],
                ['name' => 'is_active', 'label' => 'Active', 'type' => 'checkbox', 'default' => 1],
            ],
            'refs' => [
                ['user_logged_sessions', 'user_id'], ['user_site_access', 'user_id'],
                ['purchase_orders', 'created_by'], ['grns', 'created_by'],
                ['material_issues', 'created_by'], ['material_sales', 'created_by'], ['stock_movements', 'created_by'],
                ['locations', 'incharge_user_id'],
            ],
        ];
    }

    protected function prepare(array $data, ?int $id, array $cfg): array|string
    {
        $this->prevUserRole = null;
        if ($id !== null) {
            $old = db_connect()->table('users')->select('role')->where('id', $id)->get()->getRow();
            $this->prevUserRole = $old ? strtoupper((string) $old->role) : null;
        }

        $password = (string) ($data['password'] ?? '');
        if ($id === null && strlen($password) < 6) {
            return 'Password is required (minimum 6 characters) for a new user.';
        }
        if ($password !== '' && strlen($password) < 6) {
            return 'Password must be at least 6 characters.';
        }
        if ($this->crud->isDuplicate('users', 'email', $data['email'], $id)) {
            return 'Email "' . $data['email'] . '" is already used.';
        }

        $role = strtoupper(trim((string) ($data['role'] ?? '')));
        $contractorId = (int) ($data['contractor_id'] ?? 0);
        if ($role === 'CONTRACTOR') {
            if ($contractorId <= 0) {
                return 'Link a contractor when the role is Contractor.';
            }
            $data['contractor_id'] = $contractorId;
        } else {
            $data['contractor_id'] = $contractorId > 0 ? $contractorId : null;
        }
        if ($role !== 'ADMIN' && $role !== 'CONTRACTOR') {
            $raw = $this->request->getPost('site_ids');
            $ids = is_array($raw) ? array_values(array_filter(array_map('intval', $raw))) : [];
            if ($ids === []) {
                return 'Assign at least one site for this role, or set the role to Administrator.';
            }
        }

        if ($id !== null) {
            $stillAdmin = $role === 'ADMIN' && (int) $data['is_active'] === 1;
            if (! $stillAdmin) {
                $others = db_connect()->table('users')->where(['role' => 'ADMIN', 'is_active' => 1])->where('id !=', $id)->countAllResults();
                $isAdminNow = db_connect()->table('users')->where(['id' => $id, 'role' => 'ADMIN'])->countAllResults() > 0;
                if ($isAdminNow && $others === 0) {
                    return 'At least one active administrator must remain.';
                }
            }
            if ($id === $this->userId() && (int) $data['is_active'] !== 1) {
                return 'You cannot deactivate your own account.';
            }
        }

        if ($password !== '') {
            $data['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }
        unset($data['password'], $data['site_ids']);

        return $data;
    }

    protected function afterSave(int $id, array $saved, bool $isNew, array $input): void
    {
        (new RoleAclService())->ensureDefaults();
        $role = strtoupper(trim((string) ($saved['role'] ?? $this->request->getPost('role') ?? '')));
        $acl = new \App\Services\MenuAclService();
        // New users or job-role change: replace packs from auto-alloc. Else fill only if empty.
        if ($isNew || ($this->prevUserRole !== null && $this->prevUserRole !== $role)) {
            $acl->applyAutoMenuGroups($id, $role, true);
        } else {
            $acl->applyAutoMenuGroups($id, $role, false);
        }

        $svc = new SiteContextService();
        if ($role === 'ADMIN' || $role === 'CONTRACTOR') {
            // Admins: all sites. Contractors: no inventory site scope required.
            $svc->syncUserSites($id, []);

            return;
        }
        $raw = $this->request->getPost('site_ids');
        $ids = is_array($raw) ? $raw : [];
        // Preserve checkbox order so the first ticked site becomes the default working site on login.
        $svc->syncUserSites($id, $ids);
    }

    protected function afterRows(array $rows): array
    {
        $svc = new SiteContextService();
        foreach ($rows as &$row) {
            $ids = $svc->siteIdsForUser((int) $row['id']);
            $row['site_ids'] = $ids;
            if (strtoupper((string) ($row['role'] ?? '')) === 'ADMIN') {
                $row['sites_display'] = 'All sites';
            } else {
                $n = count($ids);
                $row['sites_display'] = $n > 0 ? ($n . ' site' . ($n === 1 ? '' : 's')) : 'None';
            }
        }
        unset($row);

        return $rows;
    }

    protected function beforeDelete(int $id): ?string
    {
        if ($id === $this->userId()) {
            return 'You cannot delete your own account.';
        }
        $row = $this->crud->get('users', $id);
        if ($row && $row['role'] === 'ADMIN') {
            $others = db_connect()->table('users')->where(['role' => 'ADMIN', 'is_active' => 1])->where('id !=', $id)->countAllResults();
            if ($others === 0) {
                return 'At least one active administrator must remain.';
            }
        }
        $db = db_connect();
        if ($db->tableExists('user_site_access')) {
            $db->table('user_site_access')->where('user_id', $id)->delete();
        }
        if ($db->tableExists('menu_user_group_maps')) {
            $db->table('menu_user_group_maps')->where('user_id', $id)->delete();
        }
        if ($db->tableExists('dash_user_layout')) {
            $db->table('dash_user_layout')->where('user_id', $id)->delete();
        }

        return null;
    }
}
