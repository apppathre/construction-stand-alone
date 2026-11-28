<?php

use CodeIgniter\Boot;
use Config\Paths;

/*
 *---------------------------------------------------------------
 * CHECK PHP VERSION
 *---------------------------------------------------------------
 */

$minPhpVersion = '8.2'; // CI 4.7 — also update spark if you change this.
if (version_compare(PHP_VERSION, $minPhpVersion, '<')) {
    // XAMPP Apache is still on 8.1; this app runs on PHP 8.4 via serve-php84.cmd
    $uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $path    = preg_replace('#^.*?/public(?=/|$)#', '', $uriPath);
    if ($path === null || $path === '') {
        $path = '/';
    }
    $target = 'http://127.0.0.1:8084' . $path;
    if (! empty($_SERVER['QUERY_STRING'])) {
        $target .= '?' . $_SERVER['QUERY_STRING'];
    }

    header('HTTP/1.1 503 Service Unavailable.', true, 503);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>PHP too old</title>';
    echo '<meta http-equiv="refresh" content="2;url=' . htmlspecialchars($target, ENT_QUOTES) . '">';
    echo '<style>body{font-family:system-ui,sans-serif;max-width:36rem;margin:3rem auto;padding:0 1rem;line-height:1.5}';
    echo 'a.btn{display:inline-block;margin-top:1rem;padding:.7rem 1.1rem;background:#d97706;color:#fff;text-decoration:none;border-radius:8px;font-weight:600}</style></head><body>';
    echo '<h1>Need PHP 8.2+</h1>';
    echo '<p>Apache is running <strong>PHP ' . htmlspecialchars(PHP_VERSION) . '</strong>. This app needs <strong>8.2+</strong> (use <strong>8.4</strong> at <code>C:\\php84</code>).</p>';
    echo '<p>Start the PHP 8.4 server, then open:</p>';
    echo '<p><a class="btn" href="' . htmlspecialchars($target, ENT_QUOTES) . '">' . htmlspecialchars($target) . '</a></p>';
    echo '<p>In PowerShell from the project folder:</p><pre>.\\serve-php84.cmd</pre>';
    echo '<p>To use <code>localhost</code> under XAMPP later: restart Apache <strong>as Administrator</strong> so PHP 8.4 CGI config loads.</p>';
    echo '</body></html>';

    exit(1);
}

/*
 *---------------------------------------------------------------
 * SET THE CURRENT DIRECTORY
 *---------------------------------------------------------------
 */

// Path to the front controller (this file)
define('FCPATH', __DIR__ . DIRECTORY_SEPARATOR);

// Ensure the current directory is pointing to the front controller's directory
if (getcwd() . DIRECTORY_SEPARATOR !== FCPATH) {
    chdir(FCPATH);
}

/*
 *---------------------------------------------------------------
 * BOOTSTRAP THE APPLICATION
 *---------------------------------------------------------------
 * This process sets up the path constants, loads and registers
 * our autoloader, along with Composer's, loads our constants
 * and fires up an environment-specific bootstrapping.
 */

// LOAD OUR PATHS CONFIG FILE
// This is the line that might need to be changed, depending on your folder structure.
require FCPATH . '../app/Config/Paths.php';
// ^^^ Change this line if you move your application folder

$paths = new Paths();

// LOAD THE FRAMEWORK BOOTSTRAP FILE
require $paths->systemDirectory . '/Boot.php';

exit(Boot::bootWeb($paths));
