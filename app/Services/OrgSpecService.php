<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\OrgSpecs;

/**
 * Org-level business constants (TMS StoreSpecService pattern for single-org construction).
 * Values live in app_settings; missing keys fall back to Config\OrgSpecs defaults.
 */
class OrgSpecService
{
    private BaseConnection $db;

    /** @var array<string,string>|null */
    private ?array $cache = null;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /** @return array<string,mixed> */
    public function catalog(): array
    {
        return OrgSpecs::catalog();
    }

    /** @return array<string,string> */
    public function all(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $defaults = [];
        foreach ($this->catalog()['defaults'] as $k => $v) {
            $defaults[$k] = is_bool($v) ? ($v ? '1' : '0') : (string) $v;
        }

        $stored = [];
        if ($this->db->tableExists('app_settings')) {
            foreach ($this->db->table('app_settings')->get()->getResult() as $row) {
                $stored[(string) $row->setting_key] = (string) ($row->setting_value ?? '');
            }
        }

        $this->cache = array_merge($defaults, $stored);

        return $this->cache;
    }

    public function get(string $key, ?string $default = null): string
    {
        $all = $this->all();
        if (array_key_exists($key, $all)) {
            return $all[$key];
        }

        return $default ?? '';
    }

    public function bool(string $key, bool $default = false): bool
    {
        $v = $this->get($key, $default ? '1' : '0');

        return $v === '1' || $v === 'true' || $v === 'yes';
    }

    public function float(string $key, float $default = 0.0): float
    {
        $v = $this->get($key, (string) $default);

        return is_numeric($v) ? (float) $v : $default;
    }

    /**
     * Ensure every catalog default exists in app_settings (idempotent).
     */
    public function ensureDefaults(): int
    {
        if (! $this->db->tableExists('app_settings')) {
            return 0;
        }
        $added = 0;
        foreach ($this->catalog()['defaults'] as $key => $value) {
            if ($this->db->table('app_settings')->where('setting_key', $key)->countAllResults() > 0) {
                continue;
            }
            $this->db->table('app_settings')->insert([
                'setting_key'   => $key,
                'setting_value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value,
            ]);
            $added++;
        }
        $this->cache = null;

        return $added;
    }

    /**
     * Save one settings section (only its keys). Logo handled separately by controller.
     *
     * @param  array<string,mixed>  $input
     * @return array{ok:bool,message?:string}
     */
    public function saveSection(string $section, array $input): array
    {
        $catalog  = $this->catalog();
        $sectionCfg = $catalog['sections'][$section] ?? null;
        if (! is_array($sectionCfg)) {
            return ['ok' => false, 'message' => 'Unknown settings section.'];
        }

        $types  = $sectionCfg['types'] ?? [];
        $keys   = $sectionCfg['keys'] ?? [];
        $enums  = $catalog['enums'] ?? [];
        $values = [];

        foreach ($keys as $key) {
            $type = (string) ($types[$key] ?? 'text');
            if (str_starts_with($type, 'enum:')) {
                $enumKey = substr($type, 5);
                $allowed = array_keys($enums[$enumKey] ?? []);
                $raw     = trim((string) ($input[$key] ?? ''));
                if ($raw === '' || ! in_array($raw, $allowed, true)) {
                    return ['ok' => false, 'message' => 'Invalid value for ' . $key . '.'];
                }
                $values[$key] = $raw;
                continue;
            }
            if ($type === 'bool') {
                $values[$key] = (! empty($input[$key]) && (string) $input[$key] !== '0') ? '1' : '0';
                continue;
            }
            if ($type === 'percent') {
                $n = (float) ($input[$key] ?? 0);
                if ($n < 0 || $n > 100) {
                    return ['ok' => false, 'message' => 'Percent must be 0–100.'];
                }
                $values[$key] = (string) $n;
                continue;
            }
            if ($type === 'state' || $type === 'district') {
                $raw = trim((string) ($input[$key] ?? ''));
                $values[$key] = $raw === '' ? '' : (string) max(0, (int) $raw);
                continue;
            }
            if ($type === 'textarea' || $type === 'text') {
                $values[$key] = trim((string) ($input[$key] ?? ''));
                if ($key === 'org_name' && $values[$key] === '') {
                    return ['ok' => false, 'message' => 'Organisation name is required.'];
                }
                continue;
            }
            $values[$key] = trim((string) ($input[$key] ?? ''));
        }

        if ($section === 'attachments') {
            $check = $this->validateAttachmentValues($values);
            if (! ($check['ok'] ?? false)) {
                return $check;
            }
            $values = $check['values'];
        }

        foreach ($values as $key => $value) {
            $this->put($key, $value);
        }
        $this->cache = null;

        return ['ok' => true, 'message' => 'Settings saved.'];
    }

    /**
     * Boot object for attach.js / apiUpload (matches server caps).
     *
     * @return array<string,mixed>
     */
    public function attachOpts(): array
    {
        $maxPdfMb     = max(1, min(100, (int) round($this->float('attach_max_pdf_mb', 60))));
        $maxImageMb   = max(1, min(25, (int) round($this->float('attach_max_image_mb', 10))));
        $imageTargetKb = max(50, min(5000, (int) round($this->float('attach_image_target_kb', 200))));
        $imageMaxPx   = max(480, min(6000, (int) round($this->float('attach_image_max_px', 1920))));
        $pdfTargetMb  = max(1, min(100, (int) round($this->float('attach_pdf_target_mb', 8))));
        $pdfQuality   = max(40, min(95, (int) round($this->float('attach_pdf_jpeg_quality', 72))));

        return [
            'maxPdfMb'           => $maxPdfMb,
            'maxPdfBytes'        => $maxPdfMb * 1024 * 1024,
            'maxImageMb'         => $maxImageMb,
            'maxImageBytes'      => $maxImageMb * 1024 * 1024,
            'imageTargetKb'      => $imageTargetKb,
            'imageTargetBytes'   => $imageTargetKb * 1024,
            'imageMaxPx'         => $imageMaxPx,
            'autoCompressImage'  => $this->bool('attach_auto_compress_image', true),
            'autoReducePdf'      => $this->bool('attach_auto_reduce_pdf', false),
            'pdfTargetMb'        => $pdfTargetMb,
            'pdfTargetBytes'     => $pdfTargetMb * 1024 * 1024,
            'pdfJpegQuality'     => $pdfQuality / 100,
            'pdfJsUrl'           => base_url('assets/vendor/pdfjs/pdf.min.js'),
            'pdfWorkerUrl'       => base_url('assets/vendor/pdfjs/pdf.worker.min.js'),
            'pdfLibUrl'          => base_url('assets/vendor/pdf-lib.min.js'),
        ];
    }

    /**
     * @param  array<string,string>  $values
     * @return array{ok:bool,message?:string,values?:array<string,string>}
     */
    private function validateAttachmentValues(array $values): array
    {
        $ranges = [
            'attach_max_pdf_mb'      => [1, 100],
            'attach_max_image_mb'    => [1, 25],
            'attach_image_target_kb' => [50, 5000],
            'attach_image_max_px'    => [480, 6000],
            'attach_pdf_target_mb'   => [1, 100],
        ];
        foreach ($ranges as $key => [$min, $max]) {
            $raw = trim((string) ($values[$key] ?? ''));
            if ($raw === '' || ! is_numeric($raw)) {
                return ['ok' => false, 'message' => 'Enter a valid number for ' . $key . '.'];
            }
            $n = (int) round((float) $raw);
            if ($n < $min || $n > $max) {
                return ['ok' => false, 'message' => str_replace('attach_', '', $key) . " must be {$min}–{$max}."];
            }
            $values[$key] = (string) $n;
        }
        if (($values['attach_auto_reduce_pdf'] ?? '0') === '1') {
            $trigger = (int) ($values['attach_pdf_target_mb'] ?? 8);
            $maxPdf  = (int) ($values['attach_max_pdf_mb'] ?? 60);
            if ($trigger > $maxPdf) {
                return ['ok' => false, 'message' => 'PDF reduce trigger cannot exceed max PDF size.'];
            }
        }

        return ['ok' => true, 'values' => $values];
    }

    private function put(string $key, string $value): void
    {
        $row = $this->db->table('app_settings')->where('setting_key', $key)->get()->getRow();
        if ($row) {
            $this->db->table('app_settings')->where('id', (int) $row->id)->update(['setting_value' => $value]);
        } else {
            $this->db->table('app_settings')->insert(['setting_key' => $key, 'setting_value' => $value]);
        }
    }
}
