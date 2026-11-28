<?php

namespace App\Services;

use Config\Database;
use Throwable;

class InstallService
{
    public function ready(): bool
    {
        try {
            return (new ProjectInstallTables())->coreReady();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array{ok:bool,message:string,changes?:list<string>,status?:array<string,bool>}
     */
    public function install(): array
    {
        try {
            $this->ensureDatabase();
            $this->freshConnection();

            $tables = new ProjectInstallTables();
            $direct = $tables->installAll();

            if (! $this->ready()) {
                return ['ok' => false, 'message' => 'Core tables could not be created. Check MySQL credentials in .env.'];
            }

            $count = count($direct['changes']);
            $extra = $count === 0 ? ' Already up to date.' : ' Applied ' . $count . ' change(s).';

            return [
                'ok'      => true,
                'message' => 'Database installed.' . $extra,
                'changes' => $direct['changes'],
                'status'  => $direct['status'],
            ];
        } catch (Throwable $error) {
            log_message('error', 'Database install failed: {message}', ['message' => $error->getMessage()]);

            return [
                'ok'      => false,
                'message' => 'Install failed: ' . $error->getMessage(),
            ];
        }
    }

    private function ensureDatabase(): void
    {
        $group = config('Database')->default;
        $name  = (string) ($group['database'] ?? '');
        if ($name === '' || ! preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            throw new \RuntimeException('Database name is missing or invalid in .env.');
        }

        $link = @new \mysqli(
            (string) ($group['hostname'] ?? 'localhost'),
            (string) ($group['username'] ?? 'root'),
            (string) ($group['password'] ?? ''),
            '',
            (int) ($group['port'] ?? 3306)
        );
        if ($link->connect_error) {
            throw new \RuntimeException('Database server is not reachable: ' . $link->connect_error);
        }

        $charset   = (string) ($group['charset'] ?? 'utf8mb4');
        $collation = (string) ($group['DBCollat'] ?? 'utf8mb4_general_ci');
        if (! preg_match('/^[A-Za-z0-9_]+$/', $charset) || ! preg_match('/^[A-Za-z0-9_]+$/', $collation)) {
            throw new \RuntimeException('Database charset/collation is not valid.');
        }

        $ok = $link->query(
            'CREATE DATABASE IF NOT EXISTS `' . $name . '` CHARACTER SET ' . $charset . ' COLLATE ' . $collation
        );
        $link->close();
        if ($ok === false) {
            throw new \RuntimeException('The database could not be created.');
        }
    }

    private function freshConnection(): void
    {
        try {
            db_connect()->close();
        } catch (Throwable) {
        }

        Database::connect('default', false);
    }
}