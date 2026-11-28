<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class InstallFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $segment = service('uri')->getSegment(1) ?: '';
        if ($segment === 'install') {
            return;
        }

        try {
            $db = db_connect();
            if ($db->tableExists('users')) {
                $hasAdmin = $db->table('users')
                    ->where('role', 'ADMIN')
                    ->where('is_active', 1)
                    ->countAllResults() > 0;
                if ($hasAdmin) {
                    $this->patchOnce($db);

                    return;
                }
            }
        } catch (\Throwable) {
        }

        return redirect()->to(site_url('install'));
    }

    /**
     * Databases installed before the business layer lack some columns; apply the idempotent patch once.
     */
    private function patchOnce($db): void
    {
        try {
            if (cache('erp_schema_patch_v2')) {
                return;
            }
            if (! $db->fieldExists('unit_code', 'stock_movements')) {
                (new \App\Services\ProjectInstallTables($db))->installAll();
            }
            cache()->save('erp_schema_patch_v2', 1, 86400);
        } catch (\Throwable $e) {
            log_message('error', 'Schema patch failed: ' . $e->getMessage());
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}