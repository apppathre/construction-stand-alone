<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

/**
 * ERP-style ACL packs: menu_role_groups + menu_role_maps + user/auto maps.
 * Job roles stay on users.role; packs are assigned via menu_user_group_maps.
 * excess: 0 none, 1 view, 2 add/edit, 3 approve/delete, 4 full.
 */
class MenuAclService
{
    public const ACCESS_LABELS = [
        1 => 'View',
        2 => 'Add',
        3 => 'Edit',
        4 => 'Delete',
    ];

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    public function ensureTables(): void
    {
        $this->ensureRoleGroupColumns();
        $this->ensureUserGroupMapsTable();
        $this->ensureAutoRoleMapsTable();
    }

    private function ensureRoleGroupColumns(): void
    {
        if (! $this->db->tableExists('menu_role_groups')) {
            return;
        }
        // Prefer SHOW COLUMNS — CI fieldExists can be stale after an ALTER in the same request.
        $cols = [];
        foreach ($this->db->query('SHOW COLUMNS FROM menu_role_groups')->getResultArray() as $c) {
            $cols[strtolower((string) $c['Field'])] = true;
        }
        if (! isset($cols['remark'])) {
            $this->db->query('ALTER TABLE menu_role_groups ADD COLUMN remark VARCHAR(200) NULL AFTER name');
        }
        if (! isset($cols['is_active'])) {
            $this->db->query('ALTER TABLE menu_role_groups ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER remark');
        }
    }

    private function ensureUserGroupMapsTable(): void
    {
        if ($this->db->tableExists('menu_user_group_maps')) {
            return;
        }
        $this->db->query("
            CREATE TABLE `menu_user_group_maps` (
              `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
              `user_id` INT(11) UNSIGNED NOT NULL,
              `role_group_id` INT(11) UNSIGNED NOT NULL,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uq_mugm_user_group` (`user_id`, `role_group_id`),
              KEY `idx_mugm_group` (`role_group_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    private function ensureAutoRoleMapsTable(): void
    {
        if ($this->db->tableExists('menu_auto_role_maps')) {
            return;
        }
        $this->db->query("
            CREATE TABLE `menu_auto_role_maps` (
              `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
              `role_code` VARCHAR(40) NOT NULL,
              `role_group_id` INT(11) UNSIGNED NOT NULL,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uq_marm_role_group` (`role_code`, `role_group_id`),
              KEY `idx_marm_group` (`role_group_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    /**
     * Seed packs from job roles, migrate users.role → user maps, seed auto maps.
     */
    public function migrateAndSeed(): void
    {
        $this->ensureTables();
        (new RoleAclService($this->db))->ensureDefaults();
        $this->seedAutoRoleMaps();
        $this->migrateUsersToGroupMaps();
        $this->ensureAdminPackFullAccess();
    }

    public function seedAutoRoleMaps(): void
    {
        if (! $this->db->tableExists('menu_auto_role_maps') || ! $this->db->tableExists('menu_role_groups')) {
            return;
        }
        foreach (RoleAclService::ROLES as $code => $_name) {
            $group = $this->db->table('menu_role_groups')->where('role_code', $code)->get()->getRow();
            if ($group === null) {
                continue;
            }
            $exists = $this->db->table('menu_auto_role_maps')
                ->where(['role_code' => $code, 'role_group_id' => (int) $group->id])
                ->countAllResults();
            if ($exists > 0) {
                continue;
            }
            $this->db->table('menu_auto_role_maps')->insert([
                'role_code'     => $code,
                'role_group_id' => (int) $group->id,
            ]);
        }
    }

    /** Existing installs: one pack per users.role when user has no maps yet. */
    public function migrateUsersToGroupMaps(): void
    {
        if (! $this->db->tableExists('menu_user_group_maps') || ! $this->db->tableExists('users')) {
            return;
        }
        $adminGroup = $this->db->table('menu_role_groups')->where('role_code', 'ADMIN')->get()->getRow();
        $adminId    = $adminGroup ? (int) $adminGroup->id : 0;
        $byCode     = [];
        foreach ($this->db->table('menu_role_groups')->get()->getResult() as $g) {
            $byCode[(string) $g->role_code] = (int) $g->id;
        }

        foreach ($this->db->table('users')->select('id, role')->where('is_active', 1)->get()->getResult() as $u) {
            $uid = (int) $u->id;
            if ($this->db->table('menu_user_group_maps')->where('user_id', $uid)->countAllResults() > 0) {
                continue;
            }
            $code    = strtoupper((string) $u->role);
            $groupId = $byCode[$code] ?? $adminId;
            if ($groupId < 1) {
                continue;
            }
            $this->db->table('menu_user_group_maps')->insert([
                'user_id'       => $uid,
                'role_group_id' => $groupId,
            ]);
        }
    }

    public function ensureAdminPackFullAccess(): void
    {
        $group = $this->db->table('menu_role_groups')->where('role_code', 'ADMIN')->get()->getRow();
        if ($group === null) {
            return;
        }
        $groupId = (int) $group->id;
        foreach ($this->db->table('menu_main')->select('id')->get()->getResult() as $menu) {
            $menuId = (int) $menu->id;
            $row    = $this->db->table('menu_role_maps')
                ->where(['role_group_id' => $groupId, 'menu_id' => $menuId])
                ->get()->getRow();
            if ($row) {
                if ((int) $row->excess !== 4) {
                    $this->db->table('menu_role_maps')->where('id', (int) $row->id)->update(['excess' => 4]);
                }
            } else {
                $this->db->table('menu_role_maps')->insert([
                    'role_group_id' => $groupId,
                    'menu_id'       => $menuId,
                    'excess'        => 4,
                ]);
            }
        }
        $cols = [];
        foreach ($this->db->query('SHOW COLUMNS FROM menu_role_groups')->getResultArray() as $c) {
            $cols[strtolower((string) $c['Field'])] = true;
        }
        if (isset($cols['is_active'])) {
            $this->db->table('menu_role_groups')->where('id', $groupId)->update(['is_active' => 1]);
        }

        // Every pack gets at least View on My dashboard layout.
        $layout = $this->db->table('menu_main')->groupStart()
            ->where('menu_key', 'myDashboardLayout')
            ->orWhere('controller', 'myDashboardLayout')
            ->groupEnd()
            ->get()->getRow();
        if ($layout) {
            $layoutId = (int) $layout->id;
            foreach ($this->db->table('menu_role_groups')->select('id')->get()->getResult() as $g) {
                $gid = (int) $g->id;
                $row = $this->db->table('menu_role_maps')
                    ->where(['role_group_id' => $gid, 'menu_id' => $layoutId])
                    ->get()->getRow();
                if ($row === null) {
                    $this->db->table('menu_role_maps')->insert([
                        'role_group_id' => $gid,
                        'menu_id'       => $layoutId,
                        'excess'        => 1,
                    ]);
                } elseif ((int) $row->excess < 1) {
                    $this->db->table('menu_role_maps')->where('id', (int) $row->id)->update(['excess' => 1]);
                }
            }
        }
    }

    /** Grant a newly created menu to ADMIN pack at excess 4; other packs get 0. */
    public function grantNewMenuToPacks(int $menuId): void
    {
        if ($menuId < 1 || ! $this->db->tableExists('menu_role_groups')) {
            return;
        }
        foreach ($this->db->table('menu_role_groups')->get()->getResult() as $g) {
            $groupId = (int) $g->id;
            $exists  = $this->db->table('menu_role_maps')
                ->where(['role_group_id' => $groupId, 'menu_id' => $menuId])
                ->countAllResults();
            if ($exists > 0) {
                continue;
            }
            $excess = ((string) $g->role_code === 'ADMIN') ? 4 : 0;
            $this->db->table('menu_role_maps')->insert([
                'role_group_id' => $groupId,
                'menu_id'       => $menuId,
                'excess'        => $excess,
            ]);
        }
    }

    /** @return list<object> */
    public function listGroups(?int $status = null): array
    {
        $b = $this->db->table('menu_role_groups')->orderBy('id', 'asc');
        if ($status !== null && $this->db->fieldExists('is_active', 'menu_role_groups')) {
            $b->where('is_active', $status);
        }

        return $b->get()->getResult();
    }

    /** @return list<array<string,mixed>> */
    public function groupListForUi(): array
    {
        $out = [];
        foreach ($this->listGroups() as $g) {
            $count = (int) $this->db->table('menu_role_maps')
                ->where('role_group_id', (int) $g->id)
                ->where('excess >', 0)
                ->countAllResults();
            $out[] = [
                'id'         => (int) $g->id,
                'role_code'  => (string) $g->role_code,
                'name'       => (string) $g->name,
                'remark'     => (string) ($g->remark ?? ''),
                'is_active'  => (int) ($g->is_active ?? 1),
                'menu_count' => $count,
                'protected'  => (string) $g->role_code === 'ADMIN',
            ];
        }

        return $out;
    }

    /**
     * @return array{group:?object,maps:array<int,int>}
     */
    public function groupDetail(int $groupId): array
    {
        $group = $this->db->table('menu_role_groups')->where('id', $groupId)->get()->getRow();
        $maps  = [];
        if ($group !== null) {
            foreach ($this->db->table('menu_role_maps')->where('role_group_id', $groupId)->get()->getResult() as $r) {
                $maps[(int) $r->menu_id] = (int) $r->excess;
            }
        }

        return ['group' => $group, 'maps' => $maps];
    }

    /**
     * @param list<int|string> $menuIds
     * @param list<int|string> $accessLevels parallel to menuIds
     * @return array{ok:bool,message:string,id?:int}
     */
    public function saveGroup(int $groupId, string $name, string $remark, array $menuIds, array $accessLevels): array
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 100) {
            return ['ok' => false, 'message' => 'Group name is required (max 100 characters).'];
        }
        $remark = mb_substr(trim($remark), 0, 200);

        $paired = [];
        foreach ($menuIds as $i => $mid) {
            $menuId = (int) $mid;
            if ($menuId < 1) {
                continue;
            }
            $level = max(1, min(4, (int) ($accessLevels[$i] ?? 1)));
            $paired[$menuId] = $level;
        }

        $this->db->transStart();
        try {
            if ($groupId > 0) {
                $existing = $this->db->table('menu_role_groups')->where('id', $groupId)->get()->getRow();
                if ($existing === null) {
                    throw new \RuntimeException('Role group not found.');
                }
                $payload = ['name' => $name];
                if ($this->db->fieldExists('remark', 'menu_role_groups')) {
                    $payload['remark'] = $remark;
                }
                // ADMIN pack keeps role_code; name can update.
                $this->db->table('menu_role_groups')->where('id', $groupId)->update($payload);
            } else {
                $code = $this->uniquePackCode($name);
                $row  = ['role_code' => $code, 'name' => $name];
                if ($this->db->fieldExists('remark', 'menu_role_groups')) {
                    $row['remark'] = $remark;
                }
                if ($this->db->fieldExists('is_active', 'menu_role_groups')) {
                    $row['is_active'] = 1;
                }
                $this->db->table('menu_role_groups')->insert($row);
                $groupId = (int) $this->db->insertID();
            }

            $isAdmin = false;
            $gRow    = $this->db->table('menu_role_groups')->where('id', $groupId)->get()->getRow();
            if ($gRow && (string) $gRow->role_code === 'ADMIN') {
                $isAdmin = true;
            }

            $allMenus = $this->db->table('menu_main')->select('id')->get()->getResult();
            foreach ($allMenus as $m) {
                $menuId = (int) $m->id;
                $level  = $isAdmin ? 4 : ($paired[$menuId] ?? 0);
                $row    = $this->db->table('menu_role_maps')
                    ->where(['role_group_id' => $groupId, 'menu_id' => $menuId])
                    ->get()->getRow();
                if ($row) {
                    $this->db->table('menu_role_maps')->where('id', (int) $row->id)->update(['excess' => $level]);
                } else {
                    $this->db->table('menu_role_maps')->insert([
                        'role_group_id' => $groupId,
                        'menu_id'       => $menuId,
                        'excess'        => $level,
                    ]);
                }
            }
            $this->db->transComplete();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return ['ok' => false, 'message' => $e->getMessage()];
        }

        if ($this->db->transStatus() === false) {
            return ['ok' => false, 'message' => 'Could not save role group.'];
        }

        return ['ok' => true, 'message' => 'Role group saved.', 'id' => $groupId];
    }

    public function setGroupStatus(int $groupId, int $active): array
    {
        $group = $this->db->table('menu_role_groups')->where('id', $groupId)->get()->getRow();
        if ($group === null) {
            return ['ok' => false, 'message' => 'Role group not found.'];
        }
        if ((string) $group->role_code === 'ADMIN' && $active !== 1) {
            return ['ok' => false, 'message' => 'Administrator access pack cannot be disabled.'];
        }
        if (! $this->db->fieldExists('is_active', 'menu_role_groups')) {
            return ['ok' => false, 'message' => 'Status column missing — run Project Install.'];
        }
        $this->db->table('menu_role_groups')->where('id', $groupId)->update(['is_active' => $active === 1 ? 1 : 0]);

        return ['ok' => true, 'message' => 'Status updated.'];
    }

    private function uniquePackCode(string $name): string
    {
        $base = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '_', $name) ?? 'PACK');
        $base = trim($base, '_');
        if ($base === '') {
            $base = 'PACK';
        }
        $base = substr($base, 0, 28);
        $code = $base;
        $n    = 1;
        while ($this->db->table('menu_role_groups')->where('role_code', $code)->countAllResults() > 0) {
            $code = substr($base, 0, 24) . '_' . $n;
            $n++;
        }

        return $code;
    }

    /** @return list<array<string,mixed>> */
    public function userAccessBoard(): array
    {
        $groupsByUser = [];
        if ($this->db->tableExists('menu_user_group_maps')) {
            foreach ($this->db->table('menu_user_group_maps ug')
                ->select('ug.user_id, ug.role_group_id, g.name AS group_name')
                ->join('menu_role_groups g', 'g.id = ug.role_group_id', 'left')
                ->get()->getResult() as $r) {
                $groupsByUser[(int) $r->user_id][] = [
                    'id'   => (int) $r->role_group_id,
                    'name' => (string) ($r->group_name ?? ''),
                ];
            }
        }
        $out = [];
        foreach ($this->db->table('users')->select('id, name, email, role, is_active')->orderBy('name', 'asc')->get()->getResult() as $u) {
            $out[] = [
                'id'     => (int) $u->id,
                'name'   => (string) $u->name,
                'email'  => (string) $u->email,
                'role'   => (string) $u->role,
                'active' => (int) $u->is_active,
                'groups' => $groupsByUser[(int) $u->id] ?? [],
            ];
        }

        return $out;
    }

    /**
     * @param list<int|string> $groupIds
     */
    public function saveUserGroups(int $userId, array $groupIds): array
    {
        if ($userId < 1 || ! $this->db->tableExists('menu_user_group_maps')) {
            return ['ok' => false, 'message' => 'Invalid user or maps table missing.'];
        }
        $user = $this->db->table('users')->where('id', $userId)->get()->getRow();
        if ($user === null) {
            return ['ok' => false, 'message' => 'User not found.'];
        }
        $ids = [];
        foreach ($groupIds as $gid) {
            $gid = (int) $gid;
            if ($gid > 0) {
                $ids[$gid] = true;
            }
        }
        $ids = array_keys($ids);
        $this->db->table('menu_user_group_maps')->where('user_id', $userId)->delete();
        foreach ($ids as $gid) {
            if ($this->db->table('menu_role_groups')->where('id', $gid)->countAllResults() < 1) {
                continue;
            }
            $this->db->table('menu_user_group_maps')->insert([
                'user_id'       => $userId,
                'role_group_id' => $gid,
            ]);
        }

        return ['ok' => true, 'message' => 'User menu groups saved.'];
    }

    /**
     * Apply auto packs for a job role (replace-all when force, or only if user has none).
     */
    public function applyAutoMenuGroups(int $userId, string $roleCode, bool $force = false): void
    {
        if ($userId < 1 || ! $this->db->tableExists('menu_user_group_maps') || ! $this->db->tableExists('menu_auto_role_maps')) {
            return;
        }
        $roleCode = strtoupper(trim($roleCode));
        if (! $force && $this->db->table('menu_user_group_maps')->where('user_id', $userId)->countAllResults() > 0) {
            return;
        }
        $groupIds = [];
        foreach ($this->db->table('menu_auto_role_maps')->where('role_code', $roleCode)->get()->getResult() as $r) {
            $groupIds[] = (int) $r->role_group_id;
        }
        if ($groupIds === []) {
            $admin = $this->db->table('menu_role_groups')->where('role_code', 'ADMIN')->get()->getRow();
            if ($admin) {
                $groupIds[] = (int) $admin->id;
            }
        }
        $this->saveUserGroups($userId, $groupIds);
    }

    /** @return list<array<string,mixed>> */
    public function autoAllocBoard(): array
    {
        $byRole = [];
        if ($this->db->tableExists('menu_auto_role_maps')) {
            foreach ($this->db->table('menu_auto_role_maps a')
                ->select('a.role_code, a.role_group_id, g.name AS group_name')
                ->join('menu_role_groups g', 'g.id = a.role_group_id', 'left')
                ->get()->getResult() as $r) {
                $byRole[(string) $r->role_code][] = [
                    'id'   => (int) $r->role_group_id,
                    'name' => (string) ($r->group_name ?? ''),
                ];
            }
        }
        $out = [];
        foreach (RoleAclService::ROLES as $code => $name) {
            $out[] = [
                'role_code' => $code,
                'role_name' => $name,
                'groups'    => $byRole[$code] ?? [],
            ];
        }

        return $out;
    }

    /**
     * @param list<int|string> $groupIds
     */
    public function saveAutoAlloc(string $roleCode, array $groupIds): array
    {
        $roleCode = strtoupper(trim($roleCode));
        if (! isset(RoleAclService::ROLES[$roleCode])) {
            return ['ok' => false, 'message' => 'Unknown job role.'];
        }
        if (! $this->db->tableExists('menu_auto_role_maps')) {
            return ['ok' => false, 'message' => 'Auto map table missing — run Project Install.'];
        }
        $ids = [];
        foreach ($groupIds as $gid) {
            $gid = (int) $gid;
            if ($gid > 0) {
                $ids[$gid] = true;
            }
        }
        $this->db->table('menu_auto_role_maps')->where('role_code', $roleCode)->delete();
        foreach (array_keys($ids) as $gid) {
            $this->db->table('menu_auto_role_maps')->insert([
                'role_code'     => $roleCode,
                'role_group_id' => $gid,
            ]);
        }

        return ['ok' => true, 'message' => 'Auto allocation saved.'];
    }

    /** Active packs for checkbox lists. @return list<object> */
    public function activeGroupOptions(): array
    {
        $b = $this->db->table('menu_role_groups')->orderBy('name', 'asc');
        if ($this->db->fieldExists('is_active', 'menu_role_groups')) {
            $b->where('is_active', 1);
        }

        return $b->get()->getResult();
    }

    /**
     * Flat menu rows shaped for role-group tree UI.
     *
     * @return list<array<string,mixed>>
     */
    public function menuTreeForGrouping(): array
    {
        $place = new MenuPlacementService($this->db);
        $rows  = $place->orderedTreeRows();
        $out   = [];
        foreach ($rows as $r) {
            $out[] = [
                'menuId'         => (int) $r->id,
                'menuName'       => (string) $r->label,
                'menuMappedUnder'=> (int) ($r->parent_id ?? 0),
                'menuLevel'      => (int) ($r->_depth ?? 0),
                'menuIcon'       => (string) ($r->icon ?? 'bi-circle'),
                'menuController' => (string) ($r->controller ?? ''),
                'isGroup'        => ! empty($r->_isGroup),
                'module_name'    => (string) ($r->module_name ?? ''),
            ];
        }

        return $out;
    }
}
