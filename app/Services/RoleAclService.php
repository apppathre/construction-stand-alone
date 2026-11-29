<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

/**
 * Role groups and default menu ACL for non-admin roles.
 * excess: 0 none, 1 view, 2 create/edit/submit, 3 approve/delete, 4 full.
 */
class RoleAclService
{
    public const ROLES = [
        'ADMIN'         => 'Administrator',
        'STOREKEEPER'   => 'Storekeeper',
        'SITE_ENGINEER' => 'Site engineer',
        'ACCOUNTANT'    => 'Accountant',
        'APPROVER'      => 'Approver',
        'CONTRACTOR'    => 'Contractor',
    ];

    /** role => module code => excess (used when seeding pack maps for job-role packs). */
    public const DEFAULTS = [
        'STOREKEEPER'   => ['dashboard' => 1, 'masters' => 1, 'projects' => 1, 'sites' => 1, 'inventory' => 2, 'labor' => 1, 'settings' => 0],
        'SITE_ENGINEER' => ['dashboard' => 1, 'masters' => 1, 'projects' => 2, 'sites' => 2, 'inventory' => 2, 'labor' => 2, 'settings' => 0],
        'ACCOUNTANT'    => ['dashboard' => 1, 'masters' => 2, 'projects' => 2, 'sites' => 1, 'inventory' => 1, 'labor' => 3, 'settings' => 0],
        'APPROVER'      => ['dashboard' => 1, 'masters' => 1, 'projects' => 3, 'sites' => 2, 'inventory' => 3, 'labor' => 3, 'settings' => 0],
        'CONTRACTOR'    => ['dashboard' => 1, 'masters' => 0, 'projects' => 0, 'sites' => 0, 'inventory' => 0, 'labor' => 0, 'settings' => 0],
    ];

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /** Creates role groups (and default maps for new non-admin groups). */
    public function ensureDefaults(): void
    {
        $modules = [];
        foreach ($this->db->table('menu_modules')->get()->getResult() as $m) {
            $modules[(int) $m->id] = (string) $m->code;
        }
        $menus = $this->db->table('menu_main')->select('id, module_id, menu_key')->get()->getResult();

        foreach (self::ROLES as $code => $name) {
            $group = $this->db->table('menu_role_groups')->where('role_code', $code)->get()->getRow();
            if ($group === null) {
                $row = ['role_code' => $code, 'name' => $name];
                if ($this->db->fieldExists('is_active', 'menu_role_groups')) {
                    $row['is_active'] = 1;
                }
                $this->db->table('menu_role_groups')->insert($row);
                $groupId = (int) $this->db->insertID();
            } else {
                $groupId = (int) $group->id;
            }

            foreach ($menus as $menu) {
                $exists = $this->db->table('menu_role_maps')
                    ->where(['role_group_id' => $groupId, 'menu_id' => (int) $menu->id])
                    ->countAllResults();
                if ($exists > 0) {
                    continue;
                }
                $level = $code === 'ADMIN' ? 4 : (self::DEFAULTS[$code][$modules[(int) $menu->module_id] ?? ''] ?? 0);
                $key = (string) $menu->menu_key;
                if ($code === 'CONTRACTOR') {
                    $level = 0;
                    if (in_array($key, ['contractorPortal', 'profile', 'changePassword', 'grp_profile', 'grp_home', 'dashboard'], true)) {
                        $level = $key === 'contractorPortal' ? 2 : 1;
                    }
                } elseif (in_array($key, [
                    'profile', 'changePassword', 'grp_profile', 'grp_home', 'dashboard',
                    'grp_manage_item', 'grp_projects', 'grp_sites', 'grp_parties', 'stateMaster',
                    'reraProjectCheck', 'projectUnits', 'myDashboardLayout',
                ], true)) {
                    $level = max($level, 1);
                }
                // Staff labor approve surfaces
                if ($code !== 'CONTRACTOR' && in_array($key, ['laborKhata', 'labourMuster', 'temporaryLabourPay'], true) && in_array($code, ['APPROVER', 'ACCOUNTANT', 'SITE_ENGINEER'], true)) {
                    $want = $code === 'SITE_ENGINEER' ? 2 : 3;
                    $level = max($level, $want);
                }
                $this->db->table('menu_role_maps')->insert([
                    'role_group_id' => $groupId, 'menu_id' => (int) $menu->id, 'excess' => $level,
                ]);
            }
        }
    }

    /**
     * @return array{groups:array<string,object>,menus:list<object>,map:array<string,array<int,int>>}
     */
    public function matrix(): array
    {
        $this->ensureDefaults();
        $groups = [];
        foreach ($this->db->table('menu_role_groups')->get()->getResult() as $g) {
            $groups[(string) $g->role_code] = $g;
        }
        $menus = $this->db->table('menu_main m')
            ->select('m.*, mm.name AS module_name')
            ->join('menu_modules mm', 'mm.id = m.module_id', 'left')
            ->orderBy('COALESCE(m.parent_id, 0)', 'asc', false)
            ->orderBy('m.sort_order', 'asc')
            ->orderBy('m.id', 'asc')
            ->get()->getResult();

        $map = [];
        foreach ($this->db->table('menu_role_maps')->get()->getResult() as $r) {
            foreach ($groups as $code => $g) {
                if ((int) $g->id === (int) $r->role_group_id) {
                    $map[$code][(int) $r->menu_id] = (int) $r->excess;
                }
            }
        }

        return ['groups' => $groups, 'menus' => $menus, 'map' => $map];
    }

    /**
     * @param array<int|string,int|string> $levels menu_id => excess
     */
    public function saveRole(string $roleCode, array $levels): void
    {
        $this->ensureDefaults();
        $group = $this->db->table('menu_role_groups')->where('role_code', $roleCode)->get()->getRow();
        if ($group === null) {
            throw new \RuntimeException('Unknown role.');
        }
        $menus = $this->db->table('menu_main')->select('id, menu_key')->get()->getResult();
        foreach ($menus as $menu) {
            $level = isset($levels[$menu->id]) ? max(0, min(4, (int) $levels[$menu->id])) : null;
            if ($roleCode === 'ADMIN') {
                $level = 4; // admin can never lock themselves out
            }
            if ($level === null) {
                continue;
            }
            $row = $this->db->table('menu_role_maps')->where(['role_group_id' => $group->id, 'menu_id' => $menu->id])->get()->getRow();
            if ($row) {
                $this->db->table('menu_role_maps')->where('id', $row->id)->update(['excess' => $level]);
            } else {
                $this->db->table('menu_role_maps')->insert(['role_group_id' => $group->id, 'menu_id' => $menu->id, 'excess' => $level]);
            }
        }
    }
}
