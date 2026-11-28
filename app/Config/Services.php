<?php

namespace Config;

use CodeIgniter\Config\BaseService;

/**
 * Services Configuration file.
 *
 * Services are simply other classes/libraries that the system uses
 * to do its job. This is used by CodeIgniter to allow the core of the
 * framework to be swapped out easily without affecting the usage within
 * the rest of your application.
 *
 * This file holds any application-specific services, or service overrides
 * that you might need. An example has been included with the general
 * method format you should use for your service methods. For more examples,
 * see the core Services file at system/Config/Services.php.
 */
class Services extends BaseService
{
    public static function install(bool $getShared = true): \App\Services\InstallService
    {
        if ($getShared) {
            return static::getSharedInstance('install');
        }

        return new \App\Services\InstallService();
    }

    public static function projectInstallTables(bool $getShared = true): \App\Services\ProjectInstallTables
    {
        if ($getShared) {
            return static::getSharedInstance('projectInstallTables');
        }

        return new \App\Services\ProjectInstallTables();
    }

    public static function dashWidget(bool $getShared = true): \App\Services\DashWidgetService
    {
        if ($getShared) {
            return static::getSharedInstance('dashWidget');
        }

        return new \App\Services\DashWidgetService();
    }

    public static function menuAcl(bool $getShared = true): \App\Services\MenuAclService
    {
        if ($getShared) {
            return static::getSharedInstance('menuAcl');
        }

        return new \App\Services\MenuAclService();
    }
}
