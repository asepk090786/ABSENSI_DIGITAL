<?php

namespace Tests\Feature;

use App\Services\BackupService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class BackupServiceRestoreTest extends TestCase
{
    public function test_plain_text_sql_backup_passes_database_upload_validation(): void
    {
        $upload = UploadedFile::fake()->createWithContent('database.sql', 'CREATE TABLE users (id INT);');
        $validator = Validator::make(
            ['database_backup' => $upload],
            ['database_backup' => ['required', 'file', 'mimes:txt,sql,zip', 'extensions:sql,zip', 'max:1048576']]
        );

        $this->assertTrue($validator->passes(), $validator->errors()->first('database_backup'));
    }

    public function test_imports_backup_parts_in_manifest_order_after_checksum_validation(): void
    {
        $backupDir = $this->createBackupDirectory();
        $firstPart = 'CREATE TABLE users (id INT);';
        $secondPart = 'INSERT INTO users VALUES (1);';
        file_put_contents($backupDir . '/part-001.sql', $firstPart);
        file_put_contents($backupDir . '/part-002.sql', $secondPart);
        file_put_contents($backupDir . '/manifest.json', json_encode([
            'parts' => [
                ['name' => 'part-002.sql', 'checksum' => hash('sha256', $secondPart)],
                ['name' => 'part-001.sql', 'checksum' => hash('sha256', $firstPart)],
            ],
        ]));

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.driver' => 'mysql',
        ]);

        $service = new TestableBackupService();

        try {
            $this->assertTrue($service->import($backupDir));
            $this->assertSame($secondPart . $firstPart, $service->importedSql);
        } finally {
            $this->deleteDirectory($backupDir);
        }
    }

    public function test_rejects_backup_with_invalid_part_checksum_before_import(): void
    {
        $backupDir = $this->createBackupDirectory();
        file_put_contents($backupDir . '/part-001.sql', 'ALTER TABLE users ADD name VARCHAR(255);');
        file_put_contents($backupDir . '/manifest.json', json_encode([
            'parts' => [
                ['name' => 'part-001.sql', 'checksum' => hash('sha256', 'different SQL')],
            ],
        ]));

        $service = new TestableBackupService();

        try {
            $this->assertFalse($service->import($backupDir));
            $this->assertNull($service->importedSql);
        } finally {
            $this->deleteDirectory($backupDir);
        }
    }

    public function test_mysql_password_is_stored_in_private_defaults_file_not_command_arguments(): void
    {
        $service = new TestableBackupService();
        $password = "p'ass;word";
        $databaseConfig = [
            'host' => 'db host',
            'port' => 3307,
            'username' => 'restore user',
            'password' => $password,
            'database' => 'simadis test',
        ];

        $defaultsFile = $service->mysqlDefaultsFile($databaseConfig);
        $this->assertNotFalse($defaultsFile);

        try {
            $command = $service->mysqlImportCommand(
                '/tmp/mysql client',
                $databaseConfig,
                '/tmp/backup file.sql',
                $defaultsFile
            );

            $this->assertStringNotContainsString($password, $command);
            $this->assertStringNotContainsString('--password=', $command);
            $this->assertStringContainsString(escapeshellarg('--defaults-extra-file=' . $defaultsFile), $command);
            $this->assertSame(0600, fileperms($defaultsFile) & 0777);
            $this->assertStringContainsString('password="p\'ass;word"', file_get_contents($defaultsFile));
        } finally {
            unlink($defaultsFile);
        }
    }

    public function test_mysql_dump_command_uses_private_defaults_file_for_credentials(): void
    {
        $service = new TestableBackupService();
        $password = "p'ass;word";
        $databaseConfig = [
            'host' => 'db host',
            'port' => 3307,
            'username' => 'backup user',
            'password' => $password,
            'database' => 'simadis test',
        ];
        $defaultsFile = $service->mysqlDefaultsFile($databaseConfig);
        $this->assertNotFalse($defaultsFile);

        try {
            $command = $service->mysqlDumpCommand(
                '/tmp/mysqldump client',
                $databaseConfig,
                '/tmp/database backup.sql',
                $defaultsFile
            );

            $this->assertStringNotContainsString($password, $command);
            $this->assertStringNotContainsString('--password=', $command);
            $this->assertStringContainsString(escapeshellarg('--defaults-extra-file=' . $defaultsFile), $command);
            $this->assertStringContainsString('password="p\'ass;word"', file_get_contents($defaultsFile));
        } finally {
            unlink($defaultsFile);
        }
    }

    public function test_mysql_backup_fails_without_mysqldump_and_leaves_no_success_shaped_backup(): void
    {
        $this->assertMysqlBackupFailure(null);
    }

    public function test_mysql_backup_fails_when_mysqldump_returns_an_error(): void
    {
        $this->assertMysqlBackupFailure('/bin/false');
    }

    public function test_mysql_backup_accepts_empty_tables_and_creates_a_single_sql_file(): void
    {
        $root = $this->createBackupDirectory();
        $dumpPath = $root . '/fake-mysqldump';
        file_put_contents($dumpPath, "#!/bin/sh\nprintf '%s\\n' 'CREATE TABLE users (id INT);'\n");
        chmod($dumpPath, 0700);

        $service = new TestableBackupService();
        $service->backupDirectory = $root . '/backups';
        $service->mysqldumpPath = $dumpPath;
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.driver' => 'mysql',
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => '3306',
            'database.connections.mysql.username' => 'test',
            'database.connections.mysql.password' => 'test',
            'database.connections.mysql.database' => 'test',
        ]);

        try {
            $backupName = $service->createBackup('sql');

            $this->assertStringEndsWith('.sql', $backupName);
            $this->assertFileExists($service->backupDirectory . '/' . $backupName);
            $this->assertSame(
                "CREATE TABLE users (id INT);\n",
                file_get_contents($service->backupDirectory . '/' . $backupName)
            );
            $this->assertSame([], glob($service->backupDirectory . '/SIMADIS_BACKUP_*/'));
        } finally {
            $this->deleteDirectory($root);
        }
    }

    public function test_mysql_backup_creates_one_sql_file_from_a_valid_dump(): void
    {
        $root = $this->createBackupDirectory();
        $dumpPath = $root . '/fake-mysqldump';
        file_put_contents($dumpPath, "#!/bin/sh\nprintf '%s\\n' 'CREATE TABLE users (id INT);' 'INSERT INTO users VALUES (1);'\n");
        chmod($dumpPath, 0700);

        $service = new TestableBackupService();
        $service->backupDirectory = $root . '/backups';
        $service->mysqldumpPath = $dumpPath;
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.driver' => 'mysql',
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => '3306',
            'database.connections.mysql.username' => 'test',
            'database.connections.mysql.password' => 'test',
            'database.connections.mysql.database' => 'test',
        ]);

        try {
            $backupName = $service->createBackup('sql');
            $backupPath = $service->backupDirectory . '/' . $backupName;

            $this->assertStringEndsWith('.sql', $backupName);
            $this->assertFileExists($backupPath);
            $this->assertSame(
                "CREATE TABLE users (id INT);\nINSERT INTO users VALUES (1);\n",
                file_get_contents($backupPath)
            );
            $this->assertSame([], glob($service->backupDirectory . '/SIMADIS_BACKUP_*/'));
        } finally {
            $this->deleteDirectory($root);
        }
    }

    public function test_mysql_zip_backup_contains_one_sql_file_and_can_be_imported(): void
    {
        $root = $this->createBackupDirectory();
        $dumpPath = $root . '/fake-mysqldump';
        $sql = "CREATE TABLE users (id INT);\nINSERT INTO users VALUES (1);\n";
        file_put_contents($dumpPath, "#!/bin/sh\nprintf '%s' " . escapeshellarg($sql) . "\n");
        chmod($dumpPath, 0700);

        $service = new TestableBackupService();
        $service->backupDirectory = $root . '/backups';
        $service->mysqldumpPath = $dumpPath;
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.driver' => 'mysql',
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => '3306',
            'database.connections.mysql.username' => 'test',
            'database.connections.mysql.password' => 'test',
            'database.connections.mysql.database' => 'test',
        ]);

        try {
            $backupName = $service->createBackup('zip');
            $backupPath = $service->backupDirectory . '/' . $backupName;
            $zip = new \ZipArchive();

            $this->assertTrue($zip->open($backupPath) === true);
            try {
                $this->assertSame(1, $zip->numFiles);
                $this->assertSame('database.sql', $zip->getNameIndex(0));
            } finally {
                $zip->close();
            }

            $this->assertTrue($service->import($backupPath));
            $this->assertSame($sql, $service->importedSql);
        } finally {
            $this->deleteDirectory($root);
        }
    }

    public function test_creates_and_restores_a_single_sqlite_sql_backup(): void
    {
        $root = $this->createBackupDirectory();
        $sourcePath = $root . '/source.sqlite';
        $targetPath = $root . '/target.sqlite';
        $this->createSqliteDatabase($sourcePath, 'source-data');
        $this->createSqliteDatabase($targetPath, 'target-data');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.driver' => 'sqlite',
            'database.connections.sqlite.database' => $sourcePath,
        ]);
        DB::purge('sqlite');

        $service = new TestableBackupService();
        $service->backupDirectory = $root . '/backups';

        try {
            $backupName = $service->createBackup('sql');
            $backupPath = $service->backupDirectory . '/' . $backupName;

            $this->assertStringEndsWith('.sql', $backupName);
            $this->assertFileExists($backupPath);
            $this->assertStringContainsString('INSERT INTO "backup_test"', file_get_contents($backupPath));

            config(['database.connections.sqlite.database' => $targetPath]);
            $this->assertTrue($service->import($backupPath));

            $restored = new \SQLite3($targetPath, SQLITE3_OPEN_READONLY);
            try {
                $this->assertSame('source-data', $restored->querySingle('SELECT value FROM backup_test'));
            } finally {
                $restored->close();
            }
        } finally {
            DB::purge('sqlite');
            $this->deleteDirectory($root);
        }
    }

    public function test_creates_and_restores_sqlite_backup_in_isolated_files(): void
    {
        $root = $this->createBackupDirectory();
        $sourcePath = $root . '/source.sqlite';
        $targetPath = $root . '/target.sqlite';
        $this->createSqliteDatabase($sourcePath, 'source-data');
        $this->createSqliteDatabase($targetPath, 'target-data');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.driver' => 'sqlite',
            'database.connections.sqlite.database' => $sourcePath,
        ]);
        DB::purge('sqlite');

        $service = new TestableBackupService();
        $service->backupDirectory = $root . '/backups';

        try {
            $backupName = $service->createBackup('zip');
            $backupPath = $service->backupDirectory . '/' . $backupName;

            $this->assertFileExists($backupPath);
            $zip = new \ZipArchive();
            $this->assertTrue($zip->open($backupPath) === true);
            try {
                $this->assertSame(1, $zip->numFiles);
                $this->assertSame('database.sql', $zip->getNameIndex(0));
            } finally {
                $zip->close();
            }

            config(['database.connections.sqlite.database' => $targetPath]);
            $this->assertTrue($service->import($backupPath));

            $restored = new \SQLite3($targetPath, SQLITE3_OPEN_READONLY);
            try {
                $this->assertSame('source-data', $restored->querySingle('SELECT value FROM backup_test'));
            } finally {
                $restored->close();
            }
        } finally {
            DB::purge('sqlite');
            $this->deleteDirectory($root);
        }
    }

    public function test_rejects_sqlite_backup_with_invalid_manifest_checksum(): void
    {
        $root = $this->createBackupDirectory();
        $sourcePath = $root . '/source.sqlite';
        $targetPath = $root . '/target.sqlite';
        $this->createSqliteDatabase($sourcePath, 'backup-data');
        $this->createSqliteDatabase($targetPath, 'target-data');
        $backupPath = $root . '/backup';
        mkdir($backupPath, 0700, true);
        copy($sourcePath, $backupPath . '/SIMADIS_DATABASE.sqlite');
        file_put_contents($backupPath . '/manifest.json', json_encode([
            'database_driver' => 'sqlite',
            'sqlite_file' => 'SIMADIS_DATABASE.sqlite',
            'sqlite_checksum' => hash('sha256', 'incorrect checksum'),
        ]));
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.driver' => 'sqlite',
            'database.connections.sqlite.database' => $targetPath,
        ]);
        DB::purge('sqlite');

        $service = new TestableBackupService();

        try {
            $this->assertFalse($service->import($backupPath));

            $target = new \SQLite3($targetPath, SQLITE3_OPEN_READONLY);
            try {
                $this->assertSame('target-data', $target->querySingle('SELECT value FROM backup_test'));
            } finally {
                $target->close();
            }
        } finally {
            DB::purge('sqlite');
            $this->deleteDirectory($root);
        }
    }

    private function createSqliteDatabase(string $path, string $value): void
    {
        $database = new \SQLite3($path);
        try {
            $database->exec('CREATE TABLE backup_test (value TEXT)');
            $statement = $database->prepare('INSERT INTO backup_test (value) VALUES (:value)');
            $statement->bindValue(':value', $value, SQLITE3_TEXT);
            $statement->execute()->finalize();
        } finally {
            $database->close();
        }
    }

    private function createBackupDirectory(): string
    {
        $backupDir = sys_get_temp_dir() . '/simadis_backup_test_' . uniqid('', true);
        mkdir($backupDir, 0700, true);

        return $backupDir;
    }

    private function assertMysqlBackupFailure(?string $mysqldumpPath): void
    {
        $root = $this->createBackupDirectory();
        $service = new TestableBackupService();
        $service->backupDirectory = $root . '/backups';
        $service->mysqldumpPath = $mysqldumpPath;
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.driver' => 'mysql',
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => '3306',
            'database.connections.mysql.username' => 'test',
            'database.connections.mysql.password' => 'test',
            'database.connections.mysql.database' => 'test',
        ]);

        try {
            try {
                $service->createBackup('sql');
                $this->fail('A failed MySQL dump must not be reported as a successful backup.');
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('Backup MySQL gagal', $exception->getMessage());
            }

            $this->assertSame([], glob($service->backupDirectory . '/SIMADIS_BACKUP_*') ?: []);
            $this->assertSame([], glob($service->backupDirectory . '/backup_*.sql') ?: []);
        } finally {
            $this->deleteDirectory($root);
        }
    }

    private function deleteDirectory(string $directory): void
    {
        foreach (array_diff(scandir($directory), ['.', '..']) as $item) {
            $path = $directory . DIRECTORY_SEPARATOR . $item;
            is_dir($path) ? $this->deleteDirectory($path) : unlink($path);
        }

        rmdir($directory);
    }
}

class TestableBackupService extends BackupService
{
    public ?string $importedSql = null;
    public ?string $mysqldumpPath = null;
    public string $backupDirectory;

    public function ensureDirectory(): string
    {
        if (! is_dir($this->backupDirectory)) {
            mkdir($this->backupDirectory, 0700, true);
        }

        return $this->backupDirectory;
    }

    public function mysqlDefaultsFile(array $config): ?string
    {
        return $this->createMysqlDefaultsFile($config);
    }

    public function mysqlImportCommand(string $mysql, array $config, string $sqlPath, string $defaultsFile): string
    {
        return $this->buildMysqlImportCommand($mysql, $config, $sqlPath, $defaultsFile);
    }

    public function mysqlDumpCommand(string $mysqldump, array $config, string $sqlPath, string $defaultsFile): string
    {
        return $this->buildMysqlDumpCommand($mysqldump, $config, $sqlPath, $defaultsFile);
    }

    protected function resolveMysqldumpPath(): ?string
    {
        return $this->mysqldumpPath;
    }

    protected function importSqlFile(string $sqlPath): bool
    {
        if (config('database.connections.' . config('database.default') . '.driver') === 'sqlite') {
            return parent::importSqlFile($sqlPath);
        }

        $this->importedSql = file_get_contents($sqlPath);

        return true;
    }
}
