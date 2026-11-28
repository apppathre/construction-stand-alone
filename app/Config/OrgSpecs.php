<?php

namespace Config;

/**
 * Organisation business rules — same idea as TMS store_specs (per-store constants).
 * Single-org construction ERP: one row of settings, catalogued here with defaults + UI sections.
 */
class OrgSpecs
{
    /**
     * @return array{
     *   clubs: array<string,array<string,mixed>>,
     *   sections: array<string,array<string,mixed>>,
     *   enums: array<string,array<string,string>>,
     *   defaults: array<string,mixed>
     * }
     */
    public static function catalog(): array
    {
        return [
            'enums' => [
                'voucher_delete_modes' => [
                    'block'    => 'Do not allow delete of posted documents',
                    'draft'    => 'Only drafts may be deleted',
                    'complete' => 'Allow delete (with cancel log where applicable)',
                ],
                'tax_modes' => [
                    'item'    => 'Item / line level',
                    'invoice' => 'Document level',
                ],
                'round_off_modes' => [
                    'none'    => 'Do not round',
                    'nearest' => 'Nearest',
                    'up'      => 'Round up',
                    'down'    => 'Round down',
                ],
                'labor_submit_cadences' => [
                    'daily'        => 'Daily',
                    'every_2_days' => 'Every 2 days',
                    'weekly'       => 'Weekly (Mon–Sun)',
                ],
            ],

            'clubs' => [
                'company' => [
                    'label'    => 'Company',
                    'icon'     => 'bi-building',
                    'hint'     => 'Identity, GST, and address for this construction firm.',
                    'sections' => ['identity'],
                ],
                'inventory' => [
                    'label'    => 'Inventory',
                    'icon'     => 'bi-boxes',
                    'hint'     => 'Stock, GRN, and scan rules for site and hub stores.',
                    'sections' => ['stock', 'purchase_receive'],
                ],
                'documents' => [
                    'label'    => 'Documents',
                    'icon'     => 'bi-receipt',
                    'hint'     => 'Approvals, backdating, tax display, attachments, and delete rules.',
                    'sections' => ['workflow', 'tax', 'attachments', 'purchase_bill', 'delete'],
                ],
                'labor' => [
                    'label'    => 'Labor',
                    'icon'     => 'bi-hammer',
                    'hint'     => 'Retention and wage gates for contractors.',
                    'sections' => ['labor'],
                ],
                'accounts' => [
                    'label'    => 'Accounts',
                    'icon'     => 'bi-cash-stack',
                    'hint'     => 'Default cash / bank / sales ledgers used on vouchers and statements.',
                    'sections' => ['books'],
                ],
            ],

            'sections' => [
                'identity' => [
                    'label'  => 'Identity',
                    'icon'   => 'bi-building',
                    'club'   => 'company',
                    'hint'   => 'Company name, contact, GSTIN, and logo.',
                    'keys'   => ['org_name', 'org_phone', 'org_gstin', 'org_address', 'org_state_id', 'org_district_id'],
                    'types'  => [
                        'org_name'        => 'text',
                        'org_phone'       => 'text',
                        'org_gstin'       => 'text',
                        'org_address'     => 'textarea',
                        'org_state_id'    => 'state',
                        'org_district_id' => 'district',
                    ],
                    'labels' => [
                        'org_name'        => 'Organisation name',
                        'org_phone'       => 'Phone',
                        'org_gstin'       => 'GSTIN',
                        'org_address'     => 'Address',
                        'org_state_id'    => 'State',
                        'org_district_id' => 'District',
                    ],
                ],
                'stock' => [
                    'label'  => 'Stock rules',
                    'icon'   => 'bi-box-seam',
                    'club'   => 'inventory',
                    'hint'   => 'Negative stock and SKU / barcode scan on PO & GRN.',
                    'keys'   => ['allow_negative_stock', 'auto_scan_load'],
                    'types'  => [
                        'allow_negative_stock' => 'bool',
                        'auto_scan_load'       => 'bool',
                    ],
                    'labels' => [
                        'allow_negative_stock' => 'Allow negative on-hand (issue / sale / transfer out below zero)',
                        'auto_scan_load'       => 'Auto-load line on SKU / barcode scan (PO & GRN)',
                    ],
                    'helps' => [
                        'allow_negative_stock' => 'Off = block moves that would make a location + item + unit bucket negative (recommended).',
                        'auto_scan_load'       => 'On = scan or type SKU/barcode to add / bump a line with unit and GST.',
                    ],
                ],
                'purchase_receive' => [
                    'label'  => 'Purchase & GRN',
                    'icon'   => 'bi-truck',
                    'club'   => 'inventory',
                    'hint'   => 'Whether GRN must link an approved PO; challan attachment warning.',
                    'keys'   => ['grn_requires_po', 'warn_no_challan'],
                    'types'  => [
                        'grn_requires_po' => 'bool',
                        'warn_no_challan' => 'bool',
                    ],
                    'labels' => [
                        'grn_requires_po' => 'GRN must select a purchase order',
                        'warn_no_challan' => 'Warn when GRN has no challan / photo attached',
                    ],
                ],
                'workflow' => [
                    'label'  => 'Approvals & dates',
                    'icon'   => 'bi-check2-circle',
                    'club'   => 'documents',
                    'hint'   => 'Backdating and PO approval expectations.',
                    'keys'   => ['allow_backdated_vouchers', 'po_requires_submit'],
                    'types'  => [
                        'allow_backdated_vouchers' => 'bool',
                        'po_requires_submit'      => 'bool',
                    ],
                    'labels' => [
                        'allow_backdated_vouchers' => 'Allow voucher dates earlier than today',
                        'po_requires_submit'      => 'Purchase orders must be submitted before approve',
                    ],
                ],
                'tax' => [
                    'label'  => 'Tax on documents',
                    'icon'   => 'bi-percent',
                    'club'   => 'documents',
                    'hint'   => 'How GST is entered on purchase / sale lines.',
                    'keys'   => ['tax_mode_purchase', 'tax_mode_sale', 'round_off_mode'],
                    'types'  => [
                        'tax_mode_purchase' => 'enum:tax_modes',
                        'tax_mode_sale'     => 'enum:tax_modes',
                        'round_off_mode'    => 'enum:round_off_modes',
                    ],
                    'labels' => [
                        'tax_mode_purchase' => 'Purchase tax mode',
                        'tax_mode_sale'     => 'Sale tax mode',
                        'round_off_mode'    => 'Round-off',
                    ],
                ],
                'attachments' => [
                    'label'  => 'Attachments',
                    'icon'   => 'bi-paperclip',
                    'club'   => 'documents',
                    'hint'   => 'Size limits and compress rules. PDF upload is for RERA project documents only.',
                    'keys'   => [
                        'attach_max_pdf_mb',
                        'attach_max_image_mb',
                        'attach_image_target_kb',
                        'attach_image_max_px',
                        'attach_auto_compress_image',
                        'attach_auto_reduce_pdf',
                        'attach_pdf_target_mb',
                        'attach_pdf_jpeg_quality',
                    ],
                    'types'  => [
                        'attach_max_pdf_mb'          => 'text',
                        'attach_max_image_mb'        => 'text',
                        'attach_image_target_kb'     => 'text',
                        'attach_image_max_px'        => 'text',
                        'attach_auto_compress_image' => 'bool',
                        'attach_auto_reduce_pdf'     => 'bool',
                        'attach_pdf_target_mb'       => 'text',
                        'attach_pdf_jpeg_quality'    => 'percent',
                    ],
                    'labels' => [
                        'attach_max_pdf_mb'          => 'Max PDF size (MB) — RERA only',
                        'attach_max_image_mb'        => 'Max image size (MB)',
                        'attach_image_target_kb'     => 'Image compress target (KB)',
                        'attach_image_max_px'        => 'Image max longest side (px)',
                        'attach_auto_compress_image' => 'Auto-compress photos before upload',
                        'attach_auto_reduce_pdf'     => 'Reduce large PDFs (re-encode pages as images)',
                        'attach_pdf_target_mb'       => 'PDF reduce trigger (MB)',
                        'attach_pdf_jpeg_quality'    => 'PDF page JPEG quality %',
                    ],
                    'helps' => [
                        'attach_max_pdf_mb'          => 'Hard ceiling for RERA PDF uploads. Vouchers and labor accept images only.',
                        'attach_max_image_mb'        => 'Reject raw images larger than this (after client compress they are usually much smaller).',
                        'attach_image_target_kb'     => 'Client re-encodes photos down toward this size when auto-compress is on.',
                        'attach_image_max_px'        => 'Longest side before the quality loop (e.g. 1920).',
                        'attach_auto_compress_image' => 'On = canvas JPEG compress on pick. Off = upload the original within the max MB.',
                        'attach_auto_reduce_pdf'     => 'Off (recommended) = keep PDF bytes as-is. On = when over the trigger MB, re-encode pages before upload.',
                        'attach_pdf_target_mb'       => 'Used only when “Reduce large PDFs” is on. PDFs under this size stay unchanged.',
                        'attach_pdf_jpeg_quality'    => 'Page image quality when reduce is on (lower = smaller file).',
                    ],
                ],
                'purchase_bill' => [
                    'label'  => 'Purchase Entry',
                    'icon'   => 'bi-receipt-cutoff',
                    'club'   => 'documents',
                    'hint'   => 'Accounts bill after GRN. Stock stays on GRN; PE posts Purchase / Vendor.',
                    'keys'   => ['pe_requires_grn'],
                    'types'  => [
                        'pe_requires_grn' => 'bool',
                    ],
                    'labels' => [
                        'pe_requires_grn' => 'Purchase Entry must link a GRN',
                    ],
                    'helps' => [
                        'pe_requires_grn' => 'On (recommended) = bill only from received GRN qty. Off = allow direct PE without GRN.',
                    ],
                ],
                'delete' => [
                    'label'  => 'Document delete',
                    'icon'   => 'bi-trash3',
                    'club'   => 'documents',
                    'hint'   => 'Who may remove vouchers from the list.',
                    'keys'   => ['voucher_delete_mode'],
                    'types'  => [
                        'voucher_delete_mode' => 'enum:voucher_delete_modes',
                    ],
                    'labels' => [
                        'voucher_delete_mode' => 'Delete mode',
                    ],
                ],
                'labor' => [
                    'label'  => 'Contractor wages',
                    'icon'   => 'bi-cash-coin',
                    'club'   => 'labor',
                    'hint'   => 'Retention, approval, and contractor submit cadence.',
                    'keys'   => ['retention_pct', 'wage_requires_progress', 'labor_requires_approval', 'labor_submit_cadence'],
                    'types'  => [
                        'retention_pct'            => 'percent',
                        'wage_requires_progress'   => 'bool',
                        'labor_requires_approval'  => 'bool',
                        'labor_submit_cadence'     => 'enum:labor_submit_cadences',
                    ],
                    'labels' => [
                        'retention_pct'           => 'Default retention % on contractor bills',
                        'wage_requires_progress'  => 'Wage / RA bill needs work progress logged',
                        'labor_requires_approval' => 'Khata / muster need supervisor approval before pay',
                        'labor_submit_cadence'    => 'Contractor submit period',
                    ],
                    'helps' => [
                        'labor_submit_cadence' => 'Daily, every 2 days, or weekly (Mon–Sun). Contractors must cover each day with work or No work.',
                    ],
                ],
                'books' => [
                    'label'  => 'Default ledgers',
                    'icon'   => 'bi-bookmark',
                    'club'   => 'accounts',
                    'hint'   => 'Ledger IDs from Ledgers master (Cash / Bank / Sales). Used as form defaults.',
                    'keys'   => ['default_cash_ledger_id', 'default_bank_ledger_id', 'default_sales_ledger_id'],
                    'types'  => [
                        'default_cash_ledger_id'  => 'text',
                        'default_bank_ledger_id'  => 'text',
                        'default_sales_ledger_id' => 'text',
                    ],
                    'labels' => [
                        'default_cash_ledger_id'  => 'Default cash ledger ID',
                        'default_bank_ledger_id'  => 'Default bank ledger ID',
                        'default_sales_ledger_id' => 'Default sales ledger ID',
                    ],
                ],
            ],

            'defaults' => [
                'org_name'                => 'Construction ERP',
                'org_phone'               => '',
                'org_gstin'               => '',
                'org_address'             => '',
                'org_state_id'            => '',
                'org_district_id'         => '',
                'allow_negative_stock'    => '0',
                'auto_scan_load'          => '1',
                'grn_requires_po'         => '0',
                'warn_no_challan'         => '1',
                'allow_backdated_vouchers'=> '1',
                'po_requires_submit'      => '1',
                'tax_mode_purchase'       => 'item',
                'tax_mode_sale'           => 'item',
                'round_off_mode'          => 'none',
                'voucher_delete_mode'     => 'draft',
                'retention_pct'           => '5',
                'wage_requires_progress'  => '0',
                'labor_requires_approval' => '1',
                'labor_submit_cadence'    => 'daily',
                'default_cash_ledger_id'  => '',
                'default_bank_ledger_id'  => '',
                'default_sales_ledger_id' => '',
                'attach_max_pdf_mb'          => '60',
                'attach_max_image_mb'        => '10',
                'attach_image_target_kb'     => '200',
                'attach_image_max_px'        => '1920',
                'attach_auto_compress_image' => '1',
                'attach_auto_reduce_pdf'     => '0',
                'attach_pdf_target_mb'       => '8',
                'attach_pdf_jpeg_quality'    => '72',
                'pe_requires_grn'            => '1',
            ],
        ];
    }
}
