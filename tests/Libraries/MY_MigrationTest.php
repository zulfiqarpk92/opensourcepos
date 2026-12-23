<?php

declare(strict_types=1);

namespace Tests\Libraries;

use App\Libraries\MY_Migration;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Database;
use Tests\Support\DatabaseBootstrapTrait;

final class MY_MigrationTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use DatabaseBootstrapTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $seedOnce    = true;
    protected $refresh     = false;
    protected $namespace   = 'App';

    protected function setUp(): void
    {
        $this->resetDatabaseOnce();

        parent::setUp();
    }

    public function testMigrateTable_ClampsCustomCi3VersionToLastUpstream(): void
    {
        $this->replaceWithCi3MigrationsTable('20260831000000');

        $migration = new MY_Migration(config('Migrations'));
        $migration->setNamespace('App');
        $migration->migrateToCI4();

        $versions = $this->recordedMigrationVersions();

        $this->assertContains('20200819000000', $versions);
        $this->assertNotContains('20201108100000', $versions);
        $this->assertNotContains('20220127000000', $versions);
        $this->assertSame('20200819000000', max($versions));
    }

    public function testMigrateTable_KeepsUpstreamCi3Version(): void
    {
        $this->replaceWithCi3MigrationsTable('20200508000000');

        $migration = new MY_Migration(config('Migrations'));
        $migration->setNamespace('App');
        $migration->migrateToCI4();

        $versions = $this->recordedMigrationVersions();

        $this->assertContains('20200508000000', $versions);
        $this->assertNotContains('20200819000000', $versions);
        $this->assertSame('20200508000000', max($versions));
    }

    private function replaceWithCi3MigrationsTable(string $version): void
    {
        $db    = Database::connect();
        $table = $db->prefixTable('migrations');

        $db->query("DROP TABLE IF EXISTS {$table}");
        $db->query("CREATE TABLE {$table} (version BIGINT NOT NULL)");
        $db->table('migrations')->insert(['version' => $version]);
        $db->resetDataCache();
    }

    private function recordedMigrationVersions(): array
    {
        $rows = Database::connect()
            ->table('migrations')
            ->select('version')
            ->orderBy('version', 'ASC')
            ->get()
            ->getResultArray();

        return array_map(static fn (array $row): string => (string) $row['version'], $rows);
    }
}
