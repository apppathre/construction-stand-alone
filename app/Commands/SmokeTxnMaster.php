<?php

namespace App\Commands;

use App\Services\NumberSeriesService;
use App\Services\TransactionMasterService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

class SmokeTxnMaster extends BaseCommand
{
    protected $group       = 'ERP';
    protected $name        = 'erp:smoke-txn';
    protected $description = 'Smoke-check FY + Transaction Master numbering';

    public function run(array $params)
    {
        $db = Database::connect();
        CLI::write('FY rows: ' . $db->table('financial_years')->countAllResults());
        CLI::write('TM rows: ' . $db->table('transaction_master')->countAllResults());
        $n = (new TransactionMasterService($db))->seedMissing();
        CLI::write('Seed missing added: ' . $n);
        CLI::write('TM rows now: ' . $db->table('transaction_master')->countAllResults());
        try {
            $svc = new NumberSeriesService($db);
            CLI::write('PO: ' . $svc->nextNumber('PO'));
            CLI::write('GRN: ' . $svc->nextNumber('GRN'));
            CLI::write('PE: ' . $svc->nextNumber('PE'));
            CLI::write('RV: ' . $svc->nextNumber('RV'));
            CLI::write('OK', 'green');
        } catch (\Throwable $e) {
            CLI::error($e->getMessage());
        }
    }
}
