<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Forge;

/**
 * Idempotent schema for labour khata, daily wages, payment entries, approval, contractor link.
 */
class LaborSchemaService
{
    private BaseConnection $db;
    private Forge $forge;

    /** @var list<string> */
    private array $notes = [];

    public function __construct(?BaseConnection $db = null)
    {
        $this->db    = $db ?? db_connect();
        $this->forge = \Config\Database::forge($this->db);
    }

    /** @return list<string> */
    public function notes(): array
    {
        return $this->notes;
    }

    public function install(): void
    {
        $this->widenProgressLogs();
        $this->ensureApprovalOnProgress();
        $this->ensureLabourers();
        $this->ensureLabourerPayBasis();
        $this->ensureAttendance();
        $this->ensureApprovalOnAttendance();
        $this->ensureWagePayments();
        $this->ensurePaymentEntries();
        $this->ensureTemporaryLabourPays();
        $this->ensureUserContractorLink();
        $this->ensureProjectIndexes();
        $this->seedFormats();
        $this->seedWageExpenseLedger();
    }

    private function note(string $msg): void
    {
        $this->notes[] = $msg;
    }

    private function addCol(string $table, string $col, array $def): void
    {
        if (! $this->db->tableExists($table) || $this->db->fieldExists($col, $table)) {
            return;
        }
        $this->forge->addColumn($table, [$col => $def]);
        $this->note("Added {$table}.{$col}");
    }

    private function widenProgressLogs(): void
    {
        if (! $this->db->tableExists('work_progress_logs')) {
            return;
        }
        $this->addCol('work_progress_logs', 'unit_code', ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true, 'after' => 'qty_completed']);
        $this->addCol('work_progress_logs', 'rate', ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0, 'after' => 'unit_code']);
        $this->addCol('work_progress_logs', 'amount', ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0, 'after' => 'rate']);
        $this->addCol('work_progress_logs', 'work_desc', ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'after' => 'amount']);
        $this->addCol('work_progress_logs', 'location_id', ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true, 'after' => 'work_desc']);
        $this->addCol('work_progress_logs', 'project_id', ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true, 'after' => 'work_order_id']);
        $this->addCol('work_progress_logs', 'contractor_id', ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true, 'after' => 'project_id']);
        try {
            $this->db->query(
                'UPDATE work_progress_logs l
                 INNER JOIN contractor_work_orders w ON w.id = l.work_order_id
                 SET l.project_id = IFNULL(l.project_id, w.project_id),
                     l.contractor_id = IFNULL(l.contractor_id, w.contractor_id),
                     l.unit_code = IFNULL(NULLIF(l.unit_code, \'\'), w.unit),
                     l.rate = IF(l.rate = 0 OR l.rate IS NULL, w.rate, l.rate),
                     l.amount = IF(l.amount = 0 OR l.amount IS NULL, ROUND(l.qty_completed * IF(l.rate > 0, l.rate, w.rate), 2), l.amount)
                 WHERE l.project_id IS NULL OR l.contractor_id IS NULL OR l.amount = 0'
            );
        } catch (\Throwable) {
        }
    }

    private function ensureApprovalOnProgress(): void
    {
        if (! $this->db->tableExists('work_progress_logs')) {
            return;
        }
        $this->addCol('work_progress_logs', 'approval_status', ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'APPROVED', 'null' => false]);
        $this->addCol('work_progress_logs', 'approved_by', ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true]);
        $this->addCol('work_progress_logs', 'approved_at', ['type' => 'DATETIME', 'null' => true]);
        $this->addCol('work_progress_logs', 'reject_reason', ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true]);
        $this->addCol('work_progress_logs', 'no_work', ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0]);
        $this->addCol('work_progress_logs', 'period_key', ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true]);
        $this->addCol('work_progress_logs', 'created_by', ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true]);
        try {
            $this->db->table('work_progress_logs')
                ->where('approval_status', null)
                ->orWhere('approval_status', '')
                ->update(['approval_status' => 'APPROVED', 'no_work' => 0]);
        } catch (\Throwable) {
        }
        // Ensure legacy rows without status stay approved
        try {
            $this->db->query("UPDATE work_progress_logs SET approval_status = 'APPROVED' WHERE approval_status IS NULL OR approval_status = ''");
        } catch (\Throwable) {
        }
    }

    private function ensureLabourers(): void
    {
        if ($this->db->tableExists('labourers')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 160],
            'phone' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'trade' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'day_rate' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'pay_basis' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'wage'],
            'project_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'ledger_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('name');
        $this->forge->createTable('labourers', true);
        $this->note('Created table labourers');
    }

    private function ensureLabourerPayBasis(): void
    {
        $this->addCol('labourers', 'pay_basis', ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'wage', 'null' => false]);
        try {
            $this->db->query("UPDATE labourers SET pay_basis = 'wage' WHERE pay_basis IS NULL OR pay_basis = ''");
        } catch (\Throwable) {
        }
    }

    private function ensureAttendance(): void
    {
        if ($this->db->tableExists('labour_attendance')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'labourer_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'project_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'location_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'attend_date' => ['type' => 'DATE'],
            'present' => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'Y'],
            'ot_hours' => ['type' => 'DECIMAL', 'constraint' => '6,2', 'default' => 0],
            'day_rate' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'amount' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'work_note' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'wage_payment_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'approval_status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'APPROVED'],
            'approved_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'approved_at' => ['type' => 'DATETIME', 'null' => true],
            'reject_reason' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'period_key' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['attend_date', 'project_id']);
        $this->forge->addUniqueKey(['labourer_id', 'attend_date', 'project_id']);
        $this->forge->createTable('labour_attendance', true);
        $this->note('Created table labour_attendance');
    }

    private function ensureApprovalOnAttendance(): void
    {
        if (! $this->db->tableExists('labour_attendance')) {
            return;
        }
        $this->addCol('labour_attendance', 'approval_status', ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'APPROVED', 'null' => false]);
        $this->addCol('labour_attendance', 'approved_by', ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true]);
        $this->addCol('labour_attendance', 'approved_at', ['type' => 'DATETIME', 'null' => true]);
        $this->addCol('labour_attendance', 'reject_reason', ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true]);
        $this->addCol('labour_attendance', 'period_key', ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true]);
        try {
            $this->db->query("UPDATE labour_attendance SET approval_status = 'APPROVED' WHERE approval_status IS NULL OR approval_status = ''");
        } catch (\Throwable) {
        }
    }

    private function ensureWagePayments(): void
    {
        if (! $this->db->tableExists('labour_wage_payments')) {
            $this->forge->addField([
                'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'pay_no' => ['type' => 'VARCHAR', 'constraint' => 40],
                'project_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'period_from' => ['type' => 'DATE'],
                'period_to' => ['type' => 'DATE'],
                'pay_date' => ['type' => 'DATE'],
                'total_amount' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
                'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'DRAFT'],
                'cash_ledger_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'acc_voucher_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'narration' => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'created_at' => ['type' => 'DATETIME', 'null' => true],
                'updated_at' => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('pay_no');
            $this->forge->addKey('project_id');
            $this->forge->createTable('labour_wage_payments', true);
            $this->note('Created table labour_wage_payments');
        }
        if (! $this->db->tableExists('labour_wage_payment_lines')) {
            $this->forge->addField([
                'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'payment_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'labourer_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'days' => ['type' => 'DECIMAL', 'constraint' => '8,2', 'default' => 0],
                'day_rate' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
                'amount' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('payment_id');
            $this->forge->createTable('labour_wage_payment_lines', true);
            $this->note('Created table labour_wage_payment_lines');
        }
    }

    private function ensurePaymentEntries(): void
    {
        if ($this->db->tableExists('labour_payment_entries')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'pay_date' => ['type' => 'DATE'],
            'amount' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'mode' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'cash'],
            'cash_ledger_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'party_ledger_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'source_type' => ['type' => 'VARCHAR', 'constraint' => 10],
            'source_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'acc_voucher_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'narration' => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['source_type', 'source_id']);
        $this->forge->createTable('labour_payment_entries', true);
        $this->note('Created table labour_payment_entries');
    }

    private function ensureTemporaryLabourPays(): void
    {
        if ($this->db->tableExists('temporary_labour_pays')) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'pay_no' => ['type' => 'VARCHAR', 'constraint' => 40],
            'pay_date' => ['type' => 'DATE'],
            'project_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'person_name' => ['type' => 'VARCHAR', 'constraint' => 120],
            'work_note' => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'amount' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'cash_ledger_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'acc_voucher_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'POSTED'],
            'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('pay_no');
        $this->forge->addKey('pay_date');
        $this->forge->addKey('project_id');
        $this->forge->createTable('temporary_labour_pays', true);
        $this->note('Created table temporary_labour_pays');
    }

    /** project_id filters on labor lists / project expense. */
    private function ensureProjectIndexes(): void
    {
        $map = [
            'work_progress_logs'    => 'idx_wpl_project',
            'temporary_labour_pays' => 'idx_tl_project',
            'labour_wage_payments'  => 'idx_lwp_project',
        ];
        foreach ($map as $table => $keyName) {
            if (! $this->db->tableExists($table) || ! $this->db->fieldExists('project_id', $table)) {
                continue;
            }
            $hasNamed = $this->db->query(
                'SHOW INDEX FROM `' . $table . '` WHERE Key_name = ' . $this->db->escape($keyName)
            )->getNumRows();
            if ($hasNamed > 0) {
                continue;
            }
            $hasLeading = $this->db->query(
                "SHOW INDEX FROM `{$table}` WHERE Column_name = 'project_id' AND Seq_in_index = 1"
            )->getNumRows();
            if ($hasLeading > 0) {
                continue;
            }
            $this->db->query("ALTER TABLE `{$table}` ADD INDEX `{$keyName}` (project_id)");
            $this->note("Added {$table}.{$keyName}");
        }
    }

    private function ensureUserContractorLink(): void
    {
        if (! $this->db->tableExists('users')) {
            return;
        }
        $this->addCol('users', 'contractor_id', ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true]);
        // Widen role ENUM to include CONTRACTOR
        try {
            $this->db->query(
                "ALTER TABLE users MODIFY COLUMN role ENUM('ADMIN','STOREKEEPER','SITE_ENGINEER','ACCOUNTANT','APPROVER','CONTRACTOR') NOT NULL DEFAULT 'STOREKEEPER'"
            );
            $this->note('Widened users.role ENUM with CONTRACTOR');
        } catch (\Throwable $e) {
            $this->note('users.role ENUM widen skipped: ' . $e->getMessage());
        }
    }

    private function seedFormats(): void
    {
        if (! $this->db->tableExists('transaction_formats')) {
            return;
        }
        foreach ([
            ['type_code' => 'LW', 'prefix' => 'LW-', 'next_number' => 1, 'pad_length' => 4],
            ['type_code' => 'TL', 'prefix' => 'TL-', 'next_number' => 1, 'pad_length' => 4],
        ] as $fmt) {
            if ($this->db->table('transaction_formats')->where('type_code', $fmt['type_code'])->countAllResults() > 0) {
                continue;
            }
            $this->db->table('transaction_formats')->insert($fmt);
            $this->note('Seeded transaction format ' . $fmt['type_code']);
        }
    }

    private function seedWageExpenseLedger(): void
    {
        if (! $this->db->tableExists('ledgers')) {
            return;
        }
        if ($this->db->table('ledgers')->where('code', 'WAGE')->countAllResults() > 0) {
            return;
        }
        $now = date('Y-m-d H:i:s');
        $this->db->table('ledgers')->insert([
            'code'       => 'WAGE',
            'name'       => 'Labour Wages',
            'group_name' => 'Expenses',
            'nature'     => 'expense',
            'is_system'  => 1,
            'is_active'  => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->note('Seeded ledger WAGE');
    }
}
