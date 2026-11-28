<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

/**
 * Working site (stock store) context + per-user site access.
 * ADMIN may use every site; other roles only allocated sites.
 */
class SiteContextService
{
    public const SESSION_KEY = 'working_site_id';

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    public function isAdmin(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        $row = $this->db->table('users')->select('role')->where('id', $userId)->get()->getRow();

        return $row !== null && strtoupper((string) $row->role) === 'ADMIN';
    }

    /**
     * Sites the user may work on (id => label).
     *
     * @return array<int,string>
     */
    public function allowedSites(int $userId): array
    {
        if ($userId <= 0 || ! $this->db->tableExists('locations')) {
            return [];
        }
        // Non-admin: first allocated site first (registration / access order).
        // Admin: central hub first, then name.
        if (! $this->isAdmin($userId)) {
            if (! $this->db->tableExists('user_site_access')) {
                return [];
            }
            $b = $this->db->table('user_site_access a')
                ->select("l.id, CONCAT(l.name, IF(l.is_central = 1, ' (central)', '')) AS label", false)
                ->join('locations l', 'l.id = a.location_id')
                ->where('a.user_id', $userId)
                ->orderBy('a.id', 'asc');
        } else {
            $b = $this->db->table('locations l')
                ->select("l.id, CONCAT(l.name, IF(l.is_central = 1, ' (central)', '')) AS label", false)
                ->orderBy('l.is_central', 'desc')
                ->orderBy('l.name', 'asc');
        }

        $out = [];
        foreach ($b->get()->getResult() as $r) {
            $out[(int) $r->id] = (string) $r->label;
        }

        return $out;
    }

    /** @return list<int> */
    public function allowedSiteIds(int $userId): array
    {
        return array_map('intval', array_keys($this->allowedSites($userId)));
    }

    public function userCanAccessSite(int $userId, int $siteId): bool
    {
        if ($siteId <= 0 || $userId <= 0) {
            return false;
        }
        if ($this->isAdmin($userId)) {
            return $this->db->table('locations')->where('id', $siteId)->countAllResults() > 0;
        }

        return $this->db->tableExists('user_site_access')
            && $this->db->table('user_site_access')
                ->where(['user_id' => $userId, 'location_id' => $siteId])
                ->countAllResults() > 0;
    }

    public function workingSiteId(int $userId): ?int
    {
        $allowed = $this->allowedSiteIds($userId);
        if ($allowed === []) {
            session()->remove(self::SESSION_KEY);

            return null;
        }

        $current = (int) (session(self::SESSION_KEY) ?: 0);
        if ($current > 0 && in_array($current, $allowed, true)) {
            return $current;
        }

        $first = $allowed[0];
        session()->set(self::SESSION_KEY, $first);

        return $first;
    }

    /** @return array{id:int,name:string,is_central:bool,project_id:?int}|null */
    public function workingSite(int $userId): ?array
    {
        $id = $this->workingSiteId($userId);
        if ($id === null) {
            return null;
        }
        $row = $this->db->table('locations')->where('id', $id)->get()->getRowArray();
        if ($row === null) {
            return null;
        }

        return [
            'id'         => (int) $row['id'],
            'name'       => (string) $row['name'],
            'is_central' => (int) ($row['is_central'] ?? 0) === 1,
            'project_id' => isset($row['project_id']) && $row['project_id'] !== null ? (int) $row['project_id'] : null,
        ];
    }

    /**
     * @return array{ok:bool,message:string,site_id?:int}
     */
    public function switchSite(int $userId, int $siteId): array
    {
        if (! $this->userCanAccessSite($userId, $siteId)) {
            return ['ok' => false, 'message' => 'You are not allowed to work on that site.'];
        }
        session()->set(self::SESSION_KEY, $siteId);

        return ['ok' => true, 'message' => 'Working site updated.', 'site_id' => $siteId];
    }

    /** @return list<int> */
    public function siteIdsForUser(int $userId): array
    {
        if (! $this->db->tableExists('user_site_access') || $userId <= 0) {
            return [];
        }
        $ids = [];
        foreach ($this->db->table('user_site_access')->select('location_id')->where('user_id', $userId)->get()->getResult() as $r) {
            $ids[] = (int) $r->location_id;
        }

        return $ids;
    }

    /**
     * Replace allocated sites for a user (non-admin roles).
     *
     * @param list<int|string> $siteIds
     */
    public function syncUserSites(int $userId, array $siteIds): void
    {
        if (! $this->db->tableExists('user_site_access') || $userId <= 0) {
            return;
        }
        $this->db->table('user_site_access')->where('user_id', $userId)->delete();
        $now  = date('Y-m-d H:i:s');
        $seen = [];
        foreach ($siteIds as $raw) {
            $id = (int) $raw;
            if ($id <= 0 || isset($seen[$id])) {
                continue;
            }
            if ($this->db->table('locations')->where('id', $id)->countAllResults() === 0) {
                continue;
            }
            $seen[$id] = true;
            $this->db->table('user_site_access')->insert([
                'user_id'     => $userId,
                'location_id' => $id,
                'created_at'  => $now,
            ]);
        }
    }

    /**
     * Portal payload for shell (sidebar + footer).
     *
     * @return array{workingSite:?array,allowedSites:array<int,string>,canSwitchSite:bool}
     */
    public function portalContext(int $userId): array
    {
        $allowed = $this->allowedSites($userId);
        $working = $this->workingSite($userId);

        return [
            'workingSite'   => $working,
            'allowedSites'  => $allowed,
            'canSwitchSite' => count($allowed) > 0,
        ];
    }
}
