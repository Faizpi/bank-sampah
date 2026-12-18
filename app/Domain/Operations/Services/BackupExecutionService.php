<?php

declare(strict_types=1);

namespace App\Domain\Operations\Services;

use App\Authorization\PermissionChecker;
use App\Domain\AuditReconciliation\Services\AuditLogger;
use App\Domain\Operations\Enums\BackupStatus;
use App\Domain\Operations\Models\BackupLog;
use App\Models\User;
use App\Support\Auth\AdminReauthentication;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PDO;
use RuntimeException;
use ZipArchive;

final readonly class BackupExecutionService
{
    public const DISK = 'media_private';

    public const DIRECTORY = 'drp-backups';

    public function __construct(
        private PermissionChecker $permissions,
        private BackupLifecycleService $lifecycle,
        private AuditLogger $audit,
        private AdminReauthentication $reauth,
    ) {}

    public function createBackupPair(User $actor, string $password, int $retentionDays = 30, ?string $correlationId = null): BackupLog
    {
        if (! $this->permissions->allows($actor, 'backup.run')) {
            throw new AuthorizationException('Anda tidak memiliki izin membuat cadangan.');
        }
        $this->reauth->confirm($actor, $password);

        $retentionDays = max(1, min(365, $retentionDays));
        $correlationId ??= (string) Str::uuid();
        $stamp = now('Asia/Jakarta')->format('Ymd-His').'-'.strtolower(Str::random(4));
        $databaseAlias = 'drp-db-'.$stamp.'.sql';
        $mediaAlias = 'drp-media-'.$stamp.'.zip';
        $disk = Storage::disk(self::DISK);
        $disk->makeDirectory(self::DIRECTORY);

        $dbRelPath = self::DIRECTORY.'/'.$databaseAlias;
        $mediaRelPath = self::DIRECTORY.'/'.$mediaAlias;
        $dbFullPath = $disk->path($dbRelPath);
        $mediaFullPath = $disk->path($mediaRelPath);

        $sqlDump = $this->dumpDatabase();
        if (file_put_contents($dbFullPath, $sqlDump) === false) {
            throw new RuntimeException('Gagal menulis berkas cadangan basis data.');
        }

        $this->archivePrivateMedia($mediaFullPath);

        $dbSha = hash_file('sha256', $dbFullPath);
        $mediaSha = hash_file('sha256', $mediaFullPath);
        $dbSize = filesize($dbFullPath);
        $mediaSize = filesize($mediaFullPath);
        if (! is_string($dbSha) || ! is_string($mediaSha) || ! is_int($dbSize) || $dbSize < 1 || ! is_int($mediaSize) || $mediaSize < 1) {
            throw new RuntimeException('Gagal menghitung integritas SHA-256 berkas cadangan.');
        }

        $backup = $this->lifecycle->request(new BackupRequest(
            actor: $actor,
            artifacts: new BackupArtifactPair(
                database: new BackupArtifact($databaseAlias, $dbSha, $dbSize),
                media: new BackupArtifact($mediaAlias, $mediaSha, $mediaSize),
            ),
            retentionUntil: CarbonImmutable::now()->addDays($retentionDays),
            operatorKey: 'drp-auto-'.Str::uuid()->toString(),
            correlationId: $correlationId,
        ));
        $this->lifecycle->markProcessing($actor, $backup, $correlationId);
        $this->lifecycle->markSucceeded($actor, $backup, $correlationId);

        return $backup->fresh();
    }

    /** @return array{exists: bool, database_ok: bool, media_ok: bool, database_actual_sha256: ?string, media_actual_sha256: ?string, message: string} */
    public function verifyIntegrity(User $actor, BackupLog $backup): array
    {
        if (! $this->permissions->allows($actor, 'backup.view')) {
            throw new AuthorizationException('Anda tidak memiliki izin memeriksa cadangan.');
        }

        $dbPath = $this->artifactFullPath($backup->database_location_alias);
        $mediaPath = $this->artifactFullPath($backup->media_location_alias);
        $dbExists = $dbPath !== null && is_file($dbPath);
        $mediaExists = $mediaPath !== null && is_file($mediaPath);

        if (! $dbExists || ! $mediaExists) {
            return [
                'exists' => false,
                'database_ok' => false,
                'media_ok' => false,
                'database_actual_sha256' => $dbExists ? (hash_file('sha256', $dbPath) ?: null) : null,
                'media_actual_sha256' => $mediaExists ? (hash_file('sha256', $mediaPath) ?: null) : null,
                'message' => 'Berkas fisik cadangan tidak ditemukan di penyimpanan lokal (kemungkinan cadangan dicatat secara eksternal/manual).',
            ];
        }

        $actualDb = (string) hash_file('sha256', $dbPath);
        $actualMedia = (string) hash_file('sha256', $mediaPath);
        $dbOk = hash_equals((string) $backup->database_sha256, $actualDb);
        $mediaOk = hash_equals((string) $backup->media_sha256, $actualMedia);

        return [
            'exists' => true,
            'database_ok' => $dbOk,
            'media_ok' => $mediaOk,
            'database_actual_sha256' => $actualDb,
            'media_actual_sha256' => $actualMedia,
            'message' => $dbOk && $mediaOk
                ? 'Integritas SHA-256 cocok untuk basis data dan arsip media.'
                : 'Peringatan: nilai SHA-256 tidak cocok dengan catatan cadangan!',
        ];
    }

    public function hasLocalArtifacts(BackupLog $backup): bool
    {
        $dbPath = $this->artifactFullPath($backup->database_location_alias);
        $mediaPath = $this->artifactFullPath($backup->media_location_alias);

        return $dbPath !== null && is_file($dbPath) && $mediaPath !== null && is_file($mediaPath);
    }

    public function artifactFullPath(string $alias): ?string
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{2,79}$/', $alias) !== 1 || str_contains($alias, '..')) {
            return null;
        }

        return Storage::disk(self::DISK)->path(self::DIRECTORY.'/'.$alias);
    }

    /** @return array{tables_restored: int, media_files_restored: int, evidence_reference: string} */
    public function restoreFromBackup(User $actor, BackupLog $backup, string $password, ?string $correlationId = null): array
    {
        if (! $this->permissions->allows($actor, 'backup.restore')) {
            throw new AuthorizationException('Anda tidak memiliki izin memulihkan cadangan.');
        }
        $this->reauth->confirm($actor, $password);

        if ($backup->status !== BackupStatus::Succeeded) {
            throw ValidationException::withMessages(['restore' => 'Hanya cadangan berstatus selesai yang dapat dipulihkan.']);
        }

        $integrity = $this->verifyIntegrity($actor, $backup);
        if (! $integrity['exists'] || ! $integrity['database_ok'] || ! $integrity['media_ok']) {
            throw ValidationException::withMessages(['restore' => $integrity['message']]);
        }

        $dbPath = (string) $this->artifactFullPath($backup->database_location_alias);
        $mediaPath = (string) $this->artifactFullPath($backup->media_location_alias);
        $sqlContent = file_get_contents($dbPath);
        if (! is_string($sqlContent) || trim($sqlContent) === '') {
            throw ValidationException::withMessages(['restore' => 'Berkas SQL cadangan kosong atau tidak dapat dibaca.']);
        }

        $snapshot = $backup->only([
            'backup_pair_uuid', 'initiated_by', 'operator_key', 'request_payload_hash', 'status',
            'database_location_alias', 'media_location_alias', 'database_sha256', 'media_sha256',
            'database_size_bytes', 'media_size_bytes', 'retention_until', 'started_at', 'finished_at',
        ]);

        $tablesRestored = $this->executeSqlRestore($sqlContent);
        $mediaRestored = $this->restoreMediaArchive($mediaPath);

        // Ensure the restored backup_logs table contains the backup record so verification & audit stay traceable.
        $restoredBackup = BackupLog::query()->where('backup_pair_uuid', $snapshot['backup_pair_uuid'])->first();
        if ($restoredBackup === null) {
            $restoredBackup = new BackupLog;
            $restoredBackup->forceFill([
                'backup_pair_uuid' => $snapshot['backup_pair_uuid'],
                'initiated_by' => $actor->id,
                'operator_key' => $snapshot['operator_key'],
                'request_payload_hash' => $snapshot['request_payload_hash'],
                'status' => BackupStatus::Succeeded,
                'database_location_alias' => $snapshot['database_location_alias'],
                'media_location_alias' => $snapshot['media_location_alias'],
                'database_sha256' => $snapshot['database_sha256'],
                'media_sha256' => $snapshot['media_sha256'],
                'database_size_bytes' => $snapshot['database_size_bytes'],
                'media_size_bytes' => $snapshot['media_size_bytes'],
                'retention_until' => $snapshot['retention_until'],
                'started_at' => $snapshot['started_at'],
                'finished_at' => $snapshot['finished_at'],
            ])->save();
        }

        $correlationId ??= (string) Str::uuid();
        $evidenceRef = rtrim(strtr(base64_encode(hash('sha256', $backup->database_sha256.':'.$backup->media_sha256.':'.$correlationId, true)), '+/', '-_'), '=');
        $targetAlias = 'verify-drp-'.now('Asia/Jakarta')->format('YmdHis');

        $freshActor = User::query()->find($actor->id) ?? $actor;
        $this->lifecycle->recordRestoreVerification(
            actor: $freshActor,
            backup: $restoredBackup,
            verificationTargetAlias: $targetAlias,
            evidenceReference: $evidenceRef,
            passed: true,
            correlationId: $correlationId,
        );

        return [
            'tables_restored' => $tablesRestored,
            'media_files_restored' => $mediaRestored,
            'evidence_reference' => $evidenceRef,
        ];
    }

    /** @return array{tables_restored: int, sha256: string} */
    public function restoreFromUploadedSql(User $actor, string $sqlContent, string $password, ?string $correlationId = null): array
    {
        if (! $this->permissions->allows($actor, 'backup.restore')) {
            throw new AuthorizationException('Anda tidak memiliki izin memulihkan basis data.');
        }
        $this->reauth->confirm($actor, $password);

        if (trim($sqlContent) === '' || (! preg_match('/CREATE\s+TABLE/i', $sqlContent) && ! preg_match('/INSERT\s+INTO/i', $sqlContent))) {
            throw ValidationException::withMessages(['restoreSqlFile' => 'Berkas SQL tidak valid atau tidak memuat definisi tabel/data.']);
        }

        $sha256 = hash('sha256', $sqlContent);
        $tablesRestored = $this->executeSqlRestore($sqlContent);

        $freshActor = User::query()->find($actor->id);
        if ($freshActor instanceof User) {
            $this->audit->record(
                $freshActor,
                'operations.backup.sql_restored',
                $freshActor,
                [],
                ['sql_sha256' => $sha256, 'tables_restored' => $tablesRestored],
                $correlationId ?? (string) Str::uuid(),
            );
        }

        return [
            'tables_restored' => $tablesRestored,
            'sha256' => $sha256,
        ];
    }

    private function dumpDatabase(): string
    {
        $driver = DB::getDriverName();
        $pdo = DB::connection()->getPdo();

        if ($driver === 'sqlite') {
            return $this->dumpSqlite($pdo);
        }

        return $this->dumpMysql($pdo);
    }

    private function dumpMysql(PDO $pdo): string
    {
        $lines = [
            '-- Bank Sampah Digital Sindangheula DRP SQL Backup',
            '-- Generated at: '.now('Asia/Jakarta')->toIso8601String(),
            'SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";',
            'SET FOREIGN_KEY_CHECKS = 0;',
            '',
        ];

        $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            $tableName = (string) $table;
            $lines[] = "DROP TABLE IF EXISTS `{$tableName}`;";
            $createRow = $pdo->query("SHOW CREATE TABLE `{$tableName}`")->fetch(PDO::FETCH_NUM);
            if (is_array($createRow) && isset($createRow[1])) {
                $lines[] = $createRow[1].';';
            }

            $rows = $pdo->query("SELECT * FROM `{$tableName}`")->fetchAll(PDO::FETCH_ASSOC);
            if ($rows !== []) {
                $columns = array_map(static fn (string $col): string => "`{$col}`", array_keys($rows[0]));
                $colList = implode(', ', $columns);
                foreach (array_chunk($rows, 100) as $chunk) {
                    $valueGroups = [];
                    foreach ($chunk as $row) {
                        $vals = [];
                        foreach ($row as $value) {
                            if ($value === null) {
                                $vals[] = 'NULL';
                            } elseif (is_int($value) || is_float($value)) {
                                $vals[] = (string) $value;
                            } else {
                                $vals[] = $pdo->quote((string) $value);
                            }
                        }
                        $valueGroups[] = '('.implode(', ', $vals).')';
                    }
                    $lines[] = "INSERT INTO `{$tableName}` ({$colList}) VALUES ".implode(",\n", $valueGroups).';';
                }
            }
            $lines[] = '';
        }

        $triggers = $pdo->query('SHOW TRIGGERS')->fetchAll(PDO::FETCH_ASSOC);
        if ($triggers !== []) {
            $lines[] = 'DELIMITER $$';
            foreach ($triggers as $trigger) {
                $name = (string) $trigger['Trigger'];
                $timing = (string) $trigger['Timing'];
                $event = (string) $trigger['Event'];
                $tbl = (string) $trigger['Table'];
                $stmt = (string) $trigger['Statement'];
                $lines[] = "DROP TRIGGER IF EXISTS `{$name}`$$";
                $lines[] = "CREATE TRIGGER `{$name}` {$timing} {$event} ON `{$tbl}` FOR EACH ROW {$stmt}$$";
            }
            $lines[] = 'DELIMITER ;';
            $lines[] = '';
        }

        $lines[] = 'SET FOREIGN_KEY_CHECKS = 1;';

        return implode("\n", $lines)."\n";
    }

    private function dumpSqlite(PDO $pdo): string
    {
        $lines = [
            '-- Bank Sampah Digital Sindangheula DRP SQLite Backup',
            'PRAGMA foreign_keys = OFF;',
            '',
        ];

        $tables = $pdo->query("SELECT name, sql FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($tables as $table) {
            $name = (string) $table['name'];
            $lines[] = 'DROP TABLE IF EXISTS "'.$name.'";';
            $lines[] = ((string) $table['sql']).';';

            $rows = $pdo->query('SELECT * FROM "'.$name.'"')->fetchAll(PDO::FETCH_ASSOC);
            if ($rows !== []) {
                $columns = array_map(static fn (string $col): string => '"'.$col.'"', array_keys($rows[0]));
                $colList = implode(', ', $columns);
                foreach ($rows as $row) {
                    $vals = [];
                    foreach ($row as $value) {
                        if ($value === null) {
                            $vals[] = 'NULL';
                        } elseif (is_int($value) || is_float($value)) {
                            $vals[] = (string) $value;
                        } else {
                            $vals[] = $pdo->quote((string) $value);
                        }
                    }
                    $lines[] = 'INSERT INTO "'.$name.'" ('.$colList.') VALUES ('.implode(', ', $vals).');';
                }
            }
            $lines[] = '';
        }

        $indexes = $pdo->query("SELECT name, sql FROM sqlite_master WHERE type = 'index' AND sql IS NOT NULL ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($indexes as $idx) {
            $name = (string) $idx['name'];
            $lines[] = 'DROP INDEX IF EXISTS "'.$name.'";';
            $lines[] = ((string) $idx['sql']).';';
        }

        $triggers = $pdo->query("SELECT name, sql FROM sqlite_master WHERE type = 'trigger' AND sql IS NOT NULL ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
        if ($triggers !== []) {
            $lines[] = 'DELIMITER $$';
            foreach ($triggers as $trg) {
                $name = (string) $trg['name'];
                $lines[] = 'DROP TRIGGER IF EXISTS "'.$name.'"$$';
                $lines[] = ((string) $trg['sql']).'$$';
            }
            $lines[] = 'DELIMITER ;';
        }

        $lines[] = 'PRAGMA foreign_keys = ON;';

        return implode("\n", $lines)."\n";
    }

    private function archivePrivateMedia(string $zipPath): void
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat arsip media ZIP.');
        }

        $disk = Storage::disk(self::DISK);
        $files = [];
        foreach ($disk->allFiles() as $relativePath) {
            if (str_starts_with($relativePath, self::DIRECTORY.'/') || str_starts_with($relativePath, 'exports/.tmp/')) {
                continue;
            }
            $full = $disk->path($relativePath);
            if (is_file($full)) {
                $zip->addFile($full, 'media/'.$relativePath);
                $files[] = [
                    'path' => $relativePath,
                    'size' => filesize($full) ?: 0,
                    'sha256' => hash_file('sha256', $full) ?: '',
                ];
            }
        }

        $manifest = json_encode([
            'generated_at' => now('Asia/Jakarta')->toIso8601String(),
            'file_count' => count($files),
            'files' => $files,
        ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        $zip->addFromString('manifest.json', $manifest);
        $zip->close();
    }

    private function restoreMediaArchive(string $zipPath): int
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Gagal membuka arsip media ZIP.');
        }

        $disk = Storage::disk(self::DISK);
        $restored = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->getNameIndex($i);
            if (! is_string($entry) || ! str_starts_with($entry, 'media/') || str_ends_with($entry, '/')) {
                continue;
            }
            $relative = substr($entry, 6);
            if ($relative === '' || str_contains($relative, '..') || str_starts_with($relative, '/') || str_starts_with($relative, self::DIRECTORY.'/')) {
                continue;
            }
            $contents = $zip->getFromIndex($i);
            if (is_string($contents)) {
                $disk->put($relative, $contents);
                $restored++;
            }
        }
        $zip->close();

        return $restored;
    }

    private function executeSqlRestore(string $sqlContent): int
    {
        $pdo = DB::connection()->getPdo();
        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys = OFF;');
            $pdo->exec('PRAGMA defer_foreign_keys = ON;');
            $remaining = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
            // Drop tables iteratively so FK-referencing child tables are removed before parent tables even inside SQLite test transactions.
            for ($pass = 0; $pass < 15 && $remaining !== []; $pass++) {
                $next = [];
                foreach ($remaining as $tbl) {
                    try {
                        $pdo->exec('DROP TABLE IF EXISTS "'.$tbl.'";');
                    } catch (\Throwable) {
                        $next[] = $tbl;
                    }
                }
                if (count($next) === count($remaining)) {
                    break;
                }
                $remaining = $next;
            }
            $deferredInserts = [];
            $deferredTriggers = [];
            foreach ($this->splitSqlStatements($sqlContent) as $statement) {
                if (preg_match('/^(START TRANSACTION|BEGIN|COMMIT|SET\s+SQL_MODE|SET\s+time_zone|PRAGMA\s+foreign_keys|DROP\s+TABLE)/i', $statement)) {
                    continue;
                }
                if (preg_match('/^INSERT\s+INTO/i', $statement)) {
                    $deferredInserts[] = $statement;

                    continue;
                }
                if (preg_match('/^(DROP\s+TRIGGER|CREATE\s+TRIGGER)/i', $statement)) {
                    $deferredTriggers[] = $statement;

                    continue;
                }
                $pdo->exec($statement);
            }
            // Insert rows iteratively so parent rows are created before FK child rows even when PRAGMA foreign_keys cannot be toggled mid-transaction.
            for ($pass = 0; $pass < 15 && $deferredInserts !== []; $pass++) {
                $next = [];
                foreach ($deferredInserts as $stmt) {
                    try {
                        $pdo->exec($stmt);
                    } catch (\Throwable) {
                        $next[] = $stmt;
                    }
                }
                if (count($next) === count($deferredInserts)) {
                    $pdo->exec($next[0]);
                }
                $deferredInserts = $next;
            }
            foreach ($deferredTriggers as $triggerStmt) {
                $pdo->exec($triggerStmt);
            }
            $pdo->exec('PRAGMA foreign_keys = ON;');

            return count($pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN));
        }

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0;');
        try {
            $existingTables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($existingTables as $table) {
                $pdo->exec("DROP TABLE IF EXISTS `{$table}`;");
            }
            foreach ($this->splitSqlStatements($sqlContent) as $statement) {
                if (preg_match('/^(START TRANSACTION|COMMIT)\b/i', $statement)) {
                    continue;
                }
                $pdo->exec($statement);
            }
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1;');
        }

        return count($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN));
    }

    /** @return list<string> */
    private function splitSqlStatements(string $sql): array
    {
        $statements = [];
        $delimiter = ';';
        $buffer = '';
        $inSingle = false;
        $inDouble = false;
        $inBacktick = false;
        $inBlockComment = false;

        $lines = preg_split("/\r\n|\n|\r/", $sql) ?: [];
        foreach ($lines as $line) {
            $trimmed = ltrim($line);
            if (! $inSingle && ! $inDouble && ! $inBacktick && ! $inBlockComment) {
                if (preg_match('/^DELIMITER\s+(\S+)\s*$/i', $trimmed, $match) === 1) {
                    $delimiter = $match[1];

                    continue;
                }
                if ($trimmed === '' || str_starts_with($trimmed, '-- ') || $trimmed === '--' || str_starts_with($trimmed, '#')) {
                    continue;
                }
            }

            $len = strlen($line);
            $delimLen = strlen($delimiter);
            for ($i = 0; $i < $len; $i++) {
                $ch = $line[$i];
                $next = $i + 1 < $len ? $line[$i + 1] : '';

                if ($inBlockComment) {
                    $buffer .= $ch;
                    if ($ch === '*' && $next === '/') {
                        $buffer .= '/';
                        $i++;
                        $inBlockComment = false;
                    }

                    continue;
                }

                if (! $inSingle && ! $inDouble && ! $inBacktick) {
                    if ($ch === '/' && $next === '*') {
                        // Preserve conditional MySQL comments /*!40101 ... */
                        $buffer .= '/*';
                        $i++;
                        $inBlockComment = true;

                        continue;
                    }
                    if ($ch === '-' && $next === '-' && ($i + 2 >= $len || ctype_space($line[$i + 2]))) {
                        break;
                    }
                }

                if ($ch === "'" && ! $inDouble && ! $inBacktick) {
                    if ($inSingle && $next === "'") {
                        $buffer .= "''";
                        $i++;

                        continue;
                    }
                    $inSingle = ! $inSingle;
                    $buffer .= $ch;

                    continue;
                }

                if ($ch === '\\' && ($inSingle || $inDouble)) {
                    $buffer .= $ch.$next;
                    $i++;

                    continue;
                }

                if ($ch === '"' && ! $inSingle && ! $inBacktick) {
                    $inDouble = ! $inDouble;
                    $buffer .= $ch;

                    continue;
                }

                if ($ch === '`' && ! $inSingle && ! $inDouble) {
                    $inBacktick = ! $inBacktick;
                    $buffer .= $ch;

                    continue;
                }

                if (! $inSingle && ! $inDouble && ! $inBacktick && substr($line, $i, $delimLen) === $delimiter) {
                    $stmt = trim($buffer);
                    if ($stmt !== '') {
                        $statements[] = $stmt;
                    }
                    $buffer = '';
                    $i += $delimLen - 1;

                    continue;
                }

                $buffer .= $ch;
            }
            $buffer .= "\n";
        }

        $tail = trim($buffer);
        if ($tail !== '') {
            $statements[] = $tail;
        }

        return $statements;
    }
}
