<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Forge;

/**
 * Idempotent FY + Transaction Master tables and default year seed.
 */
class FinancialYearSchemaService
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
        $this->ensureFinancialYearsTable();
        $this->ensureTransactionMasterTable();
        $this->ensurePeriodCountersTable();
        $this->ensureAccVoucherFormatColumns();
        $this->ensurePurchaseEntryTables();
        $this->ensureTruckReceiveTables();
        $this->seedCurrentIndianFy();
        $added = (new TransactionMasterService($this->db))->seedMissing();
        if ($added > 0) {
            $this->note('Seeded ' . $added . ' transaction_master series for active FY');
        }
    }

    private function note(string $msg): void
    {
        $this->notes[] = $msg;
    }

    private function ensureFinancialYearsTable(): void
    {
        if ($this->db->tableExists('financial_years')) {
            return;
        }
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'name'       => ['type' => 'VARCHAR', 'constraint' => 40],
            'start_date' => ['type' => 'DATE'],
            'end_date'   => ['type' => 'DATE'],
            'is_active'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('financial_years', true);
        $this->note('Created table financial_years');
    }

    private function ensureTransactionMasterTable(): void
    {
        if ($this->db->tableExists('transaction_master')) {
            return;
        }
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'fy_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'type_code'   => ['type' => 'VARCHAR', 'constraint' => 10],
            'title'       => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'prefix'      => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => ''],
            'suffix'      => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => ''],
            'pad_width'   => ['type' => 'TINYINT', 'constraint' => 2, 'default' => 4],
            'num_starter' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 1],
            'renewal'     => ['type' => 'TINYINT', 'constraint' => 2, 'default' => 1],
            'format_tpl'  => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'is_active'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
            'updated_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['fy_id', 'type_code']);
        $this->forge->addKey('type_code');
        $this->forge->createTable('transaction_master', true);
        $this->note('Created table transaction_master');
    }

    private function ensurePeriodCountersTable(): void
    {
        if ($this->db->tableExists('transaction_period_counters')) {
            return;
        }
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'format_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'period_key' => ['type' => 'VARCHAR', 'constraint' => 32],
            'last_inc'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['format_id', 'period_key']);
        $this->forge->createTable('transaction_period_counters', true);
        $this->note('Created table transaction_period_counters');
    }

    private function ensureAccVoucherFormatColumns(): void
    {
        if (! $this->db->tableExists('acc_vouchers')) {
            return;
        }
        if (! $this->db->fieldExists('format_id', 'acc_vouchers')) {
            $this->forge->addColumn('acc_vouchers', [
                'format_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            ]);
            $this->note('Added acc_vouchers.format_id');
        }
        if (! $this->db->fieldExists('tnx_inc', 'acc_vouchers')) {
            $this->forge->addColumn('acc_vouchers', [
                'tnx_inc' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            ]);
            $this->note('Added acc_vouchers.tnx_inc');
        }
    }

    private function ensurePurchaseEntryTables(): void
    {
        if (! $this->db->tableExists('purchase_entries')) {
            $this->forge->addField([
                'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'pe_number'       => ['type' => 'VARCHAR', 'constraint' => 40],
                'pe_date'         => ['type' => 'DATE'],
                'vendor_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'grn_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'vendor_bill_no'  => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
                'vendor_bill_date'=> ['type' => 'DATE', 'null' => true],
                'status'          => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'DRAFT'],
                'total_amount'    => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
                'narration'       => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'format_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'tnx_inc'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'acc_voucher_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'created_by'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'created_at'      => ['type' => 'DATETIME', 'null' => true],
                'updated_at'      => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('pe_number');
            $this->forge->addKey('vendor_id');
            $this->forge->addKey('grn_id');
            $this->forge->createTable('purchase_entries', true);
            $this->note('Created table purchase_entries');
        }
        if (! $this->db->tableExists('purchase_entry_items')) {
            $this->forge->addField([
                'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'pe_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'grn_item_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'item_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'unit_code'     => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Nos'],
                'qty'           => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => 0],
                'rate'          => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
                'amount'        => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
                'narration'     => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('pe_id');
            $this->forge->addKey('grn_item_id');
            $this->forge->createTable('purchase_entry_items', true);
            $this->note('Created table purchase_entry_items');
        }
    }

    private function ensureTruckReceiveTables(): void
    {
        if (! $this->db->tableExists('truck_receives')) {
            $this->forge->addField([
                'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'tr_number'   => ['type' => 'VARCHAR', 'constraint' => 40],
                'tr_date'     => ['type' => 'DATE'],
                'vendor_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'location_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'vehicle_no'  => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
                'arrived_at'  => ['type' => 'DATETIME', 'null' => true],
                'left_at'     => ['type' => 'DATETIME', 'null' => true],
                'challan_no'  => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
                'status'      => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'DRAFT'],
                'grn_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'narration'   => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'format_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'tnx_inc'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'created_by'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'created_at'  => ['type' => 'DATETIME', 'null' => true],
                'updated_at'  => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('tr_number');
            $this->forge->addKey('vendor_id');
            $this->forge->addKey('location_id');
            $this->forge->addKey('grn_id');
            $this->forge->createTable('truck_receives', true);
            $this->note('Created table truck_receives');
        }
        if (! $this->db->tableExists('truck_receive_items')) {
            $this->forge->addField([
                'id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'tr_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'item_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'unit_code' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Nos'],
                'qty'       => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => 0],
                'rate'      => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('tr_id');
            $this->forge->addKey('item_id');
            $this->forge->createTable('truck_receive_items', true);
            $this->note('Created table truck_receive_items');
        }
    }

    private function seedCurrentIndianFy(): void
    {
        if (! $this->db->tableExists('financial_years')) {
            return;
        }
        if ($this->db->table('financial_years')->countAllResults() > 0) {
            return;
        }
        $y = (int) date('Y');
        $m = (int) date('n');
        // Indian FY: Apr–Mar
        if ($m >= 4) {
            $startY = $y;
            $endY   = $y + 1;
        } else {
            $startY = $y - 1;
            $endY   = $y;
        }
        $name = $startY . '-' . substr((string) $endY, -2);
        $now  = date('Y-m-d H:i:s');
        $this->db->table('financial_years')->insert([
            'name'       => $name,
            'start_date' => sprintf('%04d-04-01', $startY),
            'end_date'   => sprintf('%04d-03-31', $endY),
            'is_active'  => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->note('Seeded financial year ' . $name);
    }
}
