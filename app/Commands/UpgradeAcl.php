<?php

namespace App\Commands;

use App\Services\ProjectInstallTables;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class UpgradeAcl extends BaseCommand
{
    protected $group       = 'Construction';
    protected $name        = 'construction:upgrade-acl';
    protected $description = 'Run ProjectInstallTables (menus, ACL packs, dash widgets).';

    public function run(array $params)
    {
        $result = (new ProjectInstallTables())->installAll();
        CLI::write('Applied ' . count($result['changes']) . ' change(s).', 'green');
        foreach (array_slice($result['changes'], -40) as $line) {
            CLI::write(' - ' . $line);
        }
    }
}
