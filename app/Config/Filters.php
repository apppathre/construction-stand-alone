<?php

namespace Config;

use App\Filters\AuthFilter;
use App\Filters\InstallFilter;
use CodeIgniter\Config\Filters as BaseFilters;
use CodeIgniter\Filters\Cors;
use CodeIgniter\Filters\CSRF;
use CodeIgniter\Filters\DebugToolbar;
use CodeIgniter\Filters\ForceHTTPS;
use CodeIgniter\Filters\Honeypot;
use CodeIgniter\Filters\InvalidChars;
use CodeIgniter\Filters\PageCache;
use CodeIgniter\Filters\PerformanceMetrics;
use CodeIgniter\Filters\SecureHeaders;

class Filters extends BaseFilters
{
    /**
     * @var array<string, class-string|list<class-string>>
     */
    public array $aliases = [
        'csrf'          => CSRF::class,
        'toolbar'       => DebugToolbar::class,
        'honeypot'      => Honeypot::class,
        'invalidchars'  => InvalidChars::class,
        'secureheaders' => SecureHeaders::class,
        'cors'          => Cors::class,
        'forcehttps'    => ForceHTTPS::class,
        'pagecache'     => PageCache::class,
        'performance'   => PerformanceMetrics::class,
        'install'       => InstallFilter::class,
        'AuthFilter'    => AuthFilter::class,
    ];

    /**
     * @var array{before: list<string>, after: list<string>}
     */
    public array $required = [
        'before' => [
            'pagecache',
        ],
        'after' => [
            'pagecache',
            'performance',
            'toolbar',
        ],
    ];

    /**
     * @var array{
     *     before: array<string, array{except: list<string>|string}>|list<string>,
     *     after: array<string, array{except: list<string>|string}>|list<string>
     * }
     */
    public array $globals = [
        'before' => [
            'install',
            'csrf' => [
                'except' => [
                    'loginme',
                    'forgotPasswordAjax',
                    'resetPasswordWithToken',
                ],
            ],
            'AuthFilter' => [
                'except' => [
                    '/',
                    'login',
                    'loginme',
                    'forgotPassword',
                    'forgotPasswordAjax',
                    'passwordResetMailBased',
                    'resetPasswordWithToken',
                    'install',
                    'install/*',
                ],
            ],
        ],
        'after' => [],
    ];

    public array $methods = [];

    public array $filters = [];
}