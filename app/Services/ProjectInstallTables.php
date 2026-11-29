<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Forge;

/**
 * Idempotent schema + seed for Construction ERP.
 */
class ProjectInstallTables
{
    private BaseConnection $db;

    private Forge $forge;

    /** @var list<string> */
    private array $changes = [];

    public function __construct(?BaseConnection $db = null)
    {
        $this->db    = $db ?? db_connect();
        $this->forge = \Config\Database::forge($this->db);
    }

    /**
     * @return array{changes:list<string>,status:array<string,bool>}
     */
    public function installAll(): array
    {
        $this->changes = [];

        $this->ensureUsersTable();
        $this->ensureUserLoggedSessionsTable();
        $this->ensureMenuModulesTable();
        $this->ensureMenuMainTable();
        $this->ensureMenuRoleGroupsTable();
        $this->ensureMenuRoleMapsTable();
        $this->ensureMenuAclPackTables();
        $this->ensureAppSettingsTable();
        $this->ensureForgotPassTokenTable();
        $this->ensureProjectsTable();
        $this->ensureProjectUnitTypesTable();
        $this->ensureReraDocTypesTable();
        $this->ensureProjectReraDocsTable();
        $this->ensureProjectUnitsTable();
        $this->ensureProjectUnitAllotmentsTable();
        $this->seedReraDocTypes();
        $this->ensureLocationsTable();
        $this->ensureSiteLocationsTable();
        $this->ensureUserSiteAccessTable();
        $this->seedUserSiteAccessDefaults();
        $this->ensureItemsTable();
        $this->ensureItemUnitsTable();
        $this->ensureVendorsTable();
        $this->ensureCustomersTable();
        $this->ensureContractorsTable();
        $this->ensureProjectEstimatesTable();
        $this->ensurePurchaseOrdersTable();
        $this->ensurePoItemsTable();
        $this->ensureGrnsTable();
        $this->ensureGrnItemsTable();
        $this->ensurePurchaseReturnsTable();
        $this->ensurePurchaseReturnItemsTable();
        $this->ensurePurchaseReturnAccountColumns();
        $this->ensureStockTransfersTable();
        $this->ensureStockTransferItemsTable();
        $this->ensureMaterialIssuesTable();
        $this->ensureMaterialIssueItemsTable();
        $this->ensureMaterialReturnsTable();
        $this->ensureMaterialReturnItemsTable();
        $this->ensureMaterialSalesTable();
        $this->ensureMaterialSaleItemsTable();
        $this->ensureStockMovementsTable();
        $this->ensureDocumentAttachmentsTable();
        $this->ensureTransactionFormatsTable();
        $fyBooks = new FinancialYearSchemaService($this->db);
        $fyBooks->install();
        foreach ($fyBooks->notes() as $msg) {
            $this->note($msg);
        }
        $this->ensureContractorWorkOrdersTable();
        $this->ensureWorkProgressLogsTable();
        $this->ensureContractorPaymentsTable();
        $this->ensureExtraColumns();

        $books = new BooksSchemaService($this->db);
        $books->install();
        foreach ($books->notes() as $msg) {
            $this->note($msg);
        }

        $labor = new LaborSchemaService($this->db);
        $labor->install();
        foreach ($labor->notes() as $msg) {
            $this->note($msg);
        }

        // After labor columns exist (work_progress_logs.project_id, TL/LW, …).
        $this->ensureProjectSpeedIndexes();

        $masters = new ConstructionMastersInstall($this->db);
        $masters->installAll();
        foreach ($masters->notes() as $msg) {
            $this->note($msg);
        }

        $this->seedMenuModules();
        $this->seedMenus();
        $this->ensureExtraMasterMenus();
        $this->ensureSettingsFyMenus();
        $this->ensureLaborMenus();
        $this->ensureMenuGroups();
        $this->ensureInventoryReportMenus();
        $this->seedMenuRoleMaps();
        $this->migrateMenuAclPacks();
        $this->seedAclMenus();
        $this->seedDashWidgets();
        $this->seedTransactionFormats();
        $this->seedAdminUser();
        $this->seedCentralHubLocation();

        return [
            'changes' => $this->changes,
            'status'  => $this->status(),
        ];
    }

    public function coreReady(): bool
    {
        try {
            if (! $this->db->tableExists('users')) {
                return false;
            }

            // Table alone is not enough — hosting installs often create `users` with zero rows.
            return $this->db->table('users')
                ->where('role', 'ADMIN')
                ->where('is_active', 1)
                ->countAllResults() > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return array<string,bool>
     */
    public function status(): array
    {
        $tables = [
            'users', 'user_logged_sessions', 'menu_modules', 'menu_main', 'menu_role_groups', 'menu_role_maps',
            'menu_user_group_maps', 'menu_auto_role_maps', 'dash_widget', 'dash_widget_role', 'dash_user_layout',
            'app_settings', 'projects', 'project_unit_types', 'rera_doc_types', 'project_rera_docs',
            'project_units', 'project_unit_allotments',
            'locations', 'site_locations', 'user_site_access', 'items', 'item_units', 'vendors', 'customers', 'contractors',
            'states', 'districts', 'units', 'tax_slabs', 'hsn_sac', 'item_groups',
            'project_estimates', 'purchase_orders', 'po_items', 'grns', 'grn_items', 'purchase_returns',
            'purchase_return_items', 'stock_transfers', 'stock_transfer_items', 'material_issues', 'material_issue_items',
            'material_returns', 'material_return_items', 'material_sales', 'material_sale_items', 'stock_movements',
            'material_sale_returns', 'material_sale_return_items', 'stock_journals', 'stock_journal_items',
            'ledgers', 'acc_vouchers', 'acc_voucher_lines', 'ledger_entries',
            'document_attachments', 'transaction_formats', 'contractor_work_orders', 'work_progress_logs',
            'contractor_payments', 'labourers', 'labour_attendance', 'labour_wage_payments',
            'labour_wage_payment_lines', 'labour_payment_entries',
        ];
        $out = [];
        foreach ($tables as $table) {
            $out[$table] = $this->db->tableExists($table);
        }

        return $out;
    }

    private function note(string $message): void
    {
        $this->changes[] = $message;
    }

    private function ensureUsersTable(): void
    {
        if ($this->db->tableExists('users')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 120],
            'email' => ['type' => 'VARCHAR', 'constraint' => 191],
            'password_hash' => ['type' => 'VARCHAR', 'constraint' => 255],
            'role' => [
                'type'       => 'ENUM',
                'constraint' => ['ADMIN', 'STOREKEEPER', 'SITE_ENGINEER', 'ACCOUNTANT', 'APPROVER'],
                'default'    => 'STOREKEEPER',
            ],
            'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'avatar_path' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('email');
        $this->forge->createTable('users', true);
        $this->note('Created table users');
    }

    private function ensureUserLoggedSessionsTable(): void
    {
        if ($this->db->tableExists('user_logged_sessions')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'session_token' => ['type' => 'VARCHAR', 'constraint' => 64],
            'hash_tag' => ['type' => 'VARCHAR', 'constraint' => 64],
            'sec_check' => ['type' => 'VARCHAR', 'constraint' => 64],
            'ip_address' => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'logged_status' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'session_expiry' => ['type' => 'DATETIME'],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['session_token', 'logged_status']);
        $this->forge->addKey('user_id');
        $this->forge->createTable('user_logged_sessions', true);
        $this->note('Created table user_logged_sessions');
    }

    private function ensureMenuModulesTable(): void
    {
        if ($this->db->tableExists('menu_modules')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'code' => ['type' => 'VARCHAR', 'constraint' => 50],
            'name' => ['type' => 'VARCHAR', 'constraint' => 100],
            'sort_order' => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('code');
        $this->forge->createTable('menu_modules', true);
        $this->note('Created table menu_modules');
    }

    private function ensureMenuMainTable(): void
    {
        if ($this->db->tableExists('menu_main')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'module_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'menu_key' => ['type' => 'VARCHAR', 'constraint' => 50],
            'label' => ['type' => 'VARCHAR', 'constraint' => 120],
            'controller' => ['type' => 'VARCHAR', 'constraint' => 80],
            'icon' => ['type' => 'VARCHAR', 'constraint' => 60, 'default' => 'bi-circle'],
            'sort_order' => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'parent_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('controller');
        $this->forge->addKey('module_id');
        $this->forge->createTable('menu_main', true);
        $this->note('Created table menu_main');
    }

    private function ensureMenuRoleGroupsTable(): void
    {
        if ($this->db->tableExists('menu_role_groups')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'role_code' => ['type' => 'VARCHAR', 'constraint' => 40],
            'name' => ['type' => 'VARCHAR', 'constraint' => 100],
            'remark' => ['type' => 'VARCHAR', 'constraint' => 200, 'null' => true],
            'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('role_code');
        $this->forge->createTable('menu_role_groups', true);
        $this->note('Created table menu_role_groups');
    }

    /** User↔pack maps, auto-alloc by job role, remark/is_active on packs. */
    private function ensureMenuAclPackTables(): void
    {
        $acl = new MenuAclService($this->db);
        $acl->ensureTables();
        if ($this->db->tableExists('menu_user_group_maps')) {
            $this->note('Ensured menu_user_group_maps');
        }
        if ($this->db->tableExists('menu_auto_role_maps')) {
            $this->note('Ensured menu_auto_role_maps');
        }
    }

    private function ensureMenuRoleMapsTable(): void
    {
        if ($this->db->tableExists('menu_role_maps')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'role_group_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'menu_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'excess' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['role_group_id', 'menu_id']);
        $this->forge->createTable('menu_role_maps', true);
        $this->note('Created table menu_role_maps');
    }

    private function ensureAppSettingsTable(): void
    {
        if ($this->db->tableExists('app_settings')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'setting_key' => ['type' => 'VARCHAR', 'constraint' => 100],
            'setting_value' => ['type' => 'TEXT', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('setting_key');
        $this->forge->createTable('app_settings', true);
        $this->note('Created table app_settings');
    }

    private function ensureForgotPassTokenTable(): void
    {
        if ($this->db->tableExists('forgot_pass_token')) {
            return;
        }
        $this->forge->addField([
            'token_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'user_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'token_no'   => ['type' => 'VARCHAR', 'constraint' => 64],
            'token_otp'  => ['type' => 'VARCHAR', 'constraint' => 5],
            'token_time' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('token_id', true);
        $this->forge->addKey(['token_no', 'token_otp']);
        $this->forge->createTable('forgot_pass_token', true);
        $this->note('Created table forgot_pass_token');
    }

    private function ensureProjectsTable(): void
    {
        if ($this->db->tableExists('projects')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'code' => ['type' => 'VARCHAR', 'constraint' => 40],
            'name' => ['type' => 'VARCHAR', 'constraint' => 200],
            'client_name' => ['type' => 'VARCHAR', 'constraint' => 200, 'null' => true],
            'developer_name' => ['type' => 'VARCHAR', 'constraint' => 200, 'null' => true],
            'rera_no' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'plot_survey' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'city' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'project_type' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'ownership' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'site_address' => ['type' => 'TEXT', 'null' => true],
            'description' => ['type' => 'TEXT', 'null' => true],
            'photo_path' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'work_scope' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'contract_type' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'estimated_value' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'null' => true],
            'towers_wings' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'floors_count' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'plot_area_sqft' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'null' => true],
            'architect_name' => ['type' => 'VARCHAR', 'constraint' => 200, 'null' => true],
            'structural_consultant' => ['type' => 'VARCHAR', 'constraint' => 200, 'null' => true],
            'pmc_name' => ['type' => 'VARCHAR', 'constraint' => 200, 'null' => true],
            'total_units' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'total_built_up_sqft' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'start_date' => ['type' => 'DATE', 'null' => true],
            'end_date' => ['type' => 'DATE', 'null' => true],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['PLANNING', 'ACTIVE', 'ON_HOLD', 'COMPLETED'],
                'default'    => 'PLANNING',
            ],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('code');
        $this->forge->createTable('projects', true);
        $this->note('Created table projects');
    }

    /** Saleable / build unit mix lines under a project (type × count × built-up). */
    private function ensureProjectUnitTypesTable(): void
    {
        if ($this->db->tableExists('project_unit_types')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'project_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'unit_label' => ['type' => 'VARCHAR', 'constraint' => 120],
            'unit_count' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'built_up_sqft' => ['type' => 'DECIMAL', 'constraint' => '12,2', 'null' => true],
            'carpet_sqft' => ['type' => 'DECIMAL', 'constraint' => '12,2', 'null' => true],
            'sort_order' => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('project_id');
        $this->forge->createTable('project_unit_types', true);
        $this->note('Created table project_unit_types');
    }

    private function ensureReraDocTypesTable(): void
    {
        if ($this->db->tableExists('rera_doc_types')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'code' => ['type' => 'VARCHAR', 'constraint' => 40],
            'label' => ['type' => 'VARCHAR', 'constraint' => 200],
            'category' => ['type' => 'VARCHAR', 'constraint' => 80, 'default' => 'Other'],
            'is_required' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'sort_order' => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('code');
        $this->forge->createTable('rera_doc_types', true);
        $this->note('Created table rera_doc_types');
    }

    private function ensureProjectReraDocsTable(): void
    {
        if ($this->db->tableExists('project_rera_docs')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'project_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'doc_type_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['MISSING', 'COLLECTED', 'SUBMITTED', 'ACCEPTED', 'REJECTED', 'NA'],
                'default'    => 'MISSING',
            ],
            'doc_ref_no' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'doc_date' => ['type' => 'DATE', 'null' => true],
            'submitted_on' => ['type' => 'DATE', 'null' => true],
            'authority_remark' => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'internal_note' => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['project_id', 'doc_type_id']);
        $this->forge->addKey('status');
        $this->forge->createTable('project_rera_docs', true);
        $this->note('Created table project_rera_docs');
    }

    private function ensureProjectUnitsTable(): void
    {
        if ($this->db->tableExists('project_units')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'project_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'unit_type_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'wing_tower' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'floor_no' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'unit_no' => ['type' => 'VARCHAR', 'constraint' => 80],
            'carpet_sqft' => ['type' => 'DECIMAL', 'constraint' => '12,2', 'null' => true],
            'built_up_sqft' => ['type' => 'DECIMAL', 'constraint' => '12,2', 'null' => true],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['AVAILABLE', 'BOOKED', 'ALLOTTED', 'REGISTERED', 'CANCELLED'],
                'default'    => 'AVAILABLE',
            ],
            'sort_order' => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['project_id', 'unit_no']);
        $this->forge->addKey('status');
        $this->forge->createTable('project_units', true);
        $this->note('Created table project_units');
    }

    private function ensureProjectUnitAllotmentsTable(): void
    {
        if ($this->db->tableExists('project_unit_allotments')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'project_unit_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'buyer_name' => ['type' => 'VARCHAR', 'constraint' => 200],
            'buyer_phone' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'buyer_email' => ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true],
            'agreement_no' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'agreement_date' => ['type' => 'DATE', 'null' => true],
            'allotment_date' => ['type' => 'DATE', 'null' => true],
            'register_book_no' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'register_entry_no' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'register_entry_date' => ['type' => 'DATE', 'null' => true],
            'consideration_amount' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'null' => true],
            'unit_status' => [
                'type'       => 'ENUM',
                'constraint' => ['BOOKED', 'ALLOTTED', 'REGISTERED', 'CANCELLED'],
                'default'    => 'ALLOTTED',
            ],
            'notes' => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'is_current' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('project_unit_id');
        $this->forge->addKey('is_current');
        $this->forge->createTable('project_unit_allotments', true);
        $this->note('Created table project_unit_allotments');
    }

    private function seedReraDocTypes(): void
    {
        if (! $this->db->tableExists('rera_doc_types')) {
            return;
        }
        $now  = date('Y-m-d H:i:s');
        $rows = [
            ['TITLE_DEED', 'Title deed / ownership proof', 'Title / ownership', 1, 10],
            ['MUTATION', 'Mutation / 7/12 / property card', 'Title / ownership', 1, 20],
            ['TAX_RECEIPT', 'Property tax receipts', 'Title / ownership', 0, 30],
            ['SANCTION_PLAN', 'Sanctioned building plan', 'Sanctioned plans', 1, 40],
            ['LAYOUT_PLAN', 'Layout / site plan', 'Sanctioned plans', 1, 50],
            ['FIRE_NOC', 'Fire NOC', 'Sanctioned plans', 0, 60],
            ['ARCH_CERT', 'Architect certificate', 'Professional certificates', 1, 70],
            ['ENG_CERT', 'Engineer certificate', 'Professional certificates', 1, 80],
            ['CA_CERT', 'CA / chartered accountant certificate', 'Professional certificates', 1, 90],
            ['RERA_APP', 'RERA application / Form A', 'RERA filings', 1, 100],
            ['RERA_FORM_B', 'RERA Form B / declaration', 'RERA filings', 1, 110],
            ['RERA_CERT', 'RERA registration certificate', 'RERA filings', 1, 120],
            ['ENV_CLEAR', 'Environment clearance', 'Approvals / clearances', 0, 130],
            ['WATER_NOC', 'Water / sewerage NOC', 'Approvals / clearances', 0, 140],
            ['ELEC_NOC', 'Electricity NOC', 'Approvals / clearances', 0, 150],
            ['BROCHURE', 'Project brochure / disclosure', 'Sales / disclosure', 0, 160],
            ['AFS_TEMPLATE', 'Agreement for sale template', 'Sales / disclosure', 1, 170],
            ['ALLOT_SAMPLE', 'Allotment letter sample', 'Sales / disclosure', 0, 180],
            ['CC_OC', 'Completion / occupancy certificate', 'Completion', 0, 190],
            ['OTHER_REF', 'Other reference document', 'Other', 0, 200],
        ];
        foreach ($rows as [$code, $label, $category, $required, $sort]) {
            $exists = $this->db->table('rera_doc_types')->where('code', $code)->countAllResults();
            if ($exists > 0) {
                continue;
            }
            $this->db->table('rera_doc_types')->insert([
                'code'        => $code,
                'label'       => $label,
                'category'    => $category,
                'is_required' => $required,
                'sort_order'  => $sort,
                'is_active'   => 1,
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
        }
        $this->note('Seeded RERA document types');
    }

    private function ensureLocationsTable(): void
    {
        if ($this->db->tableExists('locations')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 200],
            'is_central' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'project_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'incharge_user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('project_id');
        $this->forge->createTable('locations', true);
        $this->note('Created table locations');
    }

    /**
     * Places inside a site (floor / rack / shelf / room). Stock stays on locations (sites).
     */
    private function ensureSiteLocationsTable(): void
    {
        if ($this->db->tableExists('site_locations')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'site_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'parent_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'code' => ['type' => 'VARCHAR', 'constraint' => 40],
            'name' => ['type' => 'VARCHAR', 'constraint' => 200],
            'location_type' => [
                'type'       => 'ENUM',
                'constraint' => ['FLOOR', 'ZONE', 'ROOM', 'RACK', 'SHELF', 'OTHER'],
                'default'    => 'RACK',
            ],
            'sort_order' => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'notes' => ['type' => 'TEXT', 'null' => true],
            'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('site_id');
        $this->forge->addKey('parent_id');
        $this->forge->addUniqueKey(['site_id', 'code']);
        $this->forge->createTable('site_locations', true);
        $this->note('Created table site_locations');
    }

    /** Which portal users may work inventory on which sites. */
    private function ensureUserSiteAccessTable(): void
    {
        if ($this->db->tableExists('user_site_access')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'location_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['user_id', 'location_id']);
        $this->forge->addKey('location_id');
        $this->forge->createTable('user_site_access', true);
        $this->note('Created table user_site_access');
    }

    /** First install: give every active user access to every site so inventory keeps working until tightened. */
    private function seedUserSiteAccessDefaults(): void
    {
        if (! $this->db->tableExists('user_site_access') || ! $this->db->tableExists('users') || ! $this->db->tableExists('locations')) {
            return;
        }
        if ($this->db->table('user_site_access')->countAllResults() > 0) {
            return;
        }
        $users = $this->db->table('users')->select('id')->where('is_active', 1)->get()->getResult();
        $sites = $this->db->table('locations')->select('id')->get()->getResult();
        if ($users === [] || $sites === []) {
            return;
        }
        $now   = date('Y-m-d H:i:s');
        $batch = [];
        foreach ($users as $u) {
            foreach ($sites as $s) {
                $batch[] = [
                    'user_id'     => (int) $u->id,
                    'location_id' => (int) $s->id,
                    'created_at'  => $now,
                ];
            }
        }
        foreach (array_chunk($batch, 200) as $chunk) {
            $this->db->table('user_site_access')->insertBatch($chunk);
        }
        $this->note('Seeded user_site_access for existing users/sites');
    }

    private function ensureItemsTable(): void
    {
        if ($this->db->tableExists('items')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'sku' => ['type' => 'VARCHAR', 'constraint' => 60],
            'name' => ['type' => 'VARCHAR', 'constraint' => 200],
            'category' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'default_unit' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Nos'],
            'gst_rate' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 0],
            'reorder_level' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => 0],
            'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('sku');
        $this->forge->createTable('items', true);
        $this->note('Created table items');
    }

    private function ensureItemUnitsTable(): void
    {
        if ($this->db->tableExists('item_units')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'item_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'unit_code' => ['type' => 'VARCHAR', 'constraint' => 20],
            'is_base' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'factor_to_base' => ['type' => 'DECIMAL', 'constraint' => '14,6', 'default' => 1],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['item_id', 'unit_code']);
        $this->forge->createTable('item_units', true);
        $this->note('Created table item_units');
    }

    private function ensureVendorsTable(): void
    {
        if ($this->db->tableExists('vendors')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 200],
            'gstin' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'phone' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'email' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'address' => ['type' => 'TEXT', 'null' => true],
            'opening_balance' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('vendors', true);
        $this->note('Created table vendors');
    }

    private function ensureCustomersTable(): void
    {
        if ($this->db->tableExists('customers')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 200],
            'phone' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'gstin' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'address' => ['type' => 'TEXT', 'null' => true],
            'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('customers', true);
        $this->note('Created table customers');
    }

    private function ensureContractorsTable(): void
    {
        if ($this->db->tableExists('contractors')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 200],
            'trade' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'phone' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'bank_account' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'upi_id' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'pan' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('contractors', true);
        $this->note('Created table contractors');
    }

    private function ensureProjectEstimatesTable(): void
    {
        if ($this->db->tableExists('project_estimates')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'project_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'item_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'estimated_qty' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => 0],
            'estimated_rate' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'notes' => ['type' => 'TEXT', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['project_id', 'item_id']);
        $this->forge->createTable('project_estimates', true);
        $this->note('Created table project_estimates');
    }

    private function ensurePurchaseOrdersTable(): void
    {
        if ($this->db->tableExists('purchase_orders')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'po_number' => ['type' => 'VARCHAR', 'constraint' => 40],
            'project_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'vendor_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'target_location_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'po_date' => ['type' => 'DATE'],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['DRAFT', 'SUBMITTED', 'APPROVED', 'PARTIAL', 'RECEIVED', 'CANCELLED'],
                'default'    => 'DRAFT',
            ],
            'total_amount' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'approved_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'approved_at' => ['type' => 'DATETIME', 'null' => true],
            'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('po_number');
        $this->forge->addKey('project_id');
        $this->forge->createTable('purchase_orders', true);
        $this->note('Created table purchase_orders');
    }

    private function ensurePoItemsTable(): void
    {
        if ($this->db->tableExists('po_items')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'po_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'item_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'ordered_qty' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => 0],
            'received_qty' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => 0],
            'unit_code' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Nos'],
            'unit_rate' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'tax_percent' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 0],
            'line_total' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('po_id');
        $this->forge->createTable('po_items', true);
        $this->note('Created table po_items');
    }

    private function ensureGrnsTable(): void
    {
        if ($this->db->tableExists('grns')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'grn_number' => ['type' => 'VARCHAR', 'constraint' => 40],
            'po_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'location_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'vendor_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'received_date' => ['type' => 'DATE'],
            'challan_no' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'received_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['DRAFT', 'SUBMITTED', 'APPROVED', 'POSTED', 'CANCELLED'],
                'default'    => 'DRAFT',
            ],
            'approved_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'approved_at' => ['type' => 'DATETIME', 'null' => true],
            'posted_at' => ['type' => 'DATETIME', 'null' => true],
            'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('grn_number');
        $this->forge->createTable('grns', true);
        $this->note('Created table grns');
    }

    private function ensureGrnItemsTable(): void
    {
        if ($this->db->tableExists('grn_items')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'grn_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'po_item_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'item_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'qty_received' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => 0],
            'unit_code' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Nos'],
            'unit_rate' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('grn_id');
        $this->forge->createTable('grn_items', true);
        $this->note('Created table grn_items');
    }

    private function ensurePurchaseReturnsTable(): void
    {
        if ($this->db->tableExists('purchase_returns')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'return_no' => ['type' => 'VARCHAR', 'constraint' => 40],
            'vendor_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'location_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'grn_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'return_date' => ['type' => 'DATE'],
            'reason' => ['type' => 'TEXT', 'null' => true],
            'total_amount' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'acc_voucher_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'DRAFT'],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('return_no');
        $this->forge->createTable('purchase_returns', true);
        $this->note('Created table purchase_returns');
    }

    private function ensurePurchaseReturnItemsTable(): void
    {
        if ($this->db->tableExists('purchase_return_items')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'purchase_return_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'item_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'unit_code' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Nos'],
            'qty_returned' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => 0],
            'unit_rate' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('purchase_return_id');
        $this->forge->createTable('purchase_return_items', true);
        $this->note('Created table purchase_return_items');
    }

    /** Tally-style PR money reverse columns on existing installs. */
    private function ensurePurchaseReturnAccountColumns(): void
    {
        if (! $this->db->tableExists('purchase_returns')) {
            return;
        }
        $cols = [
            'grn_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'total_amount' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0, 'null' => false],
            'acc_voucher_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
        ];
        foreach ($cols as $name => $def) {
            if (! $this->db->fieldExists($name, 'purchase_returns')) {
                $this->forge->addColumn('purchase_returns', [$name => $def]);
                $this->note('Added purchase_returns.' . $name);
            }
        }
    }

    private function ensureStockTransfersTable(): void
    {
        if ($this->db->tableExists('stock_transfers')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'transfer_no' => ['type' => 'VARCHAR', 'constraint' => 40],
            'from_location_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'to_location_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'transfer_date' => ['type' => 'DATE'],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['IN_TRANSIT', 'RECEIVED', 'CANCELLED'],
                'default'    => 'IN_TRANSIT',
            ],
            'dispatched_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'received_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('transfer_no');
        $this->forge->createTable('stock_transfers', true);
        $this->note('Created table stock_transfers');
    }

    private function ensureStockTransferItemsTable(): void
    {
        if ($this->db->tableExists('stock_transfer_items')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'transfer_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'item_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'qty_sent' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => 0],
            'qty_received' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('transfer_id');
        $this->forge->createTable('stock_transfer_items', true);
        $this->note('Created table stock_transfer_items');
    }

    private function ensureMaterialIssuesTable(): void
    {
        if ($this->db->tableExists('material_issues')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'issue_no' => ['type' => 'VARCHAR', 'constraint' => 40],
            'project_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'location_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'issued_to_contractor_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'issued_to_name' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'work_area' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'issue_date' => ['type' => 'DATE'],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['DRAFT', 'SUBMITTED', 'APPROVED', 'POSTED', 'CANCELLED'],
                'default'    => 'DRAFT',
            ],
            'approved_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'approved_at' => ['type' => 'DATETIME', 'null' => true],
            'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('issue_no');
        $this->forge->addKey('project_id');
        $this->forge->createTable('material_issues', true);
        $this->note('Created table material_issues');
    }

    private function ensureMaterialIssueItemsTable(): void
    {
        if ($this->db->tableExists('material_issue_items')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'issue_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'item_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'qty_issued' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => 0],
            'unit_code' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Nos'],
            'unit_cost' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('issue_id');
        $this->forge->createTable('material_issue_items', true);
        $this->note('Created table material_issue_items');
    }

    private function ensureMaterialReturnsTable(): void
    {
        if ($this->db->tableExists('material_returns')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'return_no' => ['type' => 'VARCHAR', 'constraint' => 40],
            'return_type' => [
                'type'       => 'ENUM',
                'constraint' => ['SITE_TO_STORE', 'STORE_TO_VENDOR'],
                'default'    => 'SITE_TO_STORE',
            ],
            'location_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'reference_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'return_date' => ['type' => 'DATE'],
            'reason' => ['type' => 'TEXT', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('return_no');
        $this->forge->createTable('material_returns', true);
        $this->note('Created table material_returns');
    }

    private function ensureMaterialReturnItemsTable(): void
    {
        if ($this->db->tableExists('material_return_items')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'return_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'item_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'qty_returned' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => 0],
            'unit_rate' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('return_id');
        $this->forge->createTable('material_return_items', true);
        $this->note('Created table material_return_items');
    }

    private function ensureMaterialSalesTable(): void
    {
        if ($this->db->tableExists('material_sales')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'sale_no' => ['type' => 'VARCHAR', 'constraint' => 40],
            'location_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'customer_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'sale_date' => ['type' => 'DATE'],
            'total_amount' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'payment_status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'UNPAID'],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['DRAFT', 'SUBMITTED', 'APPROVED', 'POSTED', 'CANCELLED'],
                'default'    => 'DRAFT',
            ],
            'approved_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'approved_at' => ['type' => 'DATETIME', 'null' => true],
            'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('sale_no');
        $this->forge->createTable('material_sales', true);
        $this->note('Created table material_sales');
    }

    private function ensureMaterialSaleItemsTable(): void
    {
        if ($this->db->tableExists('material_sale_items')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'sale_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'item_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'qty_sold' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => 0],
            'unit_code' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Nos'],
            'sale_rate' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'line_total' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('sale_id');
        $this->forge->createTable('material_sale_items', true);
        $this->note('Created table material_sale_items');
    }

    private function ensureStockMovementsTable(): void
    {
        if ($this->db->tableExists('stock_movements')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'location_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'item_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'movement_type' => ['type' => 'VARCHAR', 'constraint' => 30],
            'reference_type' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'reference_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'unit_code' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Nos'],
            'qty_change' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => 0],
            'balance_after' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => 0],
            'unit_cost' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['location_id', 'item_id', 'unit_code', 'created_at']);
        $this->forge->createTable('stock_movements', true);
        $this->note('Created table stock_movements');
    }

    private function ensureDocumentAttachmentsTable(): void
    {
        if ($this->db->tableExists('document_attachments')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'doc_type' => ['type' => 'VARCHAR', 'constraint' => 40],
            'doc_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'file_name' => ['type' => 'VARCHAR', 'constraint' => 255],
            'original_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'mime' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'size_bytes' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['doc_type', 'doc_id']);
        $this->forge->createTable('document_attachments', true);
        $this->note('Created table document_attachments');
    }

    private function ensureTransactionFormatsTable(): void
    {
        if ($this->db->tableExists('transaction_formats')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'type_code' => ['type' => 'VARCHAR', 'constraint' => 10],
            'prefix' => ['type' => 'VARCHAR', 'constraint' => 20],
            'next_number' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 1],
            'pad_length' => ['type' => 'TINYINT', 'constraint' => 2, 'default' => 4],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('type_code');
        $this->forge->createTable('transaction_formats', true);
        $this->note('Created table transaction_formats');
    }

    private function ensureContractorWorkOrdersTable(): void
    {
        if ($this->db->tableExists('contractor_work_orders')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'wo_number' => ['type' => 'VARCHAR', 'constraint' => 40],
            'project_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'contractor_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'work_description' => ['type' => 'TEXT', 'null' => true],
            'billing_type' => [
                'type'       => 'ENUM',
                'constraint' => ['UNIT_RATE', 'LUMP_SUM'],
                'default'    => 'LUMP_SUM',
            ],
            'allocated_qty' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => 0],
            'unit' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'rate' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'total_allocated_amount' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'retention_percent' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 0],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['OPEN', 'IN_PROGRESS', 'COMPLETED'],
                'default'    => 'OPEN',
            ],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('wo_number');
        $this->forge->addKey('project_id');
        $this->forge->createTable('contractor_work_orders', true);
        $this->note('Created table contractor_work_orders');
    }

    private function ensureWorkProgressLogsTable(): void
    {
        if ($this->db->tableExists('work_progress_logs')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'work_order_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'log_date' => ['type' => 'DATE'],
            'qty_completed' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => 0],
            'completion_percent' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 0],
            'verified_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'remarks' => ['type' => 'TEXT', 'null' => true],
            'photo_path' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('work_order_id');
        $this->forge->createTable('work_progress_logs', true);
        $this->note('Created table work_progress_logs');
    }

    private function ensureContractorPaymentsTable(): void
    {
        if ($this->db->tableExists('contractor_payments')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'bill_no' => ['type' => 'VARCHAR', 'constraint' => 40],
            'work_order_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'contractor_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'project_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'bill_date' => ['type' => 'DATE'],
            'gross_amount' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'advance_deducted' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'retention_held' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'net_payable' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'paid_amount' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['PENDING', 'PARTIAL', 'PAID'],
                'default'    => 'PENDING',
            ],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('bill_no');
        $this->forge->addKey('project_id');
        $this->forge->addKey('work_order_id');
        $this->forge->createTable('contractor_payments', true);
        $this->note('Created table contractor_payments');
    }

    /**
     * Additive columns for databases created before the business layer existed.
     * Stock buckets are item + unit, so every line table needs a unit_code.
     */
    private function ensureExtraColumns(): void
    {
        $this->ensureForgotPassTokenTable();

        $unit     = ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Nos'];
        $userCol  = ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true];
        $dateCol  = ['type' => 'DATETIME', 'null' => true];
        $workflow = [
            'type'       => 'ENUM',
            'constraint' => ['DRAFT', 'SUBMITTED', 'APPROVED', 'POSTED', 'CANCELLED'],
            'default'    => 'DRAFT',
        ];

        $varchar40  = ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true];
        $varchar80  = ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true];
        $varchar120 = ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true];
        $varchar200 = ['type' => 'VARCHAR', 'constraint' => 200, 'null' => true];
        $varchar255 = ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true];
        $textCol    = ['type' => 'TEXT', 'null' => true];
        $dateOnly   = ['type' => 'DATE', 'null' => true];

        $columns = [
            // line tables: stock buckets are item + unit
            'po_items'              => ['unit_code' => $unit],
            'grn_items'             => ['unit_code' => $unit],
            'material_issue_items'  => ['unit_code' => $unit],
            'material_sale_items'   => ['unit_code' => $unit],
            'purchase_return_items' => ['unit_code' => $unit],
            'stock_transfer_items'  => ['unit_code' => $unit],
            'material_return_items' => ['unit_code' => $unit],
            'stock_movements'       => ['unit_code' => $unit],
            // workflow columns
            'purchase_orders'  => ['approved_by' => $userCol, 'approved_at' => $dateCol, 'created_by' => $userCol],
            'grns'             => ['status' => $workflow, 'approved_by' => $userCol, 'approved_at' => $dateCol, 'posted_at' => $dateCol, 'created_by' => $userCol],
            'material_issues'  => ['status' => $workflow, 'approved_by' => $userCol, 'approved_at' => $dateCol, 'created_by' => $userCol],
            'material_sales'   => ['status' => $workflow, 'approved_by' => $userCol, 'approved_at' => $dateCol, 'created_by' => $userCol],
            // project profile + identifying image + unit totals
            'projects' => [
                'photo_path'          => $varchar255,
                'end_date'            => $dateOnly,
                'project_type'        => $varchar40,
                'ownership'           => $varchar40,
                'developer_name'      => $varchar200,
                'rera_no'             => $varchar80,
                'plot_survey'         => $varchar120,
                'city'                => $varchar120,
                'description'         => $textCol,
                'total_units'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
                'total_built_up_sqft'    => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
                'work_scope'             => $varchar40,
                'contract_type'          => $varchar40,
                'estimated_value'        => ['type' => 'DECIMAL', 'constraint' => '14,2', 'null' => true],
                'towers_wings'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
                'floors_count'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
                'plot_area_sqft'         => ['type' => 'DECIMAL', 'constraint' => '14,2', 'null' => true],
                'architect_name'         => $varchar200,
                'structural_consultant'  => $varchar200,
                'pmc_name'               => $varchar200,
            ],
        ];
        foreach ($columns as $table => $defs) {
            if (! $this->db->tableExists($table)) {
                continue;
            }
            foreach ($defs as $name => $def) {
                if ($this->db->fieldExists($name, $table)) {
                    continue;
                }
                $this->forge->addColumn($table, [$name => $def]);
                $this->note('Added ' . $table . '.' . $name);
            }
        }

        // Older installs had no SUBMITTED state on purchase orders.
        if ($this->db->tableExists('purchase_orders')) {
            $row = $this->db->query("SHOW COLUMNS FROM purchase_orders LIKE 'status'")->getRow();
            if ($row !== null && stripos((string) $row->Type, 'SUBMITTED') === false) {
                $this->db->query("ALTER TABLE purchase_orders MODIFY status ENUM('DRAFT','SUBMITTED','APPROVED','PARTIAL','RECEIVED','CANCELLED') NOT NULL DEFAULT 'DRAFT'");
                $this->note('Extended purchase_orders.status with SUBMITTED');
            }
        }

        // Bucket lookups (location + item + unit) are the hot path for on-hand quantities.
        if ($this->db->tableExists('stock_movements') && $this->db->fieldExists('unit_code', 'stock_movements')) {
            $has = $this->db->query("SHOW INDEX FROM stock_movements WHERE Key_name = 'idx_stock_bucket'")->getNumRows();
            if ($has === 0) {
                $this->db->query('ALTER TABLE stock_movements ADD INDEX idx_stock_bucket (location_id, item_id, unit_code)');
                $this->note('Added stock_movements bucket index');
            }
        }

    }

    /**
     * Project-scoped lists/reports filter by project_id first — index those hot tables.
     */
    private function ensureProjectSpeedIndexes(): void
    {
        $indexes = [
            // Expense / estimate: PO → GRN → PE and Issue issued qty
            'purchase_orders'         => ['idx_po_project' => 'project_id'],
            'material_issues'         => ['idx_mi_project' => 'project_id'],
            'contractor_work_orders'  => ['idx_cwo_project' => 'project_id'],
            'contractor_payments'     => [
                'idx_cp_project'    => 'project_id',
                'idx_cp_work_order' => 'work_order_id',
            ],
            'work_progress_logs'      => ['idx_wpl_project' => 'project_id'],
            'temporary_labour_pays'   => ['idx_tl_project' => 'project_id'],
            'labour_wage_payments'    => ['idx_lwp_project' => 'project_id'],
        ];

        foreach ($indexes as $table => $defs) {
            if (! $this->db->tableExists($table)) {
                continue;
            }
            foreach ($defs as $keyName => $columns) {
                $firstCol = explode(',', str_replace(' ', '', $columns))[0];
                if (! $this->db->fieldExists($firstCol, $table)) {
                    continue;
                }
                $has = $this->db->query(
                    'SHOW INDEX FROM `' . $table . '` WHERE Key_name = ' . $this->db->escape($keyName)
                )->getNumRows();
                if ($has > 0) {
                    continue;
                }
                // Skip if any existing index already starts with the same leading column.
                $leading = $this->db->query(
                    'SHOW INDEX FROM `' . $table . '` WHERE Column_name = ' . $this->db->escape($firstCol) . ' AND Seq_in_index = 1'
                )->getNumRows();
                if ($leading > 0 && ! str_contains($columns, ',')) {
                    continue;
                }
                $this->db->query('ALTER TABLE `' . $table . '` ADD INDEX `' . $keyName . '` (' . $columns . ')');
                $this->note('Added ' . $table . '.' . $keyName . ' (' . $columns . ')');
            }
        }
    }

    private function seedMenuModules(): void
    {
        if (! $this->db->tableExists('menu_modules')) {
            return;
        }
        $modules = [
            ['code' => 'dashboard', 'name' => 'Dashboard', 'sort_order' => 10],
            ['code' => 'masters', 'name' => 'Masters', 'sort_order' => 20],
            ['code' => 'projects', 'name' => 'Projects', 'sort_order' => 24],
            ['code' => 'sites', 'name' => 'Sites', 'sort_order' => 26],
            ['code' => 'inventory', 'name' => 'Inventory', 'sort_order' => 30],
            ['code' => 'labor', 'name' => 'Labor', 'sort_order' => 40],
            ['code' => 'settings', 'name' => 'Settings', 'sort_order' => 50],
        ];
        foreach ($modules as $row) {
            $exists = $this->db->table('menu_modules')->where('code', $row['code'])->countAllResults();
            if ($exists > 0) {
                continue;
            }
            $this->db->table('menu_modules')->insert($row + ['is_active' => 1]);
            $this->note('Seeded menu module ' . $row['code']);
        }
    }

    private function seedMenus(): void
    {
        if (! $this->db->tableExists('menu_main')) {
            return;
        }
        if ($this->db->table('menu_main')->countAllResults() > 0) {
            return;
        }

        $moduleIds = [];
        foreach ($this->db->table('menu_modules')->get()->getResult() as $mod) {
            $moduleIds[$mod->code] = (int) $mod->id;
        }

        $sort = 10;
        $insert = static function (array $row) use (&$sort): array {
            $row['sort_order'] = $sort;
            $sort += 10;

            return $row + ['is_active' => 1, 'parent_id' => $row['parent_id'] ?? null];
        };

        // Top-level: Home → Profile → Masters → Projects → Sites → Inventory → Labor → Settings.
        $groups = [
            ['grp_home', 'Home', 'homeFolder', 'bi-house', $moduleIds['dashboard'] ?? 1],
            ['grp_profile', 'Profile', 'profileFolder', 'bi-person-badge', $moduleIds['settings'] ?? 5],
            ['grp_masters', 'Masters', 'mastersFolder', 'bi-journal-bookmark', $moduleIds['masters'] ?? 2],
            ['grp_projects', 'Projects', 'projectsFolder', 'bi-building', $moduleIds['projects'] ?? ($moduleIds['masters'] ?? 2)],
            ['grp_sites', 'Sites', 'sitesFolder', 'bi-geo-alt', $moduleIds['sites'] ?? ($moduleIds['masters'] ?? 2)],
            ['grp_inventory', 'Inventory', 'inventoryFolder', 'bi-boxes', $moduleIds['inventory'] ?? 3],
            ['grp_labor', 'Labor', 'laborFolder', 'bi-hammer', $moduleIds['labor'] ?? 4],
            ['grp_settings', 'Settings', 'settingsFolder', 'bi-gear', $moduleIds['settings'] ?? 5],
        ];
        $groupIds = [];
        foreach ($groups as [$key, $label, $controller, $icon, $moduleId]) {
            $this->db->table('menu_main')->insert($insert([
                'module_id'  => $moduleId,
                'menu_key'   => $key,
                'label'      => $label,
                'controller' => $controller,
                'icon'       => $icon,
                'parent_id'  => null,
            ]));
            $groupIds[$key] = (int) $this->db->insertID();
        }

        // Nested Manage Item under Masters (CSO pattern).
        $this->db->table('menu_main')->insert($insert([
            'module_id'  => $moduleIds['masters'] ?? 2,
            'menu_key'   => 'grp_manage_item',
            'label'      => 'Manage Item',
            'controller' => 'manageItemFolder',
            'icon'       => 'bi-boxes',
            'parent_id'  => $groupIds['grp_masters'],
        ]));
        $groupIds['grp_manage_item'] = (int) $this->db->insertID();

        $leaf = static function (string $groupKey, int $moduleId, string $key, string $label, string $icon) use (&$insert, $groupIds): array {
            return $insert([
                'module_id'  => $moduleId,
                'menu_key'   => $key,
                'label'      => $label,
                'controller' => $key,
                'icon'       => $icon,
                'parent_id'  => $groupIds[$groupKey] ?? null,
            ]);
        };

        $menus = [
            $leaf('grp_home', $moduleIds['dashboard'] ?? 1, 'dashboard', 'Dashboard', 'bi-speedometer2'),
            $leaf('grp_profile', $moduleIds['settings'] ?? 5, 'profile', 'My Profile', 'bi-person-circle'),
            $leaf('grp_profile', $moduleIds['settings'] ?? 5, 'changePassword', 'Change Password', 'bi-key'),
        ];

        // Parties under Masters; project/site leaves under their top-level groups (ensureMenuGroups also reparents).
        foreach ([
            ['stateMaster', 'State Master', 'bi-geo-alt'],
            ['vendors', 'Vendors', 'bi-truck'],
            ['customers', 'Customers', 'bi-people'],
            ['contractors', 'Contractors', 'bi-person-workspace'],
        ] as [$key, $label, $icon]) {
            $menus[] = $leaf('grp_masters', $moduleIds['masters'] ?? 2, $key, $label, $icon);
        }
        foreach ([
            ['projects', 'Projects', 'bi-building'],
            ['estimates', 'Estimates', 'bi-list-check'],
            ['reraProjectCheck', 'RERA Project Check', 'bi-clipboard-check'],
            ['projectUnits', 'Unit Allotment Book', 'bi-journal-bookmark'],
            ['projectExpense', 'Project Expense', 'bi-clipboard-data'],
        ] as [$key, $label, $icon]) {
            $menus[] = $leaf('grp_projects', $moduleIds['projects'] ?? ($moduleIds['masters'] ?? 2), $key, $label, $icon);
        }
        foreach ([
            ['locations', 'Sites', 'bi-geo-alt'],
            ['siteLocations', 'Locations', 'bi-diagram-3'],
        ] as [$key, $label, $icon]) {
            $menus[] = $leaf('grp_sites', $moduleIds['sites'] ?? ($moduleIds['masters'] ?? 2), $key, $label, $icon);
        }

        foreach ([
            ['items', 'Item Master', 'bi-box-seam'],
            ['itemGroups', 'Item Groups', 'bi-collection'],
            ['units', 'Unit Master', 'bi-rulers'],
            ['taxSlabs', 'GST Slabs', 'bi-percent'],
            ['hsn', 'HSN & GST', 'bi-upc'],
            ['catalogSeed', 'Seed Catalog', 'bi-cloud-download'],
        ] as [$key, $label, $icon]) {
            $menus[] = $leaf('grp_manage_item', $moduleIds['masters'] ?? 2, $key, $label, $icon);
        }

        // Nested Inventory folders (same shape as ensureMenuGroups upgrade path).
        foreach ([
            ['grp_inv_purchase', 'Purchase Transactions', 'purchaseTxnFolder', 'bi-cart-plus'],
            ['grp_inv_stock_journal', 'Stock Journal', 'stockJournalFolder', 'bi-journal-arrow-up'],
            ['grp_inv_sales', 'Sales', 'salesTxnFolder', 'bi-currency-rupee'],
        ] as [$key, $label, $controller, $icon]) {
            $this->db->table('menu_main')->insert($insert([
                'module_id'  => $moduleIds['inventory'] ?? 3,
                'menu_key'   => $key,
                'label'      => $label,
                'controller' => $controller,
                'icon'       => $icon,
                'parent_id'  => $groupIds['grp_inventory'],
            ]));
            $groupIds[$key] = (int) $this->db->insertID();
        }

        foreach ([
            ['grp_inv_purchase', 'purchaseOrder', 'Purchase Orders', 'bi-cart-plus'],
            ['grp_inv_purchase', 'truckReceive', 'Truck Receive', 'bi-truck'],
            ['grp_inv_purchase', 'purchaseGrn', 'Purchase GRN', 'bi-inbox'],
            ['grp_inv_purchase', 'purchaseReturn', 'Purchase Return', 'bi-arrow-return-left'],
            ['grp_inv_stock_journal', 'stockTransfer', 'Stock Transfer', 'bi-arrow-left-right'],
            ['grp_inv_stock_journal', 'materialIssue', 'Material Issue', 'bi-box-arrow-right'],
            ['grp_inv_stock_journal', 'materialReturn', 'Material Return', 'bi-box-arrow-in-left'],
            ['grp_inv_stock_journal', 'stockJournal', 'Stock Journal', 'bi-arrow-left-right'],
            ['grp_inv_sales', 'materialSale', 'Material Sale', 'bi-currency-rupee'],
            ['grp_inv_sales', 'materialSaleReturn', 'Sale Return', 'bi-arrow-return-right'],
        ] as [$parentKey, $key, $label, $icon]) {
            $menus[] = $leaf($parentKey, $moduleIds['inventory'] ?? 3, $key, $label, $icon);
        }

        $this->db->table('menu_main')->insert($insert([
            'module_id'  => $moduleIds['inventory'] ?? 3,
            'menu_key'   => 'grp_inv_reports',
            'label'      => 'Inventory Reports',
            'controller' => 'inventoryReportsFolder',
            'icon'       => 'bi-file-earmark-bar-graph',
            'parent_id'  => $groupIds['grp_inventory'],
        ]));
        $groupIds['grp_inv_reports'] = (int) $this->db->insertID();
        foreach ([
            ['grp_inv_reports', 'stockLedger', 'Stock Ledger', 'bi-journal-text'],
            ['grp_inv_reports', 'stockValuation', 'Stock Valuation', 'bi-currency-rupee'],
            ['grp_inv_reports', 'itemConsumption', 'Item Consumption', 'bi-box-arrow-up'],
            ['grp_inv_reports', 'purchaseRegister', 'Purchase Register', 'bi-cart-check'],
            ['grp_inv_reports', 'issueRegister', 'Issue Register', 'bi-box-seam'],
            ['grp_inv_reports', 'stockInTransit', 'In-transit Stock', 'bi-truck'],
        ] as [$parentKey, $key, $label, $icon]) {
            $menus[] = $leaf($parentKey, $moduleIds['inventory'] ?? 3, $key, $label, $icon);
        }

        $this->db->table('menu_main')->insert($insert([
            'module_id'  => $moduleIds['settings'] ?? 5,
            'menu_key'   => 'grp_accounts',
            'label'      => 'Accounts',
            'controller' => 'accountsFolder',
            'icon'       => 'bi-cash-stack',
            'parent_id'  => null,
        ]));
        $groupIds['grp_accounts'] = (int) $this->db->insertID();
        foreach ([
            ['ledgers', 'Ledgers', 'bi-bookmark'],
            ['accountReceipt', 'Receipt', 'bi-box-arrow-in-down'],
            ['accountPayment', 'Payment', 'bi-box-arrow-up'],
            ['accountContra', 'Contra', 'bi-arrow-left-right'],
            ['accountJournal', 'Journal', 'bi-journal-text'],
            ['accountBulkReceipt', 'Bulk Receipt', 'bi-list-check'],
            ['accountBulkPayment', 'Bulk Payment', 'bi-list-ul'],
            ['accountDayBook', 'Day Book', 'bi-calendar3'],
            ['accountLedger', 'Account Ledger', 'bi-journal'],
            ['profitLoss', 'Profit & Loss', 'bi-graph-up'],
            ['balanceSheet', 'Balance Sheet', 'bi-pie-chart'],
            ['accountTrialBalance', 'Trial Balance', 'bi-balance-scale'],
            ['cashBankBook', 'Cash / Bank Book', 'bi-wallet2'],
            ['creditorsOutstanding', 'Creditors Outstanding', 'bi-people'],
            ['debtorsOutstanding', 'Debtors Outstanding', 'bi-person-check'],
            ['paymentRegister', 'Payment Register', 'bi-list-check'],
            ['receiptRegister', 'Receipt Register', 'bi-card-list'],
        ] as [$key, $label, $icon]) {
            $menus[] = $leaf('grp_accounts', $moduleIds['settings'] ?? 5, $key, $label, $icon);
        }

        foreach ([
            ['workOrders', 'Work Orders', 'bi-hammer'],
            ['laborKhata', 'Khata / Day log', 'bi-journal-text'],
            ['workProgress', 'Work Progress', 'bi-graph-up'],
            ['contractorPayments', 'Contractor Payments', 'bi-cash-coin'],
            ['labourers', 'Labourers', 'bi-people'],
            ['labourMuster', 'Muster', 'bi-calendar-check'],
            ['labourWages', 'Wage payments', 'bi-wallet2'],
            ['temporaryLabourPay', 'Temporary Labour Pay', 'bi-person-plus'],
            ['contractorPortal', 'Contractor portal', 'bi-person-badge'],
        ] as [$key, $label, $icon]) {
            $menus[] = $leaf('grp_labor', $moduleIds['labor'] ?? 4, $key, $label, $icon);
        }

        foreach ([
            ['users', 'Users', 'bi-person-gear'],
            ['menus', 'Menus', 'bi-menu-button-wide'],
            ['roleGroups', 'Role Menu Groups', 'bi-shield-lock'],
            ['userMenuAccess', 'User Menu Access', 'bi-person-check'],
            ['widgets', 'Dashboard widgets', 'bi-layout-wtf'],
            ['myDashboardLayout', 'My dashboard layout', 'bi-grid-1x2'],
            ['orgSettings', 'Org Settings', 'bi-gear'],
            ['financialYear', 'Financial Year', 'bi-calendar3'],
            ['transactionMaster', 'Transaction Master', 'bi-hash'],
        ] as [$key, $label, $icon]) {
            $menus[] = $leaf('grp_settings', $moduleIds['settings'] ?? 5, $key, $label, $icon);
        }

        $this->db->table('menu_main')->insertBatch($menus);
        $this->note('Seeded menu_main with CSO-style groups (' . (count($menus) + count($groups) + 1) . ' items)');
    }

    /** Financial Year + Transaction Master under Settings (upgrades). */
    private function ensureSettingsFyMenus(): void
    {
        if (! $this->db->tableExists('menu_main')) {
            return;
        }
        $moduleId = 5;
        $mod = $this->db->table('menu_modules')->where('code', 'settings')->get()->getRow();
        if ($mod) {
            $moduleId = (int) $mod->id;
        }
        $parentId = null;
        $grp = $this->db->table('menu_main')->where('menu_key', 'grp_settings')->get()->getRow();
        if ($grp) {
            $parentId = (int) $grp->id;
        }
        foreach ([
            ['financialYear', 'Financial Year', 'bi-calendar3', 96],
            ['transactionMaster', 'Transaction Master', 'bi-hash', 97],
            ['purchaseEntry', 'Purchase Entry', 'bi-receipt-cutoff', 55],
        ] as [$key, $label, $icon, $sort]) {
            if ($this->db->table('menu_main')->where('menu_key', $key)->countAllResults() > 0) {
                continue;
            }
            $parent = $parentId;
            $modUse = $moduleId;
            if ($key === 'purchaseEntry') {
                $acc = $this->db->table('menu_main')->where('menu_key', 'grp_accounts')->get()->getRow();
                if ($acc) {
                    $parent = (int) $acc->id;
                }
                $am = $this->db->table('menu_modules')->where('code', 'accounts')->get()->getRow();
                if ($am) {
                    $modUse = (int) $am->id;
                }
            }
            $this->db->table('menu_main')->insert([
                'module_id'  => $modUse,
                'menu_key'   => $key,
                'label'      => $label,
                'controller' => $key,
                'icon'       => $icon,
                'sort_order' => $sort,
                'parent_id'  => $parent,
                'is_active'  => 1,
            ]);
            $this->note('Seeded menu ' . $key);
        }
    }

    /** Add State / District / Unit / GST / HSN / Item group menus if missing (upgrades). */
    private function ensureExtraMasterMenus(): void
    {
        if (! $this->db->tableExists('menu_main')) {
            return;
        }
        $moduleId = 2;
        $mod      = $this->db->table('menu_modules')->where('code', 'masters')->get()->getRow();
        if ($mod) {
            $moduleId = (int) $mod->id;
        }
        $extras = [
            ['stateMaster', 'State Master', 'bi-geo-alt', 21],
            ['units', 'Units', 'bi-rulers', 25],
            ['taxSlabs', 'GST Slabs', 'bi-percent', 26],
            ['hsn', 'HSN & GST', 'bi-upc', 27],
            ['itemGroups', 'Item Groups', 'bi-collection', 28],
            ['catalogSeed', 'Seed Catalog', 'bi-cloud-download', 29],
        ];
        foreach ($extras as [$key, $label, $icon, $sort]) {
            $exists = $this->db->table('menu_main')->where('menu_key', $key)->countAllResults();
            if ($exists > 0) {
                continue;
            }
            if ($this->db->table('menu_main')->where('controller', $key)->countAllResults() > 0) {
                continue;
            }
            $parentId = null;
            $grp      = $this->db->table('menu_main')->where('menu_key', 'grp_manage_item')->get()->getRow();
            if ($grp === null) {
                $grp = $this->db->table('menu_main')->where('menu_key', 'grp_masters')->get()->getRow();
            }
            if ($grp) {
                $parentId = (int) $grp->id;
            }
            $this->db->table('menu_main')->insert([
                'module_id'  => $moduleId,
                'menu_key'   => $key,
                'label'      => $label,
                'controller' => $key,
                'icon'       => $icon,
                'sort_order' => $sort,
                'parent_id'  => $parentId,
                'is_active'  => 1,
            ]);
            $this->note('Added menu ' . $label . ($parentId ? ' under Masters' : ''));
        }
    }

    /** Add Labor khata / muster / wages menus if missing (upgrades). */
    private function ensureLaborMenus(): void
    {
        if (! $this->db->tableExists('menu_main')) {
            return;
        }
        $moduleId = 4;
        $mod      = $this->db->table('menu_modules')->where('code', 'labor')->get()->getRow();
        if ($mod) {
            $moduleId = (int) $mod->id;
        }
        $parentId = null;
        $grp      = $this->db->table('menu_main')->where('menu_key', 'grp_labor')->get()->getRow();
        if ($grp) {
            $parentId = (int) $grp->id;
        }
        $extras = [
            ['laborKhata', 'Khata / Day log', 'bi-journal-text', 166],
            ['labourers', 'Labourers', 'bi-people', 168],
            ['labourMuster', 'Muster', 'bi-calendar-check', 169],
            ['labourWages', 'Wage payments', 'bi-wallet2', 170],
            ['temporaryLabourPay', 'Temporary Labour Pay', 'bi-person-plus', 172],
            ['contractorPortal', 'Contractor portal', 'bi-person-badge', 171],
        ];
        foreach ($extras as [$key, $label, $icon, $sort]) {
            if ($this->db->table('menu_main')->where('menu_key', $key)->countAllResults() > 0) {
                continue;
            }
            if ($this->db->table('menu_main')->where('controller', $key)->countAllResults() > 0) {
                continue;
            }
            $this->db->table('menu_main')->insert([
                'module_id'  => $moduleId,
                'menu_key'   => $key,
                'label'      => $label,
                'controller' => $key,
                'icon'       => $icon,
                'sort_order' => $sort,
                'parent_id'  => $parentId,
                'is_active'  => 1,
            ]);
            $this->note('Added Labor menu ' . $label);
        }
    }

    /**
     * Ensure CSO-style groups: Home (primary) → Profile drop → Masters (+ Manage Item) → Inventory → Labor → Settings.
     * Safe for already-seeded menus.
     */
    private function ensureMenuGroups(): void
    {
        if (! $this->db->tableExists('menu_main')) {
            return;
        }

        $moduleIds = [];
        foreach ($this->db->table('menu_modules')->get()->getResult() as $mod) {
            $moduleIds[$mod->code] = (int) $mod->id;
        }

        // Ensure changePassword leaf exists for Profile drop.
        if ($this->db->table('menu_main')->where('menu_key', 'changePassword')->countAllResults() === 0
            && $this->db->table('menu_main')->where('controller', 'changePassword')->countAllResults() === 0) {
            $this->db->table('menu_main')->insert([
                'module_id'  => $moduleIds['settings'] ?? 5,
                'menu_key'   => 'changePassword',
                'label'      => 'Change Password',
                'controller' => 'changePassword',
                'icon'       => 'bi-key',
                'sort_order' => 12,
                'parent_id'  => null,
                'is_active'  => 1,
            ]);
            $this->note('Added menu Change Password');
        }
        // Rename profile leaf label to My Profile when present.
        $this->db->table('menu_main')->groupStart()
            ->where('menu_key', 'profile')
            ->orWhere('controller', 'profile')
            ->groupEnd()
            ->update(['label' => 'My Profile', 'icon' => 'bi-person-circle', 'menu_key' => 'profile', 'controller' => 'profile']);

        $groups = [
            // key => [label, controller, icon, moduleId, sort, parentKey|null, childKeys]
            'grp_home' => ['Home', 'homeFolder', 'bi-house', $moduleIds['dashboard'] ?? 1, 5, null, ['dashboard']],
            'grp_profile' => ['Profile', 'profileFolder', 'bi-person-badge', $moduleIds['settings'] ?? 5, 10, null, ['profile', 'changePassword']],
            'grp_masters' => ['Masters', 'mastersFolder', 'bi-journal-bookmark', $moduleIds['masters'] ?? 2, 20, null, [
                'stateMaster',
            ]],
            'grp_projects' => ['Projects', 'projectsFolder', 'bi-building', $moduleIds['projects'] ?? ($moduleIds['masters'] ?? 2), 55, null, [
                'projects', 'estimates', 'reraProjectCheck', 'projectUnits', 'projectExpense',
            ]],
            'grp_sites' => ['Sites', 'sitesFolder', 'bi-geo-alt', $moduleIds['sites'] ?? ($moduleIds['masters'] ?? 2), 60, null, [
                'locations', 'siteLocations',
            ]],
            'grp_parties' => ['Parties', 'partiesFolder', 'bi-people', $moduleIds['masters'] ?? 2, 30, 'grp_masters', [
                'vendors', 'customers', 'contractors',
            ]],
            'grp_manage_item' => ['Manage Item', 'manageItemFolder', 'bi-boxes', $moduleIds['masters'] ?? 2, 36, 'grp_masters', [
                'items', 'itemGroups', 'units', 'taxSlabs', 'hsn', 'catalogSeed',
            ]],
            'grp_inventory' => ['Inventory', 'inventoryFolder', 'bi-boxes', $moduleIds['inventory'] ?? 3, 85, null, []],
            'grp_inv_purchase' => ['Purchase Transactions', 'purchaseTxnFolder', 'bi-cart-plus', $moduleIds['inventory'] ?? 3, 90, 'grp_inventory', [
                'purchaseOrder', 'truckReceive', 'purchaseGrn', 'purchaseReturn',
            ]],
            'grp_inv_stock_journal' => ['Stock Journal', 'stockJournalFolder', 'bi-journal-arrow-up', $moduleIds['inventory'] ?? 3, 100, 'grp_inventory', [
                'stockTransfer', 'materialIssue', 'materialReturn', 'stockJournal',
            ]],
            'grp_inv_sales' => ['Sales', 'salesTxnFolder', 'bi-currency-rupee', $moduleIds['inventory'] ?? 3, 110, 'grp_inventory', [
                'materialSale', 'materialSaleReturn',
            ]],
            'grp_inv_reports' => ['Inventory Reports', 'inventoryReportsFolder', 'bi-file-earmark-bar-graph', $moduleIds['inventory'] ?? 3, 120, 'grp_inventory', [
                'stockLedger', 'stockValuation', 'itemConsumption', 'purchaseRegister', 'issueRegister', 'stockInTransit',
            ]],
            'grp_accounts' => ['Accounts', 'accountsFolder', 'bi-cash-stack', $moduleIds['settings'] ?? 5, 150, null, [
                'ledgers', 'purchaseEntry', 'accountReceipt', 'accountPayment', 'accountContra', 'accountJournal',
                'accountBulkReceipt', 'accountBulkPayment',
                'accountDayBook', 'accountLedger', 'profitLoss', 'balanceSheet', 'accountTrialBalance',
                'cashBankBook', 'creditorsOutstanding', 'debtorsOutstanding', 'paymentRegister', 'receiptRegister',
            ]],
            'grp_labor' => ['Labor', 'laborFolder', 'bi-hammer', $moduleIds['labor'] ?? 4, 165, null, [
                'workOrders', 'laborKhata', 'workProgress', 'contractorPayments',
                'labourers', 'labourMuster', 'labourWages', 'temporaryLabourPay', 'contractorPortal',
            ]],
            'grp_settings' => ['Settings', 'settingsFolder', 'bi-gear', $moduleIds['settings'] ?? 5, 195, null, [
                'users', 'orgSettings', 'financialYear', 'transactionMaster',
            ]],
            'grp_manage_menu' => ['Manage Menu', 'manageMenuFolder', 'bi-list-ul', $moduleIds['settings'] ?? 5, 210, 'grp_settings', [
                'menus', 'roleGroups', 'userMenuAccess', 'widgets', 'myDashboardLayout',
            ]],
        ];

        $groupIds = [];
        foreach ($groups as $key => [$label, $controller, $icon, $moduleId, $sortOrder, $parentKey, $childKeys]) {
            $row = $this->db->table('menu_main')->where('menu_key', $key)->get()->getRow();
            if ($row === null) {
                $row = $this->db->table('menu_main')->where('controller', $controller)->get()->getRow();
            }
            $parentId = null;
            if (is_string($parentKey) && isset($groupIds[$parentKey])) {
                $parentId = $groupIds[$parentKey];
            }
            if ($row === null) {
                $this->db->table('menu_main')->insert([
                    'module_id'  => $moduleId,
                    'menu_key'   => $key,
                    'label'      => $label,
                    'controller' => $controller,
                    'icon'       => $icon,
                    'sort_order' => $sortOrder,
                    'parent_id'  => $parentId,
                    'is_active'  => 1,
                ]);
                $groupIds[$key] = (int) $this->db->insertID();
                $this->note('Added menu group ' . $label);
            } else {
                $groupIds[$key] = (int) $row->id;
                $this->db->table('menu_main')->where('id', $groupIds[$key])->update([
                    'label'      => $label,
                    'controller' => $controller,
                    'icon'       => $icon,
                    'menu_key'   => $key,
                    'parent_id'  => $parentId,
                    'sort_order' => $sortOrder,
                    'is_active'  => 1,
                    'module_id'  => $moduleId,
                ]);
            }

            $childSort = $sortOrder + 1;
            foreach ($childKeys as $childKey) {
                $child = $this->db->table('menu_main')->where('menu_key', $childKey)->get()->getRow();
                if ($child === null) {
                    $child = $this->db->table('menu_main')->where('controller', $childKey)->get()->getRow();
                }
                if ($child === null) {
                    continue;
                }
                $this->db->table('menu_main')->where('id', (int) $child->id)->update([
                    'parent_id'  => $groupIds[$key],
                    'sort_order' => $childSort,
                    'module_id'  => $moduleId,
                    'is_active'  => 1,
                ]);
                $childSort++;
            }
        }

        // Retire old Masters → Project & Site folder.
        $this->db->table('menu_main')->groupStart()
            ->where('menu_key', 'grp_project_manage')
            ->orWhere('controller', 'projectManageFolder')
            ->groupEnd()
            ->update(['is_active' => 0, 'label' => 'Project & Site (retired)']);

        // Items renamed display for CSO parity when under Manage Item.
        $this->db->table('menu_main')->where('menu_key', 'items')->update(['label' => 'Item Master']);
        $this->db->table('menu_main')->where('menu_key', 'units')->update(['label' => 'Unit Master']);
        $this->db->table('menu_main')->where('menu_key', 'locations')->update(['label' => 'Sites']);
        $this->db->table('menu_main')->where('menu_key', 'projects')->update(['label' => 'Projects']);
        $this->ensureProjectModuleLeaves($moduleIds, $groupIds);
        $this->ensureSiteLocationsMenu(
            $moduleIds['sites'] ?? ($moduleIds['masters'] ?? 2),
            $groupIds['grp_sites'] ?? null
        );

        // Combined State Master (CSO) — ensure leaf + hide separate States / Districts menus.
        $this->ensureStateMasterMenu($moduleIds['masters'] ?? 2, $groupIds['grp_masters'] ?? null);
        $this->ensureBooksMenus($moduleIds, $groupIds);

        $this->note('Menu groups nested (Home / Profile / Masters / Projects / Sites / Inventory / Labor / Settings / Accounts)');
    }

    /** Inventory Reports folder + valuation/consumption/registers (upgrade-safe). */
    private function ensureInventoryReportMenus(): void
    {
        if (! $this->db->tableExists('menu_main') || ! $this->db->tableExists('menu_modules')) {
            return;
        }
        $invMod = $this->db->table('menu_modules')->where('code', 'inventory')->get()->getRow();
        $moduleId = $invMod ? (int) $invMod->id : 3;
        $inv = $this->db->table('menu_main')->where('menu_key', 'grp_inventory')->get()->getRow();
        if ($inv === null) {
            return;
        }
        $folder = $this->db->table('menu_main')->where('menu_key', 'grp_inv_reports')->get()->getRow();
        if ($folder === null) {
            $this->db->table('menu_main')->insert([
                'module_id'  => $moduleId,
                'menu_key'   => 'grp_inv_reports',
                'label'      => 'Inventory Reports',
                'controller' => 'inventoryReportsFolder',
                'icon'       => 'bi-file-earmark-bar-graph',
                'sort_order' => 120,
                'parent_id'  => (int) $inv->id,
                'is_active'  => 1,
            ]);
            $folderId = (int) $this->db->insertID();
            $this->note('Added menu Inventory Reports');
        } else {
            $folderId = (int) $folder->id;
            $this->db->table('menu_main')->where('id', $folderId)->update([
                'parent_id'  => (int) $inv->id,
                'label'      => 'Inventory Reports',
                'controller' => 'inventoryReportsFolder',
                'icon'       => 'bi-file-earmark-bar-graph',
                'sort_order' => 120,
                'is_active'  => 1,
            ]);
        }

        $leaves = [
            ['stockLedger', 'Stock Ledger', 'bi-journal-text', 121],
            ['stockValuation', 'Stock Valuation', 'bi-currency-rupee', 122],
            ['itemConsumption', 'Item Consumption', 'bi-box-arrow-up', 123],
            ['purchaseRegister', 'Purchase Register', 'bi-cart-check', 124],
            ['issueRegister', 'Issue Register', 'bi-box-seam', 125],
            ['stockInTransit', 'In-transit Stock', 'bi-truck', 126],
        ];
        $acl = new MenuAclService($this->db);
        foreach ($leaves as [$key, $label, $icon, $sort]) {
            $row = $this->db->table('menu_main')->where('menu_key', $key)->get()->getRow();
            if ($row === null) {
                $this->db->table('menu_main')->insert([
                    'module_id'  => $moduleId,
                    'menu_key'   => $key,
                    'label'      => $label,
                    'controller' => $key,
                    'icon'       => $icon,
                    'sort_order' => $sort,
                    'parent_id'  => $folderId,
                    'is_active'  => 1,
                ]);
                $newId = (int) $this->db->insertID();
                $acl->grantNewMenuToPacks($newId);
                $this->note('Added menu ' . $label);
            } else {
                $this->db->table('menu_main')->where('id', (int) $row->id)->update([
                    'parent_id'  => $folderId,
                    'label'      => $label,
                    'controller' => $key,
                    'icon'       => $icon,
                    'sort_order' => $sort,
                    'module_id'  => $moduleId,
                    'is_active'  => 1,
                ]);
            }
        }
        // Folder itself for packs that show groups
        $acl->grantNewMenuToPacks($folderId);
    }

    /**
     * Ensure Projects-module leaves exist (RERA check, unit book) and reparent Sites under grp_sites.
     *
     * @param array<string,int> $moduleIds
     * @param array<string,int> $groupIds
     */
    private function ensureProjectModuleLeaves(array $moduleIds, array $groupIds): void
    {
        if (! $this->db->tableExists('menu_main')) {
            return;
        }
        $projMod  = $moduleIds['projects'] ?? ($moduleIds['masters'] ?? 2);
        $sitesMod = $moduleIds['sites'] ?? ($moduleIds['masters'] ?? 2);
        $projParent = $groupIds['grp_projects'] ?? null;
        $sitesParent = $groupIds['grp_sites'] ?? null;

        $leaves = [
            ['projects', 'Projects', 'bi-building', $projMod, $projParent, 56],
            ['estimates', 'Estimates', 'bi-list-check', $projMod, $projParent, 57],
            ['reraProjectCheck', 'RERA Project Check', 'bi-clipboard-check', $projMod, $projParent, 58],
            ['projectUnits', 'Unit Allotment Book', 'bi-journal-bookmark', $projMod, $projParent, 59],
            ['projectExpense', 'Project Expense', 'bi-clipboard-data', $projMod, $projParent, 60],
            ['locations', 'Sites', 'bi-geo-alt', $sitesMod, $sitesParent, 61],
            ['siteLocations', 'Locations', 'bi-diagram-3', $sitesMod, $sitesParent, 62],
        ];
        foreach ($leaves as [$key, $label, $icon, $moduleId, $parentId, $sort]) {
            $row = $this->db->table('menu_main')->where('menu_key', $key)->get()->getRow();
            if ($row === null) {
                $row = $this->db->table('menu_main')->where('controller', $key)->get()->getRow();
            }
            if ($row === null) {
                $this->db->table('menu_main')->insert([
                    'module_id'  => $moduleId,
                    'menu_key'   => $key,
                    'label'      => $label,
                    'controller' => $key,
                    'icon'       => $icon,
                    'sort_order' => $sort,
                    'parent_id'  => $parentId,
                    'is_active'  => 1,
                ]);
                $this->note('Added menu ' . $label);
            } else {
                $this->db->table('menu_main')->where('id', (int) $row->id)->update([
                    'label'      => $label,
                    'controller' => $key,
                    'menu_key'   => $key,
                    'icon'       => $icon,
                    'parent_id'  => $parentId,
                    'sort_order' => $sort,
                    'is_active'  => 1,
                    'module_id'  => $moduleId,
                ]);
            }
        }
    }

    /**
     * Ensure inventory + accounts leaves for unified books (upgrade path).
     *
     * @param array<string,int> $moduleIds
     * @param array<string,int> $groupIds
     */
    private function ensureBooksMenus(array $moduleIds, array $groupIds): void
    {
        if (! $this->db->tableExists('menu_main')) {
            return;
        }
        $leaves = [
            ['truckReceive', 'Truck Receive', 'bi-truck', $moduleIds['inventory'] ?? 3, $groupIds['grp_inv_purchase'] ?? null, 91],
            ['materialSaleReturn', 'Sale Return', 'bi-arrow-return-right', $moduleIds['inventory'] ?? 3, $groupIds['grp_inv_sales'] ?? null, 112],
            ['stockJournal', 'Stock Journal', 'bi-arrow-repeat', $moduleIds['inventory'] ?? 3, $groupIds['grp_inv_stock_journal'] ?? null, 104],
            ['ledgers', 'Ledgers', 'bi-bookmark', $moduleIds['settings'] ?? 5, $groupIds['grp_accounts'] ?? null, 151],
            ['accountReceipt', 'Receipt', 'bi-box-arrow-in-down', $moduleIds['settings'] ?? 5, $groupIds['grp_accounts'] ?? null, 152],
            ['accountPayment', 'Payment', 'bi-box-arrow-up', $moduleIds['settings'] ?? 5, $groupIds['grp_accounts'] ?? null, 153],
            ['accountContra', 'Contra', 'bi-arrow-left-right', $moduleIds['settings'] ?? 5, $groupIds['grp_accounts'] ?? null, 154],
            ['accountJournal', 'Journal', 'bi-journal-text', $moduleIds['settings'] ?? 5, $groupIds['grp_accounts'] ?? null, 155],
            ['accountBulkReceipt', 'Bulk Receipt', 'bi-list-check', $moduleIds['settings'] ?? 5, $groupIds['grp_accounts'] ?? null, 156],
            ['accountBulkPayment', 'Bulk Payment', 'bi-list-ul', $moduleIds['settings'] ?? 5, $groupIds['grp_accounts'] ?? null, 157],
            ['accountDayBook', 'Day Book', 'bi-calendar3', $moduleIds['settings'] ?? 5, $groupIds['grp_accounts'] ?? null, 158],
            ['accountLedger', 'Account Ledger', 'bi-journal', $moduleIds['settings'] ?? 5, $groupIds['grp_accounts'] ?? null, 159],
            ['profitLoss', 'Profit & Loss', 'bi-graph-up', $moduleIds['settings'] ?? 5, $groupIds['grp_accounts'] ?? null, 160],
            ['balanceSheet', 'Balance Sheet', 'bi-pie-chart', $moduleIds['settings'] ?? 5, $groupIds['grp_accounts'] ?? null, 161],
            ['accountTrialBalance', 'Trial Balance', 'bi-bar-chart', $moduleIds['settings'] ?? 5, $groupIds['grp_accounts'] ?? null, 162],
            ['cashBankBook', 'Cash / Bank Book', 'bi-wallet2', $moduleIds['settings'] ?? 5, $groupIds['grp_accounts'] ?? null, 163],
            ['creditorsOutstanding', 'Creditors Outstanding', 'bi-people', $moduleIds['settings'] ?? 5, $groupIds['grp_accounts'] ?? null, 164],
            ['debtorsOutstanding', 'Debtors Outstanding', 'bi-person-check', $moduleIds['settings'] ?? 5, $groupIds['grp_accounts'] ?? null, 165],
            ['paymentRegister', 'Payment Register', 'bi-list-check', $moduleIds['settings'] ?? 5, $groupIds['grp_accounts'] ?? null, 166],
            ['receiptRegister', 'Receipt Register', 'bi-card-list', $moduleIds['settings'] ?? 5, $groupIds['grp_accounts'] ?? null, 167],
        ];
        foreach ($leaves as [$key, $label, $icon, $moduleId, $parentId, $sort]) {
            $row = $this->db->table('menu_main')->where('menu_key', $key)->get()->getRow();
            if ($row === null) {
                $this->db->table('menu_main')->insert([
                    'module_id'  => $moduleId,
                    'menu_key'   => $key,
                    'label'      => $label,
                    'controller' => $key,
                    'icon'       => $icon,
                    'sort_order' => $sort,
                    'parent_id'  => $parentId,
                    'is_active'  => 1,
                ]);
                $this->note('Added menu ' . $label);
            } else {
                $this->db->table('menu_main')->where('id', (int) $row->id)->update([
                    'label'      => $label,
                    'controller' => $key,
                    'icon'       => $icon,
                    'parent_id'  => $parentId,
                    'sort_order' => $sort,
                    'is_active'  => 1,
                ]);
            }
        }
    }

    /**
     * Ensure siteLocations leaf under Project & Site (floors / racks inside a site).
     */
    private function ensureSiteLocationsMenu(int $moduleId, ?int $parentId): void
    {
        if (! $this->db->tableExists('menu_main')) {
            return;
        }
        $row = $this->db->table('menu_main')->where('menu_key', 'siteLocations')->get()->getRow();
        if ($row === null) {
            $row = $this->db->table('menu_main')->where('controller', 'siteLocations')->get()->getRow();
        }
        if ($row === null) {
            $this->db->table('menu_main')->insert([
                'module_id'  => $moduleId,
                'menu_key'   => 'siteLocations',
                'label'      => 'Locations',
                'controller' => 'siteLocations',
                'icon'       => 'bi-diagram-3',
                'sort_order' => 24,
                'parent_id'  => $parentId,
                'is_active'  => 1,
            ]);
            $this->note('Added menu Locations (in-site)');
        } else {
            $this->db->table('menu_main')->where('id', (int) $row->id)->update([
                'label'      => 'Locations',
                'controller' => 'siteLocations',
                'menu_key'   => 'siteLocations',
                'icon'       => 'bi-diagram-3',
                'parent_id'  => $parentId,
                'sort_order' => 24,
                'is_active'  => 1,
                'module_id'  => $moduleId,
            ]);
        }
    }

    /**
     * Ensure stateMaster leaf under Masters; deactivate standalone states/districts menus.
     */
    private function ensureStateMasterMenu(int $moduleId, ?int $parentId): void
    {
        if (! $this->db->tableExists('menu_main')) {
            return;
        }
        $row = $this->db->table('menu_main')->where('menu_key', 'stateMaster')->get()->getRow();
        if ($row === null) {
            $row = $this->db->table('menu_main')->where('controller', 'stateMaster')->get()->getRow();
        }
        if ($row === null) {
            $this->db->table('menu_main')->insert([
                'module_id'  => $moduleId,
                'menu_key'   => 'stateMaster',
                'label'      => 'State Master',
                'controller' => 'stateMaster',
                'icon'       => 'bi-geo-alt',
                'sort_order' => 21,
                'parent_id'  => $parentId,
                'is_active'  => 1,
            ]);
            $this->note('Added menu State Master');
        } else {
            $this->db->table('menu_main')->where('id', (int) $row->id)->update([
                'label'      => 'State Master',
                'controller' => 'stateMaster',
                'menu_key'   => 'stateMaster',
                'icon'       => 'bi-geo-alt',
                'parent_id'  => $parentId,
                'sort_order' => 21,
                'is_active'  => 1,
                'module_id'  => $moduleId,
            ]);
        }

        // Hide separate States / Districts leaves (kept in DB for upgrade safety / old deep links).
        foreach (['states', 'districts'] as $oldKey) {
            $this->db->table('menu_main')->groupStart()
                ->where('menu_key', $oldKey)
                ->orWhere('controller', $oldKey)
                ->groupEnd()
                ->update(['is_active' => 0]);
        }
    }

    private function seedMenuRoleMaps(): void
    {
        if (! $this->db->tableExists('menu_role_groups') || ! $this->db->tableExists('menu_role_maps')) {
            return;
        }

        $groupId = 0;
        $row = $this->db->table('menu_role_groups')->where('role_code', 'ADMIN')->get()->getRow();
        if ($row) {
            $groupId = (int) $row->id;
        } else {
            $this->db->table('menu_role_groups')->insert([
                'role_code' => 'ADMIN',
                'name'      => 'Administrator',
            ]);
            $groupId = (int) $this->db->insertID();
            $this->note('Seeded menu_role_groups ADMIN');
        }

        $menus = $this->db->table('menu_main')->select('id')->where('is_active', 1)->get()->getResult();
        foreach ($menus as $menu) {
            $menuId = (int) $menu->id;
            $exists = $this->db->table('menu_role_maps')
                ->where(['role_group_id' => $groupId, 'menu_id' => $menuId])
                ->countAllResults();
            if ($exists > 0) {
                continue;
            }
            $this->db->table('menu_role_maps')->insert([
                'role_group_id' => $groupId,
                'menu_id'       => $menuId,
                'excess'        => 4,
            ]);
        }
        $this->note('Seeded menu_role_maps for ADMIN (excess 4)');

        // Backfill other role groups carefully (module defaults; folders/profile get at least view).
        (new RoleAclService($this->db))->ensureDefaults();
    }

    private function seedTransactionFormats(): void
    {
        if (! $this->db->tableExists('transaction_formats')) {
            return;
        }
        $formats = [
            ['type_code' => 'PO', 'prefix' => 'PO-', 'next_number' => 1, 'pad_length' => 4],
            ['type_code' => 'TR', 'prefix' => 'TR-', 'next_number' => 1, 'pad_length' => 4],
            ['type_code' => 'GRN', 'prefix' => 'GRN-', 'next_number' => 1, 'pad_length' => 4],
            ['type_code' => 'PR', 'prefix' => 'PR-', 'next_number' => 1, 'pad_length' => 4],
            ['type_code' => 'ST', 'prefix' => 'ST-', 'next_number' => 1, 'pad_length' => 4],
            ['type_code' => 'MI', 'prefix' => 'MI-', 'next_number' => 1, 'pad_length' => 4],
            ['type_code' => 'MR', 'prefix' => 'MR-', 'next_number' => 1, 'pad_length' => 4],
            ['type_code' => 'MS', 'prefix' => 'MS-', 'next_number' => 1, 'pad_length' => 4],
            ['type_code' => 'WO', 'prefix' => 'WO-', 'next_number' => 1, 'pad_length' => 4],
            ['type_code' => 'CP', 'prefix' => 'CP-', 'next_number' => 1, 'pad_length' => 4],
            ['type_code' => 'LW', 'prefix' => 'LW-', 'next_number' => 1, 'pad_length' => 4],
            ['type_code' => 'TL', 'prefix' => 'TL-', 'next_number' => 1, 'pad_length' => 4],
            ['type_code' => 'PV', 'prefix' => 'PV-', 'next_number' => 1, 'pad_length' => 4],
        ];
        foreach ($formats as $fmt) {
            $exists = $this->db->table('transaction_formats')->where('type_code', $fmt['type_code'])->countAllResults();
            if ($exists > 0) {
                continue;
            }
            $this->db->table('transaction_formats')->insert($fmt);
            $this->note('Seeded transaction format ' . $fmt['type_code']);
        }
    }

    private function seedAdminUser(): void
    {
        if (! $this->db->tableExists('users')) {
            return;
        }
        $email    = 'appathre@gmail.com';
        $legacy   = 'admin@construction.local';
        $password = 'Profit@123';
        $now      = date('Y-m-d H:i:s');
        $hash     = password_hash($password, PASSWORD_DEFAULT);

        // Rename legacy default admin email if present (one-time; set known password).
        $legacyRow = $this->db->table('users')->where('email', $legacy)->get()->getRow();
        if ($legacyRow !== null) {
            $taken = $this->db->table('users')->where('email', $email)->countAllResults();
            if ($taken === 0) {
                $this->db->table('users')->where('id', (int) $legacyRow->id)->update([
                    'email'         => $email,
                    'password_hash' => $hash,
                    'role'          => 'ADMIN',
                    'is_active'     => 1,
                    'updated_at'    => $now,
                ]);
                $this->note('Updated admin to ' . $email . ' (password reset for migrate)');
            }

            return;
        }

        $exists = $this->db->table('users')->where('email', $email)->countAllResults();
        if ($exists > 0) {
            // Ensure this account is an active ADMIN (do not reset password on every patch).
            $this->db->table('users')->where('email', $email)->update([
                'role'       => 'ADMIN',
                'is_active'  => 1,
                'updated_at' => $now,
            ]);

            return;
        }

        // No default admin yet — create for fresh hosting installs.
        $this->db->table('users')->insert([
            'name'          => 'Administrator',
            'email'         => $email,
            'password_hash' => $hash,
            'role'          => 'ADMIN',
            'is_active'     => 1,
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);
        $this->note('Seeded admin user ' . $email . ' / Profit@123');
    }

    private function seedCentralHubLocation(): void
    {
        if (! $this->db->tableExists('locations')) {
            return;
        }
        $exists = $this->db->table('locations')->where('is_central', 1)->countAllResults();
        if ($exists > 0) {
            return;
        }
        $now = date('Y-m-d H:i:s');
        $this->db->table('locations')->insert([
            'name'       => 'Central Hub',
            'is_central' => 1,
            'project_id' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->note('Seeded Central Hub location');
    }

    private function migrateMenuAclPacks(): void
    {
        $acl = new MenuAclService($this->db);
        $acl->migrateAndSeed();
        $this->note('Migrated menu ACL packs (user maps + auto-alloc)');
    }

    /** Role Groups / User Menu Access / Widgets / My layout under Settings; hide legacy roles leaf. */
    private function seedAclMenus(): void
    {
        if (! $this->db->tableExists('menu_main') || ! $this->db->tableExists('menu_modules')) {
            return;
        }
        $settings = $this->db->table('menu_modules')->where('code', 'settings')->get()->getRow();
        $moduleId = $settings ? (int) $settings->id : 5;
        $parent   = $this->db->table('menu_main')->where('menu_key', 'grp_settings')->get()->getRow();
        $parentId = $parent ? (int) $parent->id : null;

        $leaves = [
            ['roleGroups', 'Role Menu Groups', 'bi-shield-lock'],
            ['userMenuAccess', 'User Menu Access', 'bi-person-check'],
            ['widgets', 'Dashboard widgets', 'bi-layout-wtf'],
            ['myDashboardLayout', 'My dashboard layout', 'bi-grid-1x2'],
        ];
        $maxSort = (int) ($this->db->table('menu_main')->selectMax('sort_order')->get()->getRow()->sort_order ?? 100);
        foreach ($leaves as [$key, $label, $icon]) {
            $exists = $this->db->table('menu_main')->groupStart()
                ->where('menu_key', $key)
                ->orWhere('controller', $key)
                ->groupEnd()
                ->countAllResults();
            if ($exists > 0) {
                $this->db->table('menu_main')->groupStart()
                    ->where('menu_key', $key)
                    ->orWhere('controller', $key)
                    ->groupEnd()
                    ->update(['is_active' => 1, 'label' => $label, 'icon' => $icon]);
                continue;
            }
            $maxSort += 10;
            $this->db->table('menu_main')->insert([
                'module_id'  => $moduleId,
                'menu_key'   => $key,
                'label'      => $label,
                'controller' => $key,
                'icon'       => $icon,
                'sort_order' => $maxSort,
                'parent_id'  => $parentId,
                'is_active'  => 1,
            ]);
            $newId = (int) $this->db->insertID();
            (new MenuAclService($this->db))->grantNewMenuToPacks($newId);
            $this->note('Seeded menu ' . $key);
        }

        // Legacy Roles matrix → inactive (bookmarks redirect to roleGroups).
        $this->db->table('menu_main')->groupStart()
            ->where('menu_key', 'roles')
            ->orWhere('controller', 'roles')
            ->groupEnd()
            ->update(['is_active' => 0]);

        // Profile group also gets myDashboardLayout if missing under profile.
        $profile = $this->db->table('menu_main')->where('menu_key', 'grp_profile')->get()->getRow();
        if ($profile) {
            $layout = $this->db->table('menu_main')->where('controller', 'myDashboardLayout')->get()->getRow();
            if ($layout && (int) ($layout->parent_id ?? 0) === (int) ($parentId ?? 0)) {
                // keep under settings as seeded
            }
        }

        (new MenuAclService($this->db))->ensureAdminPackFullAccess();
    }

    private function seedDashWidgets(): void
    {
        $svc = new DashWidgetService($this->db);
        $n   = $svc->seedCatalog();
        if ($n > 0) {
            $this->note('Seeded / synced ' . $n . ' dashboard widget(s)');
        }
    }
}