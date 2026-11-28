# Construction Stand-Alone ERP

CodeIgniter **4.7** construction project, inventory, and labor management system.

## Requirements

- **PHP 8.2+** (this machine has **8.4.24** at `C:\php84\php.exe`; CI 4.7 also supports **PHP 8.5**)
- MySQL 8 / MariaDB
- Apache with `mod_rewrite` (XAMPP) **or** `serve-php84.cmd`

## PHP 8.4 on this PC

| Runtime | Version | Notes |
|---------|---------|--------|
| `C:\php84\php.exe` | **8.4.24** NTS | Use for Composer, `spark`, and `serve-php84.cmd` |
| XAMPP `C:\xampp\php` | 8.1.17 TS | Default Apache — **too old for CI 4.7** |

After upgrading to CI 4.7, Apache must not serve this app with PHP 8.1.

**Option A (quick):** double-click `serve-php84.cmd`, open http://127.0.0.1:8084  
**Option B (XAMPP):** Apache extra config `conf/extra/httpd-construction-php84.conf` is already included from `httpd.conf`. Restart Apache **as Administrator** from the XAMPP Control Panel, then check http://localhost/construction-stand-alone/public/phpversion.php — it should show **8.4.x**.

## Setup

1. Database `construction_erp`.
2. `.env` — `app.baseURL` and database credentials.
3. Composer (with PHP 8.4):  
   `C:\php84\php.exe C:\composer\composer.phar install`
4. Open `/install` (or `/install/run`).
5. Sign in with the admin account created by `/install` (email and password are printed on the install success screen / install notes — do not commit real credentials).

## Modules

- Foundation: session auth, users, menus, roles, profile, org logo
- Masters: projects, locations (central/site), items, vendors, customers, contractors, estimates
- Inventory: PO → GRN (delivery challan photo/PDF) → return → transfer → site issue/return → sale → stock ledger
- Labor: work orders, progress, contractor wage/RA bills per project

### Upload size (RERA PDFs / photos)

Org Settings → Documents → Attachments controls max PDF/image size and compress rules.
Default: PDF up to **60 MB** (RERA only, kept as-is unless “Reduce large PDFs” is on); photos auto-compress toward the target KB.

`public/.user.ini` sets `upload_max_filesize=64M` and `post_max_size=72M`. If XAMPP Apache ignores `.user.ini`, set the same in `C:\xampp\php\php.ini` and restart Apache.
