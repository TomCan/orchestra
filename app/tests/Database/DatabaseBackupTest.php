<?php

namespace App\Tests\Database;

use App\Database\DatabaseBackup;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class DatabaseBackupTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/orchestra-backup-'.bin2hex(random_bytes(4));
        mkdir($this->root.'/var', recursive: true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    public function testBackupSurvivesWipingVarAndIsRestorable(): void
    {
        $db = $this->root.'/var/data_dev.db';
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $db]);
        $connection->executeStatement('CREATE TABLE t (v TEXT)');
        $connection->executeStatement("INSERT INTO t VALUES ('precious')");
        $backup = new DatabaseBackup($connection, $this->root.'/var/backups', $this->root.'/store');

        $snapshot = $backup->backup();

        self::assertTrue(is_link($this->root.'/var/backups'));
        self::assertFileExists($snapshot);

        // rm -rf var/*
        $connection->close();
        (new Filesystem())->remove([$db, $this->root.'/var/backups']);
        self::assertFileDoesNotExist($this->root.'/var/backups');
        self::assertCount(1, glob($this->root.'/store/*.db'));

        $restored = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => glob($this->root.'/store/*.db')[0]]);
        self::assertSame('precious', $restored->fetchOne('SELECT v FROM t'));

        // the link is re-created on the next backup, pointing at the same store
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $db]);
        $connection->executeStatement('CREATE TABLE t (v TEXT)');
        $connection->executeStatement("INSERT INTO t VALUES ('again')");
        (new DatabaseBackup($connection, $this->root.'/var/backups', $this->root.'/store'))->backup();
        self::assertSame(realpath($this->root.'/store'), realpath($this->root.'/var/backups'));
    }

    public function testKeepsOnlyTheNewestSnapshots(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $this->root.'/var/data_dev.db']);
        $connection->executeStatement('CREATE TABLE t (v TEXT)');
        mkdir($this->root.'/store');
        foreach (['20260101-000001', '20260101-000002', '20260101-000003'] as $stamp) {
            touch($this->root.'/store/data_dev-'.$stamp.'.db');
        }

        (new DatabaseBackup($connection, $this->root.'/var/backups', $this->root.'/store', keep: 2))->backup();

        $names = array_map('basename', glob($this->root.'/store/*.db'));
        self::assertCount(2, $names);
        self::assertNotContains('data_dev-20260101-000001.db', $names);
    }

    public function testNothingToBackUpWithoutDatabase(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $this->root.'/var/missing.db']);

        self::assertNull((new DatabaseBackup($connection, $this->root.'/var/backups', $this->root.'/store'))->backup());
    }
}
