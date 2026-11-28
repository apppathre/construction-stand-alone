<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Voucher / RERA / progress attachments.
 * Files live in public/uploads/{module}/ so they can be served directly.
 * PDF is allowed only for doc_type RERA; size caps come from Org Settings.
 */
class DocumentAttachService
{
    /** Fallback if Org Specs missing (MB). */
    public const DEFAULT_MAX_PDF_MB   = 60;
    public const DEFAULT_MAX_IMAGE_MB = 10;

    /** doc_type => folder under public/uploads */
    private const MODULES = [
        'PO'   => 'po',
        'TR'   => 'truck-receive',
        'GRN'  => 'grn',
        'PR'   => 'purchase-return',
        'ST'   => 'transfer',
        'MI'   => 'issue',
        'MR'   => 'material-return',
        'MS'   => 'sale',
        'MSR'  => 'sale-return',
        'SJ'   => 'stock-journal',
        'PS'   => 'physical-stock',
        'WP'   => 'progress',
        'CP'   => 'payment',
        'RV'   => 'receipt',
        'PV'   => 'payment-voucher',
        'CV'   => 'contra',
        'JV'   => 'journal',
        'RERA' => 'rera',
    ];

    private const MIME_EXT = [
        'application/pdf' => 'pdf',
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'image/webp'      => 'webp',
        'image/gif'       => 'gif',
    ];

    private BaseConnection $db;
    private OrgSpecService $specs;

    public function __construct(?BaseConnection $db = null, ?OrgSpecService $specs = null)
    {
        $this->db    = $db ?? db_connect();
        $this->specs = $specs ?? new OrgSpecService($this->db);
    }

    public static function moduleFor(string $docType): string
    {
        $docType = strtoupper($docType);

        return self::MODULES[$docType] ?? strtolower(preg_replace('/[^A-Za-z0-9_-]/', '', $docType) ?: 'misc');
    }

    public static function uploadRoot(): string
    {
        return rtrim(FCPATH, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR;
    }

    public function maxPdfBytes(): int
    {
        $mb = max(1, min(100, (int) round($this->specs->float('attach_max_pdf_mb', self::DEFAULT_MAX_PDF_MB))));

        return $mb * 1024 * 1024;
    }

    public function maxImageBytes(): int
    {
        $mb = max(1, min(25, (int) round($this->specs->float('attach_max_image_mb', self::DEFAULT_MAX_IMAGE_MB))));

        return $mb * 1024 * 1024;
    }

    /**
     * @return array{ok:bool,message:string,attachment?:array<string,mixed>}
     */
    public function store(string $docType, int $docId, ?UploadedFile $file, ?int $userId = null): array
    {
        if ($file === null || ! $file->isValid() || $file->hasMoved()) {
            return ['ok' => false, 'message' => $file && $file->getError() !== UPLOAD_ERR_NO_FILE
                ? 'Upload failed: ' . $file->getErrorString()
                : 'No file received.'];
        }
        if ($docId <= 0) {
            return ['ok' => false, 'message' => 'Document id is required for an attachment.'];
        }

        $docType = strtoupper($docType);
        $mime    = (string) $file->getMimeType();
        $ext     = self::MIME_EXT[$mime] ?? null;
        if ($ext === null) {
            return ['ok' => false, 'message' => $docType === 'RERA'
                ? 'Only PDF or image files (JPG, PNG, WEBP, GIF) are allowed.'
                : 'Only image files (JPG, PNG, WEBP, GIF) are allowed.'];
        }

        if ($mime === 'application/pdf' && $docType !== 'RERA') {
            return ['ok' => false, 'message' => 'PDF attachments are only for RERA documents.'];
        }

        $size        = (int) $file->getSize();
        $maxPdfBytes = $this->maxPdfBytes();
        $maxImgBytes = $this->maxImageBytes();
        if ($mime === 'application/pdf' && $size > $maxPdfBytes) {
            $mb = (int) round($maxPdfBytes / (1024 * 1024));

            return ['ok' => false, 'message' => "PDF must be {$mb} MB or smaller."];
        }
        if ($mime !== 'application/pdf' && $size > $maxImgBytes) {
            $mb = (int) round($maxImgBytes / (1024 * 1024));

            return ['ok' => false, 'message' => "Image is too large (max {$mb} MB)."];
        }

        $module = self::moduleFor($docType);
        $dir    = self::uploadRoot() . $module . DIRECTORY_SEPARATOR;
        if (! $this->ensureDir($dir)) {
            return ['ok' => false, 'message' => 'Upload folder is not writable.'];
        }

        $stored   = strtolower($docType) . '_' . $docId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        $original = mb_substr(preg_replace('/[^\w.\- ]+/u', '_', $file->getClientName()) ?: $stored, 0, 200);
        try {
            $file->move($dir, $stored, true);
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Could not save file: ' . $e->getMessage()];
        }

        $row = [
            'doc_type'      => $docType,
            'doc_id'        => $docId,
            'file_name'     => $module . '/' . $stored,
            'original_name' => $original,
            'mime'          => $mime,
            'size_bytes'    => $size,
            'created_by'    => $userId,
            'created_at'    => date('Y-m-d H:i:s'),
        ];
        $this->db->table('document_attachments')->insert($row);
        $row['id']  = (int) $this->db->insertID();
        $row['url'] = self::urlFor($row['file_name']);

        return ['ok' => true, 'message' => 'Attachment saved.', 'attachment' => $row];
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listFor(string $docType, int $docId): array
    {
        $rows = $this->db->table('document_attachments')
            ->where('doc_type', strtoupper($docType))
            ->where('doc_id', $docId)
            ->orderBy('id', 'asc')
            ->get()->getResultArray();
        foreach ($rows as &$row) {
            $row['url']      = self::urlFor((string) $row['file_name']);
            $row['is_image'] = str_starts_with((string) $row['mime'], 'image/');
        }
        unset($row);

        return $rows;
    }

    public function count(string $docType, int $docId): int
    {
        return (int) $this->db->table('document_attachments')
            ->where('doc_type', strtoupper($docType))->where('doc_id', $docId)->countAllResults();
    }

    public function delete(int $attachmentId, string $docType, int $docId): bool
    {
        $row = $this->db->table('document_attachments')
            ->where(['id' => $attachmentId, 'doc_type' => strtoupper($docType), 'doc_id' => $docId])
            ->get()->getRow();
        if ($row === null) {
            return false;
        }
        $path = self::uploadRoot() . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) $row->file_name);
        if (is_file($path)) {
            @unlink($path);
        }
        $this->db->table('document_attachments')->where('id', $attachmentId)->delete();

        return true;
    }

    public static function urlFor(string $fileName): string
    {
        return base_url('uploads/' . ltrim($fileName, '/'));
    }

    public function ensureDir(string $dir): bool
    {
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            return false;
        }
        if (! is_file($dir . 'index.html')) {
            @file_put_contents($dir . 'index.html', '<!doctype html><title></title>');
        }

        return is_writable($dir);
    }
}
