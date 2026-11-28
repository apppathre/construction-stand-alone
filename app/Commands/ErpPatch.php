<?php

namespace App\Commands;

use App\Services\ProjectInstallTables;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Re-runs the idempotent installer so an existing database receives new columns / seeds.
 */
class ErpPatch extends BaseCommand
{
    protected $group       = 'ERP';
    protected $name        = 'erp:patch';
    protected $description = 'Apply idempotent schema patches (missing tables, columns, seeds).';

    public function run(array $params)
    {
        $result = (new ProjectInstallTables())->installAll();
        if ($result['changes'] === []) {
            CLI::write('Already up to date.', 'green');

            return;
        }
        foreach ($result['changes'] as $line) {
            CLI::write(' - ' . $line);
        }
        CLI::write('Done.', 'green');
    }
}
