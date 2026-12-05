<?php
namespace App\Services;

use Illuminate\Support\Facades\Storage;
use ZipArchive;
use Illuminate\Support\Facades\DB;

class BackupService
{
    protected $disk = 'local';
    protected $dir = 'backups';
    protected ?string $resolvedDirectory = null;

    protected function getOsFamily(): string
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return 'windows';
        }

        if (PHP_OS_FAMILY === 'Darwin') {
            return 'mac';
        }

        return 'linux';
    }

    protected function resolveMysqldumpPath(): ?string
    {
        $configured = env('DB_DUMP_PATH');
        $candidates = [];

        if (! empty($configured)) {
            $candidates[] = $configured;
        }

        $osFamily = $this->getOsFamily();
        if ($osFamily === 'windows') {
            $candidates[] = 'C:\\Program Files\\MySQL\\MySQL Server\\bin\\mysqldump.exe';
            $candidates[] = 'C:\\wamp64\\bin\\mysql\\mysql8.0.32\\bin\\mysqldump.exe';
            $candidates[] = 'mysqldump.exe';
        } else {
            $candidates[] = '/usr/bin/mysqldump';
            $candidates[] = '/usr/local/bin/mysqldump';
            $candidates[] = 'mysqldump';
        }

        foreach ($candidates as $candidate) {
            if (empty($candidate)) {
                continue;
            }

            if (PHP_OS_FAMILY === 'Windows') {
                if (file_exists($candidate) && is_executable($candidate)) {
                    return $candidate;
                }
            } else {
                if (is_executable($candidate)) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    protected function createDirectory(string $path): bool
    {
        if (is_dir($path) && is_writable($path)) {
            return true;
        }

        $parent = dirname($path);
        if (! is_dir($parent)) {
            $parentCreated = $this->createDirectory($parent);
            if (! $parentCreated) {
                return false;
            }
        }

        if (! is_dir($parent) || ! is_writable($parent)) {
            return false;
        }

        if (@mkdir($path, 0755, true)) {
            @chmod($path, 0755);
            return is_dir($path) && is_writable($path);
        }

        return is_dir($path) && is_writable($path);
    }

    public function ensureDirectory()
    {
        if ($this->resolvedDirectory && is_dir($this->resolvedDirectory) && is_writable($this->resolvedDirectory)) {
            return $this->resolvedDirectory;
        }

        $candidates = [
            storage_path('app/' . $this->dir),
            public_path('uploads/backup_files'),
            sys_get_temp_dir() . '/absensi_backups',
        ];

        foreach ($candidates as $candidate) {
            if ($this->createDirectory($candidate)) {
                $this->resolvedDirectory = $candidate;
                return $this->resolvedDirectory;
            }
        }

        throw new \RuntimeException('Tidak dapat membuat direktori backup. Periksa izin folder aplikasi.');
    }

    protected function sha256File(string $path): string
    {
        if (! is_file($path)) {
            return 'missing';
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return 'unreadable';
        }

        $hash = hash_init('sha256');
        while (! feof($handle)) {
            $chunk = fread($handle, 1024 * 1024);
            if ($chunk !== false) {
                hash_update($hash, $chunk);
            }
        }
        fclose($handle);

        return hash_final($hash);
    }

    protected function buildMergedSqlFromBackupDirectory(string $backupDir): string
    {
        $manifestPath = $backupDir . '/manifest.json';
        if (is_file($manifestPath)) {
            $manifest = json_decode(file_get_contents($manifestPath), true);
            if (is_array($manifest) && ! empty($manifest['parts'] ?? [])) {
                $sql = '';
                foreach ($manifest['parts'] as $partMeta) {
                    $partName = $partMeta['name'] ?? null;
                    if (! $partName) {
                        continue;
                    }

                    $partPath = $backupDir . '/' . $partName;
                    if (! is_file($partPath)) {
                        continue;
                    }

                    $checksum = $partMeta['checksum'] ?? null;
                    if ($checksum && $this->sha256File($partPath) !== $checksum) {
                        throw new \RuntimeException('Checksum backup SQL gagal validasi: ' . $partName);
                    }

                    $sql .= file_get_contents($partPath);
                }

                return $sql;
            }
        }

        $partFiles = glob($backupDir . '/SIMADIS_PART_*.sql') ?: [];
        sort($partFiles, SORT_NATURAL);
        $merged = '';
        foreach ($partFiles as $partFile) {
            $merged .= file_get_contents($partFile);
        }

        return $merged;
    }

    protected function createMysqlSqlDump(array $dbConfig, string $sqlPath): void
    {
        $mysqldump = $this->resolveMysqldumpPath();
        if ($mysqldump === null) {
            throw new \RuntimeException('Backup MySQL gagal: executable mysqldump tidak tersedia.');
        }

        $defaultsFile = $this->createMysqlDefaultsFile($dbConfig);
        if (! $defaultsFile) {
            throw new \RuntimeException('Backup MySQL gagal: file konfigurasi kredensial sementara tidak dapat dibuat.');
        }

        try {
            $command = $this->buildMysqlDumpCommand($mysqldump, $dbConfig, $sqlPath, $defaultsFile);
            exec($command, $output, $returnVar);
        } finally {
            @unlink($defaultsFile);
        }

        if ($returnVar !== 0 || ! is_file($sqlPath) || filesize($sqlPath) === 0) {
            @unlink($sqlPath);
            throw new \RuntimeException('Backup MySQL gagal: mysqldump tidak menghasilkan file SQL yang valid.');
        }
    }

    protected function createSqliteSqlDump(string $sourcePath, string $sqlPath): bool
    {
        if (! class_exists(\SQLite3::class) || $sourcePath === '' || ! is_file($sourcePath)) {
            return false;
        }

        $database = new \SQLite3($sourcePath, SQLITE3_OPEN_READONLY);
        $output = fopen($sqlPath, 'wb');
        if ($output === false) {
            $database->close();

            return false;
        }

        try {
            if (! $this->writeSql($output, "PRAGMA foreign_keys=OFF;\nBEGIN TRANSACTION;\n")) {
                return false;
            }

            $tables = $database->query(
                "SELECT name, sql FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"
            );
            if ($tables === false) {
                return false;
            }

            while ($table = $tables->fetchArray(SQLITE3_ASSOC)) {
                if (! is_string($table['sql'] ?? null) || trim($table['sql']) === '') {
                    continue;
                }

                if (! $this->writeSql($output, $table['sql'] . ";\n")) {
                    return false;
                }

                $tableName = str_replace('"', '""', $table['name']);
                $rows = $database->query('SELECT * FROM "' . $tableName . '"');
                if ($rows === false) {
                    return false;
                }

                $columnCount = $rows->numColumns();
                while ($row = $rows->fetchArray(SQLITE3_NUM)) {
                    $values = [];
                    for ($index = 0; $index < $columnCount; $index++) {
                        $values[] = $this->sqliteSqlValue($rows->columnType($index), $row[$index] ?? null);
                    }

                    if (! $this->writeSql(
                        $output,
                        'INSERT INTO "' . $tableName . '" VALUES (' . implode(', ', $values) . ");\n"
                    )) {
                        return false;
                    }
                }
            }

            $hasSequence = $database->querySingle(
                "SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'sqlite_sequence'"
            );
            if ($hasSequence) {
                $sequences = $database->query('SELECT name, seq FROM sqlite_sequence');
                while ($sequence = $sequences->fetchArray(SQLITE3_ASSOC)) {
                    $name = \SQLite3::escapeString((string) $sequence['name']);
                    $seq = (int) $sequence['seq'];
                    if (! $this->writeSql(
                        $output,
                        "INSERT INTO sqlite_sequence (name, seq) VALUES ('{$name}', {$seq});\n"
                    )) {
                        return false;
                    }
                }
            }

            $objects = $database->query(
                "SELECT sql FROM sqlite_master
                 WHERE type IN ('index', 'trigger', 'view') AND sql IS NOT NULL
                 ORDER BY CASE type WHEN 'index' THEN 1 WHEN 'trigger' THEN 2 ELSE 3 END, name"
            );
            if ($objects === false) {
                return false;
            }

            while ($object = $objects->fetchArray(SQLITE3_ASSOC)) {
                if (! $this->writeSql($output, $object['sql'] . ";\n")) {
                    return false;
                }
            }

            return $this->writeSql($output, "COMMIT;\nPRAGMA foreign_keys=ON;\n")
                && fflush($output)
                && filesize($sqlPath) > 0;
        } finally {
            fclose($output);
            $database->close();
        }
    }

    protected function sqliteSqlValue(int $type, mixed $value): string
    {
        if ($type === SQLITE3_NULL || $value === null) {
            return 'NULL';
        }

        if ($type === SQLITE3_INTEGER) {
            return (string) (int) $value;
        }

        if ($type === SQLITE3_FLOAT) {
            return sprintf('%.17g', (float) $value);
        }

        if ($type === SQLITE3_BLOB) {
            return "X'" . bin2hex((string) $value) . "'";
        }

        return "'" . \SQLite3::escapeString((string) $value) . "'";
    }

    protected function writeSql($handle, string $contents): bool
    {
        return fwrite($handle, $contents) === strlen($contents);
    }

    public function createBackup($format = 'sql')
    {
        $baseDir = $this->ensureDirectory();
        $connection = config('database.default');
        $backupId = 'SIMADIS_BACKUP_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3));
        $dbConfig = config("database.connections.{$connection}");
        $sqlPath = $baseDir . '/' . $backupId . '.sql';
        $driver = $dbConfig['driver'] ?? null;

        if (($dbConfig['driver'] ?? null) === 'sqlite') {
            $sourcePath = $this->resolveSqlitePath($dbConfig['database'] ?? '');
            if (! $this->createSqliteSqlDump($sourcePath, $sqlPath)) {
                @unlink($sqlPath);
                throw new \RuntimeException('Tidak dapat membuat backup SQL SQLite yang valid.');
            }
        } elseif (in_array($driver, ['mysql', 'mysqli'], true)) {
            $this->createMysqlSqlDump($dbConfig, $sqlPath);
        } else {
            throw new \RuntimeException('Backup otomatis hanya mendukung koneksi MySQL atau SQLite.');
        }

        if ($format === 'zip') {
            $zipName = $baseDir . '/' . $backupId . '.zip';
            try {
                $zip = new ZipArchive();
                if ($zip->open($zipName, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                    throw new \RuntimeException('Tidak dapat membuat arsip ZIP backup.');
                }
                $added = $zip->addFile($sqlPath, 'database.sql');
                $closed = $zip->close();
                if (! $added || ! $closed) {
                    throw new \RuntimeException('Tidak dapat menyimpan isi arsip ZIP backup.');
                }
                if (! is_file($zipName) || filesize($zipName) === 0) {
                    throw new \RuntimeException('Arsip ZIP backup tidak terbentuk dengan benar.');
                }

                @unlink($sqlPath);

                return basename($zipName);
            } catch (\Throwable $exception) {
                @unlink($sqlPath);
                @unlink($zipName);
                throw $exception;
            }
        }

        if (! is_file($sqlPath) || filesize($sqlPath) === 0) {
            @unlink($sqlPath);
            throw new \RuntimeException('File backup SQL tidak terbentuk dengan benar.');
        }

        return basename($sqlPath);
    }

    public function listBackups()
    {
        $baseDir = $this->ensureDirectory();
        $items = [];

        $directories = glob($baseDir . '/SIMADIS_BACKUP_*', GLOB_ONLYDIR) ?: [];
        foreach ($directories as $dir) {
            $items[] = [
                'name' => basename($dir),
                'path' => $dir,
                'size' => $this->calculateDirectorySize($dir),
                'modified' => filemtime($dir),
            ];
        }

        $files = glob($baseDir . '/*') ?: [];
        foreach ($files as $file) {
            if (is_dir($file)) {
                continue;
            }

            $items[] = [
                'name' => basename($file),
                'path' => $file,
                'size' => @filesize($file) ?: 0,
                'modified' => filemtime($file),
            ];
        }

        usort($items, fn ($a, $b) => ($b['modified'] ?? 0) <=> ($a['modified'] ?? 0));

        return $items;
    }

    protected function calculateDirectorySize(string $dir): int
    {
        $total = 0;
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($items as $item) {
            if ($item->isFile()) {
                $total += $item->getSize();
            }
        }

        return $total;
    }

    public function downloadPath($name)
    {
        $path = $this->ensureDirectory() . '/' . $name;
        if (is_dir($path)) {
            $manifestPath = $path . '/manifest.json';
            if (file_exists($manifestPath)) {
                $manifest = json_decode(file_get_contents($manifestPath), true);
                if (is_array($manifest) && ($manifest['database_driver'] ?? null) === 'sqlite') {
                    $sqliteFile = $manifest['sqlite_file'] ?? null;
                    $sqlitePath = is_string($sqliteFile) && basename($sqliteFile) === $sqliteFile
                        ? $path . '/' . $sqliteFile
                        : null;
                    if (
                        $sqlitePath
                        && is_file($sqlitePath)
                        && ($manifest['sqlite_checksum'] ?? null) === $this->sha256File($sqlitePath)
                    ) {
                        $sqlPath = $path . '/SIMADIS_DATABASE.sql';
                        return $this->createSqliteSqlDump($sqlitePath, $sqlPath) ? $sqlPath : null;
                    }
                }

                if (is_array($manifest['parts'] ?? null)) {
                    try {
                        $sql = $this->buildMergedSqlFromBackupDirectory($path);
                    } catch (\RuntimeException) {
                        return null;
                    }

                    if ($sql !== '') {
                        $mergedPath = $path . '/SIMADIS_DATABASE.sql';
                        if (file_put_contents($mergedPath, $sql) === strlen($sql)) {
                            return $mergedPath;
                        }
                    }
                }
            }

            $parts = glob($path . '/SIMADIS_PART_*.sql') ?: [];
            if (! empty($parts)) {
                sort($parts, SORT_NATURAL);
                $mergedSql = '';
                foreach ($parts as $part) {
                    $contents = file_get_contents($part);
                    if (! is_string($contents)) {
                        return null;
                    }
                    $mergedSql .= $contents;
                }

                $mergedPath = $path . '/SIMADIS_DATABASE.sql';
                return file_put_contents($mergedPath, $mergedSql) === strlen($mergedSql)
                    ? $mergedPath
                    : null;
            }

            return null;
        }

        return file_exists($path) ? $path : null;
    }

    public function delete($name)
    {
        $path = $this->ensureDirectory() . '/' . $name;
        if (is_dir($path)) {
            $this->deleteDirectory($path);
            return true;
        }

        if (file_exists($path)) {
            return unlink($path);
        }

        return false;
    }

    public function import(string $filePath): bool
    {
        if (! file_exists($filePath)) {
            return false;
        }

        if (is_dir($filePath)) {
            return $this->restoreBackupDirectory($filePath);
        }

        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        if ($extension === 'json') {
            $dir = dirname($filePath);
            return $this->restoreBackupDirectory($dir);
        }
        if (in_array($extension, ['sqlite', 'db'], true) || $this->hasSqliteHeader($filePath)) {
            return $this->importSqliteFile($filePath);
        }

        if ($extension === 'zip') {
            $extractDir = sys_get_temp_dir() . '/backup_import_' . uniqid();
            if (! mkdir($extractDir, 0755, true) && ! is_dir($extractDir)) {
                return false;
            }

            $zip = new ZipArchive();
            if ($zip->open($filePath) !== true) {
                $this->deleteDirectory($extractDir);
                return false;
            }

            try {
                if (! $zip->extractTo($extractDir)) {
                    return false;
                }

                $manifestPath = $extractDir . '/manifest.json';
                if (is_file($manifestPath)) {
                    return $this->restoreBackupDirectory($extractDir);
                }

                $sqlFiles = glob($extractDir . '/*.sql');
                if (! empty($sqlFiles)) {
                    usort($sqlFiles, fn ($a, $b) => filemtime($b) <=> filemtime($a));
                    return $this->hasSqliteHeader($sqlFiles[0])
                        ? $this->importSqliteFile($sqlFiles[0])
                        : $this->importSqlFile($sqlFiles[0]);
                }

                $sqliteFiles = array_merge(
                    glob($extractDir . '/*.sqlite') ?: [],
                    glob($extractDir . '/*.db') ?: []
                );
                if (! empty($sqliteFiles)) {
                    usort($sqliteFiles, fn ($a, $b) => filemtime($b) <=> filemtime($a));
                    return $this->importSqliteFile($sqliteFiles[0]);
                }

                return false;
            } finally {
                $zip->close();
                $this->deleteDirectory($extractDir);
            }
        }

        return $this->importSqlFile($filePath);
    }

    protected function restoreBackupDirectory(string $backupDir): bool
    {
        $manifestPath = $backupDir . '/manifest.json';
        if (! is_file($manifestPath)) {
            $sqlFiles = glob($backupDir . '/*.sql');
            if (empty($sqlFiles)) {
                return false;
            }

            usort($sqlFiles, fn ($a, $b) => filemtime($b) <=> filemtime($a));
            return $this->importSqlFile($sqlFiles[0]);
        }

        $manifest = json_decode(file_get_contents($manifestPath), true);
        if (is_array($manifest) && ($manifest['database_driver'] ?? null) === 'sqlite') {
            $sqliteFile = $manifest['sqlite_file'] ?? null;
            if (! is_string($sqliteFile) || basename($sqliteFile) !== $sqliteFile) {
                return false;
            }

            $sqlitePath = $backupDir . '/' . $sqliteFile;
            $checksum = $manifest['sqlite_checksum'] ?? null;
            if (! is_file($sqlitePath) || ! is_string($checksum) || $this->sha256File($sqlitePath) !== $checksum) {
                return false;
            }

            return $this->importSqliteFile($sqlitePath);
        }

        if (! is_array($manifest) || empty($manifest['parts'] ?? [])) {
            return false;
        }

        foreach ($manifest['parts'] as $partMeta) {
            $partName = $partMeta['name'] ?? null;
            if (! $partName) {
                return false;
            }

            $partPath = $backupDir . '/' . $partName;
            if (! is_file($partPath)) {
                return false;
            }

            $checksum = $partMeta['checksum'] ?? null;
            if ($checksum && $this->sha256File($partPath) !== $checksum) {
                return false;
            }
        }

        $mergedSql = $this->buildMergedSqlFromBackupDirectory($backupDir);
        $tempSql = sys_get_temp_dir() . '/simadis_backup_restore_' . uniqid('', true) . '.sql';
        file_put_contents($tempSql, $mergedSql);

        $result = $this->hasSqliteHeader($tempSql)
            ? $this->importSqliteFile($tempSql)
            : $this->importSqlFile($tempSql);
        @unlink($tempSql);

        return $result;
    }

    protected function resolveSqlitePath(string $path): string
    {
        if ($path === '' || $path === ':memory:' || str_starts_with($path, 'file:')) {
            return '';
        }

        if (str_starts_with($path, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\\\\\/]/', $path)) {
            return $path;
        }

        return database_path($path);
    }

    protected function createSqliteBackup(string $sourcePath, string $destinationPath): bool
    {
        if (! class_exists(\SQLite3::class) || $sourcePath === '' || ! is_file($sourcePath)) {
            return false;
        }

        $source = new \SQLite3($sourcePath, SQLITE3_OPEN_READONLY);
        $destination = new \SQLite3($destinationPath);

        try {
            return $source->backup($destination) && $this->isValidSqliteDatabase($destination);
        } finally {
            $source->close();
            $destination->close();
        }
    }

    protected function importSqliteFile(string $sourcePath): bool
    {
        $connection = config('database.default');
        $dbConfig = config("database.connections.{$connection}");
        if (($dbConfig['driver'] ?? null) !== 'sqlite' || ! class_exists(\SQLite3::class)) {
            return false;
        }

        $databasePath = $dbConfig['database'] ?? '';
        if ($databasePath === '' || $databasePath === ':memory:' || str_starts_with($databasePath, 'file:')) {
            return false;
        }

        if (! $this->isValidSqliteFile($sourcePath)) {
            return false;
        }

        $targetPath = $this->resolveSqlitePath($databasePath);
        $targetDirectory = dirname($targetPath);
        if (! is_dir($targetDirectory) || ! is_writable($targetDirectory) || is_link($targetPath)) {
            return false;
        }

        $stagingPath = $targetPath . '.restore-' . uniqid('', true);
        if (! copy($sourcePath, $stagingPath) || ! $this->isValidSqliteFile($stagingPath)) {
            @unlink($stagingPath);
            return false;
        }

        return $this->replaceSqliteDatabase($stagingPath, $targetPath, $connection);
    }

    protected function importSqliteSqlFile(string $sqlPath): bool
    {
        if (! is_file($sqlPath) || ! class_exists(\SQLite3::class)) {
            return false;
        }

        $connection = config('database.default');
        $dbConfig = config("database.connections.{$connection}");
        if (($dbConfig['driver'] ?? null) !== 'sqlite') {
            return false;
        }

        $databasePath = $dbConfig['database'] ?? '';
        if ($databasePath === '' || $databasePath === ':memory:' || str_starts_with($databasePath, 'file:')) {
            return false;
        }

        $targetPath = $this->resolveSqlitePath($databasePath);
        $targetDirectory = dirname($targetPath);
        if (! is_dir($targetDirectory) || ! is_writable($targetDirectory) || is_link($targetPath)) {
            return false;
        }

        $stagingPath = $targetPath . '.restore-' . uniqid('', true);
        $database = new \SQLite3($stagingPath);
        $valid = false;
        try {
            $sql = file_get_contents($sqlPath);
            $valid = is_string($sql)
                && $sql !== ''
                && $database->exec($sql)
                && $this->isValidSqliteDatabase($database);
        } finally {
            $database->close();
        }

        if (! $valid || ! $this->isValidSqliteFile($stagingPath)) {
            @unlink($stagingPath);
            return false;
        }

        return $this->replaceSqliteDatabase($stagingPath, $targetPath, $connection);
    }

    protected function replaceSqliteDatabase(string $stagingPath, string $targetPath, string $connection): bool
    {
        DB::purge($connection);
        @unlink($targetPath . '-wal');
        @unlink($targetPath . '-shm');

        if (! rename($stagingPath, $targetPath)) {
            @unlink($stagingPath);
            return false;
        }

        return true;
    }

    protected function isValidSqliteFile(string $path): bool
    {
        if (! $this->hasSqliteHeader($path) || ! class_exists(\SQLite3::class)) {
            return false;
        }

        $database = new \SQLite3($path, SQLITE3_OPEN_READONLY);
        try {
            return $this->isValidSqliteDatabase($database);
        } finally {
            $database->close();
        }
    }

    protected function isValidSqliteDatabase(\SQLite3 $database): bool
    {
        return $database->querySingle('PRAGMA integrity_check') === 'ok';
    }

    protected function hasSqliteHeader(string $path): bool
    {
        if (! is_file($path)) {
            return false;
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }

        $header = fread($handle, 16);
        fclose($handle);

        return $header === "SQLite format 3\0";
    }

    protected function importSqlFile(string $sqlPath): bool
    {
        if (! is_file($sqlPath)) {
            return false;
        }

        $connection = config('database.default');
        $dbConfig = config("database.connections.{$connection}");
        if (($dbConfig['driver'] ?? null) === 'sqlite') {
            return $this->importSqliteSqlFile($sqlPath);
        }

        $mysql = $this->resolveMysqlClientPath();

        if (! $mysql) {
            return false;
        }

        $defaultsFile = $this->createMysqlDefaultsFile($dbConfig);
        if (! $defaultsFile) {
            return false;
        }

        try {
            $command = $this->buildMysqlImportCommand($mysql, $dbConfig, $sqlPath, $defaultsFile);

            exec($command . ' 2>&1', $output, $returnVar);

            return $returnVar === 0;
        } finally {
            @unlink($defaultsFile);
        }
    }

    protected function createMysqlDefaultsFile(array $dbConfig): ?string
    {
        $defaultsFile = tempnam(sys_get_temp_dir(), 'simadis_mysql_');
        if ($defaultsFile === false) {
            return null;
        }

        $options = [
            'host' => $dbConfig['host'] ?? '127.0.0.1',
            'user' => $dbConfig['username'] ?? 'root',
        ];
        if (! empty($dbConfig['unix_socket'])) {
            $options['socket'] = $dbConfig['unix_socket'];
        }
        if (isset($dbConfig['port'])) {
            $options['port'] = (string) $dbConfig['port'];
        }
        if (isset($dbConfig['password']) && $dbConfig['password'] !== '') {
            $options['password'] = $dbConfig['password'];
        }

        $contents = "[client]\n";
        foreach ($options as $name => $value) {
            $escapedValue = str_replace(
                ["\\", '"', "\n", "\r"],
                ["\\\\", '\\"', '\\n', '\\r'],
                (string) $value
            );
            $contents .= $name . '="' . $escapedValue . '"' . "\n";
        }

        if (file_put_contents($defaultsFile, $contents) !== strlen($contents) || ! chmod($defaultsFile, 0600)) {
            @unlink($defaultsFile);

            return null;
        }

        return $defaultsFile;
    }

    protected function buildMysqlImportCommand(string $mysql, array $dbConfig, string $sqlPath, string $defaultsFile): string
    {
        return implode(' ', [
            escapeshellarg($mysql),
            escapeshellarg('--defaults-extra-file=' . $defaultsFile),
            escapeshellarg($dbConfig['database'] ?? ''),
            '<',
            escapeshellarg($sqlPath),
        ]);
    }

    protected function buildMysqlDumpCommand(string $mysqldump, array $dbConfig, string $sqlPath, string $defaultsFile): string
    {
        return implode(' ', [
            escapeshellarg($mysqldump),
            escapeshellarg('--defaults-extra-file=' . $defaultsFile),
            '--single-transaction',
            '--quick',
            '--routines',
            '--events',
            escapeshellarg($dbConfig['database'] ?? ''),
            '2>&1',
            '>',
            escapeshellarg($sqlPath),
        ]);
    }

    protected function resolveMysqlClientPath(): ?string
    {
        $configured = env('DB_CLIENT_PATH');
        $candidates = [];

        if (! empty($configured)) {
            $candidates[] = $configured;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $candidates[] = 'C:\\Program Files\\MySQL\\MySQL Server\\bin\\mysql.exe';
            $candidates[] = 'mysql.exe';
        } else {
            $candidates[] = '/usr/bin/mysql';
            $candidates[] = '/usr/local/bin/mysql';
            $candidates[] = 'mysql';
        }

        foreach ($candidates as $candidate) {
            if (empty($candidate)) {
                continue;
            }

            if (PHP_OS_FAMILY === 'Windows') {
                if (file_exists($candidate) && is_executable($candidate)) {
                    return $candidate;
                }
            } else {
                if (is_executable($candidate)) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    protected function deleteDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $items = array_diff(scandir($dir), ['.', '..']);
        foreach ($items as $item) {
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                $this->deleteDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($dir);
    }
}
