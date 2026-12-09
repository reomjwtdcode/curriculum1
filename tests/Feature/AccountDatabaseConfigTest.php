<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Where the module's accounts are stored (MD/32): their own database from the CURRICULUM_AUTH_DB_* lines, or the
 * SQLite file when no driver is set (so a server that has not added the lines behaves as before).
 */
class AccountDatabaseConfigTest extends TestCase
{
    private const KEYS = [
        'CURRICULUM_AUTH_DB_DRIVER', 'CURRICULUM_AUTH_DB_HOST', 'CURRICULUM_AUTH_DB_PORT', 'CURRICULUM_AUTH_DB_DATABASE',
        'CURRICULUM_AUTH_DB_USERNAME', 'CURRICULUM_AUTH_DB_PASSWORD', 'DB_DATABASE', 'DB_USERNAME',
    ];

    public function test_without_a_driver_the_accounts_stay_in_the_sqlite_file(): void
    {
        $connection = $this->accountConnection([]);
        $this->assertSame('sqlite', $connection['driver']);
        $this->assertSame(database_path('curriculum-access.sqlite'), $connection['database']);
    }

    public function test_with_the_mysql_driver_the_accounts_use_their_own_database_settings(): void
    {
        $connection = $this->accountConnection([
            'CURRICULUM_AUTH_DB_DRIVER' => 'mysql', 'CURRICULUM_AUTH_DB_HOST' => 'db.example.test',
            'CURRICULUM_AUTH_DB_PORT' => '3307', 'CURRICULUM_AUTH_DB_DATABASE' => 'curriculum',
            'CURRICULUM_AUTH_DB_USERNAME' => 'curriculum_user', 'CURRICULUM_AUTH_DB_PASSWORD' => 'secret-value',
            'DB_DATABASE' => 'admissions', 'DB_USERNAME' => 'someone-else',
        ]);
        $this->assertSame(['mysql', 'db.example.test', '3307', 'curriculum', 'curriculum_user', 'secret-value'], [
            $connection['driver'], $connection['host'], $connection['port'],
            $connection['database'], $connection['username'], $connection['password'],
        ]);
    }

    /** The `curriculum_access` connection as config/database.php builds it from exactly these environment values. */
    private function accountConnection(array $values): array
    {
        $saved = [];
        foreach (self::KEYS as $key) {
            $saved[$key] = [$_SERVER[$key] ?? null, $_ENV[$key] ?? null, getenv($key)];
            $this->setEnvironmentValue($key, $values[$key] ?? null);
        }
        try {
            return (require config_path('database.php'))['connections']['curriculum_access'];
        } finally {
            foreach ($saved as $key => [$server, $env, $process]) {
                $this->setEnvironmentValue($key, null);
                if ($server !== null) {
                    $_SERVER[$key] = $server;
                }
                if ($env !== null) {
                    $_ENV[$key] = $env;
                }
                if ($process !== false) {
                    putenv($key.'='.$process);
                }
            }
        }
    }

    private function setEnvironmentValue(string $key, ?string $value): void
    {
        if ($value === null) {
            unset($_SERVER[$key], $_ENV[$key]);
            putenv($key);

            return;
        }
        $_SERVER[$key] = $_ENV[$key] = $value;
        putenv($key.'='.$value);
    }
}
