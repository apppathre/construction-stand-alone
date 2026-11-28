<?php

namespace App\Controllers;

use App\Services\CatalogSeedService;
use Config\ConstructionCatalog;

/**
 * Opt-in Seed Catalog — pick packs / items carefully; nothing is default-selected.
 */
class CatalogSeedController extends BaseController
{
    public function index()
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }

        $svc  = new CatalogSeedService(db_connect());
        $pack = trim((string) ($this->request->getGet('pack') ?: 'all'));
        if ($pack !== 'all' && ! isset(ConstructionCatalog::packs()[$pack])) {
            $pack = 'all';
        }

        $summary = $svc->summary();
        $rows    = $svc->preview($pack === 'all' ? null : $pack);

        return $this->page('masters/catalog_seed', [
            'title'    => 'Seed Catalog',
            'subtitle' => 'Choose packs and tick items to add — nothing is selected by default. Export a checked list before you commit.',
            'icon'     => 'bi-cloud-download',
            'packs'    => ConstructionCatalog::packs(),
            'pack'     => $pack,
            'summary'  => $summary,
            'rows'     => $rows,
            'canWrite' => $this->can(self::ACL_WRITE),
        ]);
    }

    public function apply()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }

        $skus = $this->request->getPost('skus');
        if (! is_array($skus)) {
            $skus = [];
        }
        // Hard cap — prevent accidental bulk dump without review.
        if (count($skus) > 200) {
            return $this->jsonFail('Too many items in one go. Select up to 200 carefully, or add pack by pack.', 422);
        }

        $result = (new CatalogSeedService(db_connect()))->addSelected($skus);
        if (! ($result['ok'] ?? false) && ($result['added'] ?? 0) < 1) {
            return $this->jsonFail($result['message'] ?? 'Nothing added.', 422, $result);
        }

        return $this->jsonOk($result);
    }

    public function export()
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }

        $skus = $this->request->getPost('skus') ?? $this->request->getGet('skus');
        if (! is_array($skus)) {
            $raw = (string) ($this->request->getGet('skus') ?: '');
            $skus = $raw !== '' ? preg_split('/[\s,]+/', $raw) : [];
        }
        $pack = trim((string) ($this->request->getPost('pack') ?? $this->request->getGet('pack') ?? ''));
        if ($pack === 'all') {
            $pack = '';
        }

        // Prefer checked rows. Pack-only export is allowed as a review list (not an add).
        if ($skus === [] && $pack === '') {
            return $this->response->setStatusCode(422)->setBody('Tick items to export, or open a pack first.');
        }

        $csv  = (new CatalogSeedService(db_connect()))->exportCsv(
            is_array($skus) ? $skus : [],
            ($skus === [] && $pack !== '') ? $pack : null
        );
        $name = 'catalog-' . ($pack !== '' ? $pack : 'selected') . '-' . date('Ymd-His') . '.csv';

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $name . '"')
            ->setBody($csv);
    }
}
