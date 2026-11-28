<?php

namespace App\Models;

use CodeIgniter\Database\BaseConnection;

class MenuModel
{
    protected BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * Flat menu rows for the signed-in user (user → packs → maps).
     *
     * @return list<object>
     */
    public function getUserMenuDetailData(): array
    {
        if (
            empty($_COOKIE['_HEID'])
            || empty($_COOKIE['hashTag'])
            || empty($_COOKIE['secCheck'])
            || empty($_COOKIE['sessionId'])
        ) {
            return [];
        }

        $userId = convert_uudecode((string) $_COOKIE['_HEID']);
        if ($userId === false || $userId === '' || ! ctype_digit((string) $userId)) {
            return [];
        }

        $user = $this->db->table('users')->where('id', (int) $userId)->where('is_active', 1)->get()->getRow();
        if ($user === null) {
            return [];
        }

        // Prefer ERP-style user→pack maps when the table exists and has rows for this user.
        if ($this->db->tableExists('menu_user_group_maps')) {
            $hasMaps = $this->db->table('menu_user_group_maps')->where('user_id', (int) $userId)->countAllResults() > 0;
            if ($hasMaps) {
                return $this->fromUserPackMaps((int) $userId, $user);
            }
        }

        // Fallback for installs not yet migrated: job role → role_code pack.
        return $this->fromJobRolePack((int) $userId, $user);
    }

    /**
     * @return list<object>
     */
    private function fromUserPackMaps(int $userId, object $user): array
    {
        $builder = $this->db->table('menu_main as m');
        $builder->select(
            'm.id, m.module_id, m.menu_key, m.label, m.controller, m.icon, m.sort_order, m.parent_id,'
            . ' MAX(rm.excess) AS mapped_excess,'
            . ' u.id AS user_id, u.name AS user_name, u.email AS user_email, u.role AS user_role'
        );
        $builder->join('menu_role_maps as rm', 'rm.menu_id = m.id', 'inner');
        $builder->join('menu_role_groups as rg', 'rg.id = rm.role_group_id', 'inner');
        $builder->join('menu_user_group_maps as ug', 'ug.role_group_id = rg.id', 'inner');
        $builder->join('users as u', 'u.id = ug.user_id', 'inner');
        $builder->where('u.id', $userId);
        $builder->where('m.is_active', 1);
        $builder->where('rm.excess >', 0);
        if ($this->db->fieldExists('is_active', 'menu_role_groups')) {
            $builder->where('rg.is_active', 1);
        }
        $builder->groupBy(
            'm.id, m.module_id, m.menu_key, m.label, m.controller, m.icon, m.sort_order, m.parent_id,'
            . ' u.id, u.name, u.email, u.role'
        );
        $builder->orderBy('m.sort_order', 'asc');
        $builder->orderBy('m.id', 'asc');

        return $builder->get()->getResult();
    }

    /**
     * @return list<object>
     */
    private function fromJobRolePack(int $userId, object $user): array
    {
        $builder = $this->db->table('menu_main as m');
        $builder->select(
            'm.id, m.module_id, m.menu_key, m.label, m.controller, m.icon, m.sort_order, m.parent_id,'
            . ' MAX(rm.excess) AS mapped_excess,'
            . ' u.id AS user_id, u.name AS user_name, u.email AS user_email, u.role AS user_role'
        );
        $builder->join('menu_role_maps as rm', 'rm.menu_id = m.id', 'inner');
        $builder->join('menu_role_groups as rg', 'rg.id = rm.role_group_id', 'inner');
        $builder->join('users as u', 'u.role = rg.role_code', 'inner');
        $builder->where('u.id', $userId);
        $builder->where('m.is_active', 1);
        $builder->where('rm.excess >', 0);
        $builder->groupBy(
            'm.id, m.module_id, m.menu_key, m.label, m.controller, m.icon, m.sort_order, m.parent_id,'
            . ' u.id, u.name, u.email, u.role'
        );
        $builder->orderBy('m.sort_order', 'asc');
        $builder->orderBy('m.id', 'asc');

        return $builder->get()->getResult();
    }
}
