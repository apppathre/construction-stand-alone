<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\DashWidgets;

/**
 * Catalog → job-role assign → user layout → dashboard (ERP desk pattern).
 * dash_widget_role.role_code matches users.role ENUM.
 */
class DashWidgetService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    public function ensureTables(): void
    {
        if (! $this->db->tableExists('dash_widget')) {
            $this->db->query("
                CREATE TABLE `dash_widget` (
                  `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                  `code` VARCHAR(60) NOT NULL,
                  `title` VARCHAR(120) NOT NULL,
                  `description` VARCHAR(255) DEFAULT NULL,
                  `category` VARCHAR(40) NOT NULL DEFAULT 'kpi',
                  `view` VARCHAR(160) NOT NULL,
                  `icon` VARCHAR(60) NOT NULL DEFAULT 'bi-bar-chart',
                  `data_endpoint` VARCHAR(120) DEFAULT NULL,
                  `default_width` TINYINT(3) UNSIGNED NOT NULL DEFAULT 4,
                  `default_height` TINYINT(3) UNSIGNED NOT NULL DEFAULT 1,
                  `min_width` TINYINT(3) UNSIGNED NOT NULL DEFAULT 3,
                  `sort` INT(11) NOT NULL DEFAULT 0,
                  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                  `updated_at` DATETIME DEFAULT NULL,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uq_dash_widget_code` (`code`),
                  KEY `idx_dash_widget_status` (`is_active`, `sort`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        }
        if (! $this->db->tableExists('dash_widget_role')) {
            $this->db->query("
                CREATE TABLE `dash_widget_role` (
                  `role_code` VARCHAR(40) NOT NULL,
                  `widget_id` INT(10) UNSIGNED NOT NULL,
                  `is_enabled` TINYINT(1) NOT NULL DEFAULT 1,
                  `default_order` INT(11) NOT NULL DEFAULT 0,
                  `default_width` TINYINT(3) UNSIGNED NOT NULL DEFAULT 4,
                  `updated_at` DATETIME DEFAULT NULL,
                  PRIMARY KEY (`role_code`, `widget_id`),
                  KEY `idx_dwr_widget` (`widget_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        }
        if (! $this->db->tableExists('dash_user_layout')) {
            $this->db->query("
                CREATE TABLE `dash_user_layout` (
                  `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                  `user_id` INT(10) UNSIGNED NOT NULL,
                  `widget_id` INT(10) UNSIGNED NOT NULL,
                  `visible` TINYINT(1) NOT NULL DEFAULT 1,
                  `sort_order` INT(11) NOT NULL DEFAULT 0,
                  `width` TINYINT(3) UNSIGNED NOT NULL DEFAULT 4,
                  `updated_at` DATETIME DEFAULT NULL,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uq_dul_user_widget` (`user_id`, `widget_id`),
                  KEY `idx_dul_user_order` (`user_id`, `visible`, `sort_order`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        }
    }

    public function seedCatalog(): int
    {
        $this->ensureTables();
        if (! $this->db->tableExists('dash_widget')) {
            return 0;
        }
        $changed = 0;
        $now     = date('Y-m-d H:i:s');
        foreach (DashWidgets::catalog() as $row) {
            $existing = $this->db->table('dash_widget')->where('code', $row['code'])->get()->getRowArray();
            $endpoint = $row['data_endpoint'] !== '' ? $row['data_endpoint'] : null;
            $minWidth = $this->width($row['min_width']);
            if ($existing) {
                $payload = [
                    'view'          => $row['view'],
                    'data_endpoint' => $endpoint,
                    'category'      => $row['category'],
                    'min_width'     => $minWidth,
                ];
                $needs = false;
                foreach ($payload as $col => $val) {
                    if ((string) ($existing[$col] ?? '') !== (string) ($val ?? '')) {
                        $needs = true;
                        break;
                    }
                }
                if ($needs) {
                    $payload['updated_at'] = $now;
                    $this->db->table('dash_widget')->where('id', (int) $existing['id'])->update($payload);
                    $changed++;
                }
                continue;
            }
            $this->db->table('dash_widget')->insert([
                'code'           => $row['code'],
                'title'          => $row['title'],
                'description'    => $row['description'],
                'category'       => $row['category'],
                'view'           => $row['view'],
                'icon'           => $row['icon'],
                'data_endpoint'  => $endpoint,
                'default_width'  => $this->width($row['default_width']),
                'default_height' => max(1, (int) $row['default_height']),
                'min_width'      => $minWidth,
                'sort'           => (int) $row['sort'],
                'is_active'      => 1,
                'updated_at'     => $now,
            ]);
            $changed++;
        }
        $this->ensureDefaultRoleAssignments();
        $this->ensureMissingRoleWidgets();

        return $changed;
    }

    private function ensureDefaultRoleAssignments(): void
    {
        if (! $this->db->tableExists('dash_widget_role')) {
            return;
        }
        $widgets = $this->db->table('dash_widget')->where('is_active', 1)->orderBy('sort', 'ASC')->get()->getResultArray();
        $now     = date('Y-m-d H:i:s');
        foreach (['ADMIN', 'APPROVER'] as $roleCode) {
            $count = (int) $this->db->table('dash_widget_role')->where('role_code', $roleCode)->countAllResults();
            if ($count > 0) {
                continue;
            }
            foreach ($widgets as $i => $w) {
                $this->db->table('dash_widget_role')->insert([
                    'role_code'     => $roleCode,
                    'widget_id'     => (int) $w['id'],
                    'is_enabled'    => 1,
                    'default_order' => (int) ($w['sort'] ?? (($i + 1) * 10)),
                    'default_width' => $this->width($w['default_width'] ?? 4),
                    'updated_at'    => $now,
                ]);
            }
        }
        // Other job roles: KPI widgets only.
        $kpiCodes = ['kpi_pending_pos', 'kpi_in_transit', 'kpi_stock_movements', 'kpi_open_wos', 'kpi_labor_due'];
        foreach (array_keys(RoleAclService::ROLES) as $roleCode) {
            if (in_array($roleCode, ['ADMIN', 'APPROVER'], true)) {
                continue;
            }
            $count = (int) $this->db->table('dash_widget_role')->where('role_code', $roleCode)->countAllResults();
            if ($count > 0) {
                continue;
            }
            foreach ($widgets as $i => $w) {
                $enabled = in_array((string) $w['code'], $kpiCodes, true) ? 1 : 0;
                $this->db->table('dash_widget_role')->insert([
                    'role_code'     => $roleCode,
                    'widget_id'     => (int) $w['id'],
                    'is_enabled'    => $enabled,
                    'default_order' => (int) ($w['sort'] ?? (($i + 1) * 10)),
                    'default_width' => $this->width($w['default_width'] ?? 4),
                    'updated_at'    => $now,
                ]);
            }
        }
    }

    private function ensureMissingRoleWidgets(): void
    {
        if (! $this->db->tableExists('dash_widget') || ! $this->db->tableExists('dash_widget_role')) {
            return;
        }
        $widgets = $this->db->table('dash_widget')->where('is_active', 1)->orderBy('sort', 'ASC')->get()->getResultArray();
        if ($widgets === []) {
            return;
        }
        $roleCodes = [];
        foreach ($this->db->table('dash_widget_role')->select('role_code')->distinct()->get()->getResultArray() as $r) {
            $roleCodes[] = (string) $r['role_code'];
        }
        foreach (['ADMIN', 'APPROVER'] as $adminRole) {
            if (! in_array($adminRole, $roleCodes, true)) {
                $roleCodes[] = $adminRole;
            }
        }
        $now = date('Y-m-d H:i:s');
        foreach (array_unique($roleCodes) as $roleCode) {
            if ($roleCode === '') {
                continue;
            }
            $have = [];
            foreach ($this->db->table('dash_widget_role')->where('role_code', $roleCode)->get()->getResultArray() as $row) {
                $have[(int) $row['widget_id']] = true;
            }
            $isAdmin = in_array($roleCode, ['ADMIN', 'APPROVER'], true);
            foreach ($widgets as $w) {
                $wid = (int) $w['id'];
                if (isset($have[$wid])) {
                    continue;
                }
                $this->db->table('dash_widget_role')->ignore(true)->insert([
                    'role_code'     => $roleCode,
                    'widget_id'     => $wid,
                    'is_enabled'    => $isAdmin ? 1 : 0,
                    'default_order' => (int) ($w['sort'] ?? 100),
                    'default_width' => $this->width($w['default_width'] ?? 12),
                    'updated_at'    => $now,
                ]);
            }
        }
    }

    /** @return list<array{id:string,name:string}> */
    public function listRoles(): array
    {
        $out = [];
        foreach (RoleAclService::ROLES as $code => $name) {
            $out[] = ['id' => $code, 'name' => $name];
        }

        return $out;
    }

    /** @return list<array<string,mixed>> */
    public function boardForRole(string $roleCode): array
    {
        $this->seedCatalog();
        $roleCode = strtoupper(trim($roleCode));
        $widgets  = $this->db->table('dash_widget')->where('is_active', 1)->orderBy('sort', 'ASC')->get()->getResultArray();
        $map      = [];
        if ($roleCode !== '') {
            foreach ($this->db->table('dash_widget_role')->where('role_code', $roleCode)->get()->getResultArray() as $r) {
                $map[(int) $r['widget_id']] = $r;
            }
        }
        $out = [];
        foreach ($widgets as $w) {
            $id    = (int) $w['id'];
            $saved = $map[$id] ?? null;
            $out[] = [
                'id'         => $id,
                'code'       => (string) $w['code'],
                'label'      => (string) $w['title'],
                'remark'     => (string) ($w['description'] ?? ''),
                'icon'       => (string) ($w['icon'] ?: 'bi-bar-chart'),
                'category'   => (string) $w['category'],
                'view'       => (string) $w['view'],
                'dash_width' => $this->width($saved['default_width'] ?? $w['default_width']),
                'dash_order' => (int) ($saved['default_order'] ?? $w['sort']),
                'is_visible' => $saved === null ? false : ((int) ($saved['is_enabled'] ?? 0) === 1),
                'min_width'  => $this->width($w['min_width'] ?? 3),
            ];
        }
        usort($out, static fn ($a, $b) => $a['dash_order'] <=> $b['dash_order']);

        return $out;
    }

    /**
     * @param list<array<string,mixed>> $items
     * @return array{ok:bool,message:string}
     */
    public function saveRoleBoard(string $roleCode, array $items): array
    {
        $this->ensureTables();
        $roleCode = strtoupper(trim($roleCode));
        if ($roleCode === '' || ! isset(RoleAclService::ROLES[$roleCode])) {
            return ['ok' => false, 'message' => 'Pick a role.'];
        }
        $widgets = $this->db->table('dash_widget')->where('is_active', 1)->get()->getResultArray();
        $byCode  = [];
        foreach ($widgets as $w) {
            $byCode[(string) $w['code']] = (int) $w['id'];
        }
        $this->db->table('dash_widget_role')->where('role_code', $roleCode)->delete();
        $now = date('Y-m-d H:i:s');
        foreach ($items as $i => $item) {
            $code = (string) ($item['code'] ?? '');
            $wid  = $byCode[$code] ?? (int) ($item['id'] ?? 0);
            if ($wid < 1) {
                continue;
            }
            $this->db->table('dash_widget_role')->insert([
                'role_code'     => $roleCode,
                'widget_id'     => $wid,
                'is_enabled'    => (int) ($item['is_visible'] ?? $item['is_enabled'] ?? 0) === 1 ? 1 : 0,
                'default_order' => (int) ($item['dash_order'] ?? ($i + 1) * 10),
                'default_width' => $this->width($item['dash_width'] ?? 4),
                'updated_at'    => $now,
            ]);
        }

        return ['ok' => true, 'message' => 'Role widget board saved.'];
    }

    /** @return list<array<string,mixed>> */
    public function editableLayoutForUser(int $userId, string $roleCode): array
    {
        $this->seedCatalog();
        $allowed = $this->roleEnabledWidgets($roleCode);
        $layouts = $this->userLayoutMap($userId);
        $out     = [];
        foreach ($allowed as $w) {
            $id     = (int) $w['id'];
            $layout = $layouts[$id] ?? null;
            $out[]  = [
                'id'            => $id,
                'code'          => (string) $w['code'],
                'label'         => (string) $w['title'],
                'remark'        => (string) ($w['description'] ?? ''),
                'icon'          => (string) ($w['icon'] ?: 'bi-bar-chart'),
                'category'      => (string) $w['category'],
                'view'          => (string) $w['view'],
                'data_endpoint' => (string) ($w['data_endpoint'] ?? ''),
                'dash_width'    => $this->width($layout['width'] ?? $w['default_width']),
                'dash_order'    => (int) ($layout['sort_order'] ?? $w['default_order']),
                'is_visible'    => $layout === null ? true : ((int) ($layout['visible'] ?? 1) === 1),
                'min_width'     => $this->width($w['min_width'] ?? 3),
            ];
        }
        usort($out, static fn ($a, $b) => $a['dash_order'] <=> $b['dash_order']);

        return $out;
    }

    /** @return list<array<string,mixed>> */
    public function widgetsForDashboard(int $userId, string $roleCode): array
    {
        $board = $this->editableLayoutForUser($userId, $roleCode);
        $out   = [];
        foreach ($board as $row) {
            if (! $row['is_visible']) {
                continue;
            }
            $endpoint             = $this->widgetEndpoint((string) $row['code']);
            $row['data_endpoint'] = $endpoint;
            $row['lazy']          = $endpoint !== '';
            $row['value']         = '';
            $out[]                = $row;
        }

        return $out;
    }

    public function widgetEndpoint(string $code): string
    {
        $meta = DashWidgets::byCode()[$code] ?? null;
        if ($meta === null) {
            return '';
        }

        return trim((string) ($meta['data_endpoint'] ?? ''));
    }

    /**
     * @param list<array<string,mixed>> $items
     * @return array{ok:bool,message:string}
     */
    public function saveUserLayout(int $userId, array $items): array
    {
        $this->ensureTables();
        if ($userId <= 0) {
            return ['ok' => false, 'message' => 'Not signed in.'];
        }
        $now = date('Y-m-d H:i:s');
        foreach ($items as $i => $item) {
            $wid = (int) ($item['id'] ?? 0);
            if ($wid < 1) {
                continue;
            }
            $payload = [
                'user_id'    => $userId,
                'widget_id'  => $wid,
                'visible'    => (int) ($item['is_visible'] ?? 1) === 1 ? 1 : 0,
                'sort_order' => (int) ($item['dash_order'] ?? ($i + 1) * 10),
                'width'      => $this->width($item['dash_width'] ?? 4),
                'updated_at' => $now,
            ];
            $existing = $this->db->table('dash_user_layout')
                ->where('user_id', $userId)
                ->where('widget_id', $wid)
                ->get()
                ->getRowArray();
            if ($existing) {
                $this->db->table('dash_user_layout')->where('id', (int) $existing['id'])->update($payload);
            } else {
                $this->db->table('dash_user_layout')->insert($payload);
            }
        }

        return ['ok' => true, 'message' => 'Your dashboard layout saved.'];
    }

    /** @return list<array<string,mixed>> */
    private function roleEnabledWidgets(string $roleCode): array
    {
        $roleCode = strtoupper(trim($roleCode));
        if ($roleCode === '' || ! $this->db->tableExists('dash_widget_role')) {
            return [];
        }
        $rows = $this->db->table('dash_widget_role r')
            ->select('w.*, r.is_enabled AS role_enabled, r.default_order AS role_order, r.default_width AS role_width')
            ->join('dash_widget w', 'w.id = r.widget_id', 'inner')
            ->where('r.role_code', $roleCode)
            ->where('r.is_enabled', 1)
            ->where('w.is_active', 1)
            ->orderBy('r.default_order', 'ASC')
            ->get()
            ->getResultArray();
        foreach ($rows as &$r) {
            $r['default_order'] = (int) ($r['role_order'] ?? $r['sort']);
            $r['default_width'] = $this->width($r['role_width'] ?? $r['default_width']);
        }
        unset($r);

        return $rows;
    }

    /** @return array<int, array<string,mixed>> */
    private function userLayoutMap(int $userId): array
    {
        if ($userId <= 0 || ! $this->db->tableExists('dash_user_layout')) {
            return [];
        }
        $map = [];
        foreach ($this->db->table('dash_user_layout')->where('user_id', $userId)->get()->getResultArray() as $r) {
            $map[(int) $r['widget_id']] = $r;
        }

        return $map;
    }

    public function kpiValue(string $code): array
    {
        $db = $this->db;

        return match ($code) {
            'kpi_pending_pos' => [
                'value' => (string) (int) $db->table('purchase_orders')->whereIn('status', ['DRAFT', 'SUBMITTED', 'APPROVED', 'PARTIAL'])->countAllResults(),
                'hint'  => ((int) $db->table('purchase_orders')->where('status', 'SUBMITTED')->countAllResults()) . ' awaiting approval',
                'url'   => site_url('purchaseOrder'),
            ],
            'kpi_in_transit' => [
                'value' => (string) (int) $db->table('stock_transfers')->where('status', 'IN_TRANSIT')->countAllResults(),
                'hint'  => 'dispatched, not received',
                'url'   => site_url('stockTransfer?status=IN_TRANSIT'),
            ],
            'kpi_stock_movements' => [
                'value' => (string) (int) $db->table('stock_movements')->countAllResults(),
                'hint'  => ((int) $db->table('stock_movements')->where('created_at >=', date('Y-m-d H:i:s', strtotime('-7 days')))->countAllResults()) . ' in the last 7 days',
                'url'   => site_url('stockLedger?tab=history'),
            ],
            'kpi_open_wos' => [
                'value' => (string) (int) $db->table('contractor_work_orders')->whereIn('status', ['OPEN', 'IN_PROGRESS'])->countAllResults(),
                'hint'  => ((int) $db->table('projects')->where('status', 'ACTIVE')->countAllResults()) . ' active project(s)',
                'url'   => site_url('workOrders'),
            ],
            'kpi_labor_due' => (static function () use ($db) {
                $due = $db->table('contractor_payments')->select('COALESCE(SUM(net_payable - paid_amount), 0) AS due', false)->where('status !=', 'PAID')->get()->getRow();

                return [
                    'value' => '₹ ' . number_format((float) ($due->due ?? 0), 2),
                    'hint'  => 'unpaid contractor bills',
                    'url'   => site_url('contractorPayments'),
                ];
            })(),
            'kpi_active_projects' => [
                'value' => (string) (int) $db->table('projects')->where('status', 'ACTIVE')->countAllResults(),
                'hint'  => 'ACTIVE status',
                'url'   => site_url('projects'),
            ],
            default => ['value' => '', 'hint' => '', 'url' => ''],
        };
    }

    /** Dashboard list payloads for non-lazy list widgets. */
    public function listPayload(string $code): array
    {
        if ($code === 'list_recent_pos') {
            return $this->db->table('purchase_orders po')
                ->select('po.id, po.po_number, po.po_date, po.status, po.total_amount, v.name AS vendor_name')
                ->join('vendors v', 'v.id = po.vendor_id', 'left')
                ->whereIn('po.status', ['DRAFT', 'SUBMITTED', 'APPROVED', 'PARTIAL'])
                ->orderBy('po.id', 'desc')->limit(6)->get()->getResultArray();
        }
        if ($code === 'list_recent_moves') {
            return $this->db->table('stock_movements sm')
                ->select('sm.created_at, sm.movement_type, sm.qty_change, sm.unit_code, i.name AS item_name, l.name AS location_name')
                ->join('items i', 'i.id = sm.item_id', 'left')
                ->join('locations l', 'l.id = sm.location_id', 'left')
                ->orderBy('sm.id', 'desc')->limit(8)->get()->getResultArray();
        }
        if ($code === 'list_wo_progress') {
            $wos = $this->db->table('contractor_work_orders w')
                ->select('w.id, w.wo_number, c.name AS contractor_name, p.name AS project_name')
                ->join('contractors c', 'c.id = w.contractor_id', 'left')
                ->join('projects p', 'p.id = w.project_id', 'left')
                ->whereIn('w.status', ['OPEN', 'IN_PROGRESS'])
                ->orderBy('w.id', 'desc')->limit(6)->get()->getResultArray();
            $progress = (new WorkProgressService($this->db))->progressMap(array_map(static fn ($w) => (int) $w['id'], $wos));
            foreach ($wos as &$w) {
                $w['progress'] = $progress[(int) $w['id']] ?? 0;
            }
            unset($w);

            return $wos;
        }

        return [];
    }

    private function width(mixed $v): int
    {
        $n = (int) $v;
        if ($n < 3) {
            return 3;
        }
        if ($n > 12) {
            return 12;
        }

        return $n;
    }
}
