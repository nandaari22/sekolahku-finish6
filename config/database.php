<?php

declare(strict_types=1);

/**
 * Konfigurasi & Koneksi Database MySQL / MariaDB (PHP 8.0+ — Localhost & Hosting Internet)
 */

defined('BASEPATH') OR exit('No direct script access allowed');

$active_group = 'default';
$query_builder = TRUE;

$db['default'] = array(
    'dsn'          => '',
    'hostname'     => 'localhost',
    'port'         => 3306,
    'username'     => 'root',
    'password'     => '',
    'database'     => 'sekolahku',
    'dbdriver'     => 'mysqli',
    'db_driver'    => 'auto', // 'auto' (MySQL jika siap, otomatis fallback ke 6 file JSON terpisah di data/) | 'mysql' | 'json'
    'dbprefix'     => '',
    'pconnect'     => FALSE,
    'db_debug'     => (defined('ENVIRONMENT') ? ENVIRONMENT !== 'production' : TRUE),
    'cache_on'     => FALSE,
    'cachedir'     => '',
    'char_set'     => 'utf8mb4',
    'dbcollat'     => 'utf8mb4_unicode_ci',
    'swap_pre'     => '',
    'encrypt'      => FALSE,
    'compress'     => FALSE,
    'stricton'     => FALSE,
    'failover'     => array(),
    'save_queries' => TRUE,
);

$cfg = $db[$active_group];

function dbParam(string $envKey, string $fallback): string
{
    if (function_exists('resolveAppParam')) {
        $val = resolveAppParam($envKey, '');
        if ($val !== '') {
            return $val;
        }
    }
    return $fallback;
}

function dbParamAny(array $envKeys, string $fallback): string
{
    foreach ($envKeys as $envKey) {
        if (function_exists('resolveAppParam')) {
            $val = resolveAppParam($envKey, '');
            if ($val !== '') {
                return $val;
            }
        }
    }
    return $fallback;
}

if (!defined('DB_DRIVER')) {
    $rawDriver = strtolower(trim(dbParam('DB_DRIVER', (string) ($cfg['db_driver'] ?? 'auto'))));
    if (in_array($rawDriver, ['json', 'local-json', 'standalone'], true)) {
        define('DB_DRIVER', 'json');
    } elseif (in_array($rawDriver, ['mysql', 'mysqli', 'pdo_mysql'], true)) {
        define('DB_DRIVER', 'mysql');
    } else {
        define('DB_DRIVER', 'auto');
    }
}

function parseMysqlHostPort(string $rawHost, int $defaultPort): array
{
    $trimmed = trim($rawHost);
    if ($trimmed === '') {
        return ['localhost', $defaultPort];
    }
    if (str_starts_with($trimmed, '/')) {
        return [$trimmed, $defaultPort];
    }
    if (preg_match('/^\[([^\]]+)\](?::(\d+))?$/', $trimmed, $m) === 1) {
        $parsedPort = isset($m[2]) ? (int) $m[2] : $defaultPort;
        return [$m[1], $parsedPort > 0 ? $parsedPort : $defaultPort];
    }
    $colonCount = substr_count($trimmed, ':');
    if ($colonCount === 1) {
        [$h, $p] = explode(':', $trimmed, 2);
        $portNum = (int) trim($p);
        if (trim($h) !== '' && $portNum > 0 && $portNum <= 65535) {
            return [trim($h), $portNum];
        }
    }
    return [$trimmed, $defaultPort];
}

$rawDatabaseUrl = trim(dbParamAny(['DATABASE_URL', 'MYSQL_URL'], ''));
$parsedMysqlUri = null;
if ($rawDatabaseUrl !== '' && preg_match('#^mysql2?://#i', $rawDatabaseUrl) === 1) {
    $uriParts = @parse_url($rawDatabaseUrl);
    if (is_array($uriParts) && !empty($uriParts['host'])) {
        $uriQuery = [];
        if (!empty($uriParts['query'])) {
            parse_str((string) $uriParts['query'], $uriQuery);
        }
        $uriSsl = (string) ($uriQuery['ssl-mode'] ?? $uriQuery['sslmode'] ?? $uriQuery['ssl'] ?? '');
        $parsedMysqlUri = [
            'host' => (string) $uriParts['host'],
            'port' => isset($uriParts['port']) ? (int) $uriParts['port'] : 3306,
            'database' => ltrim((string) ($uriParts['path'] ?? ''), '/') ?: 'sekolahku',
            'user' => isset($uriParts['user']) ? rawurldecode((string) $uriParts['user']) : 'root',
            'password' => isset($uriParts['pass']) ? rawurldecode((string) $uriParts['pass']) : '',
            'ssl' => strtolower(trim($uriSsl)),
        ];
    }
}

$rawDbHost = trim(dbParamAny(['DB_HOST', 'MYSQL_HOST'], $parsedMysqlUri['host'] ?? (string) ($cfg['hostname'] ?? 'localhost')));
$cfgPort = $parsedMysqlUri ? (int) $parsedMysqlUri['port'] : (int) ($cfg['port'] ?? 3306);
[$parsedHost, $parsedPort] = parseMysqlHostPort($rawDbHost, $cfgPort > 0 ? $cfgPort : 3306);

if (!defined('DB_HOST')) {
    define('DB_HOST', $parsedHost !== '' ? $parsedHost : 'localhost');
}
if (!defined('DB_PORT')) {
    $envPort = (int) dbParamAny(['DB_PORT', 'MYSQL_PORT'], '0');
    define('DB_PORT', $envPort > 0 ? $envPort : $parsedPort);
}
if (!defined('DB_NAME')) {
    $nameVal = trim(dbParamAny(['DB_NAME', 'DB_DATABASE', 'MYSQL_DATABASE'], $parsedMysqlUri['database'] ?? (string) ($cfg['database'] ?? 'sekolahku')));
    define('DB_NAME', $nameVal !== '' ? $nameVal : 'sekolahku');
}
if (!defined('DB_USER')) {
    $userVal = trim(dbParamAny(['DB_USER', 'DB_USERNAME', 'MYSQL_USER'], $parsedMysqlUri['user'] ?? (string) ($cfg['username'] ?? 'root')));
    define('DB_USER', $userVal !== '' ? $userVal : 'root');
}
if (!defined('DB_PASS')) {
    $fallbackPass = $parsedMysqlUri !== null ? $parsedMysqlUri['password'] : (string) ($cfg['password'] ?? '');
    $passVal = dbParamAny(['DB_PASS', 'DB_PASSWORD', 'MYSQL_PASSWORD'], $fallbackPass);
    define('DB_PASS', $passVal);
}
if (!defined('DB_SSL')) {
    $sslDefault = $parsedMysqlUri && $parsedMysqlUri['ssl'] !== ''
        ? $parsedMysqlUri['ssl']
        : (!empty($cfg['encrypt']) ? 'true' : '');
    define('DB_SSL', strtolower(trim(dbParam('DB_SSL', $sslDefault))));
}
if (!defined('DB_SSL_CA')) {
    define('DB_SSL_CA', trim(dbParam('DB_SSL_CA', '')));
}
if (!defined('DB_PERSISTENT')) {
    define('DB_PERSISTENT', !empty($cfg['pconnect']));
}
if (!defined('DB_CHARSET')) {
    define('DB_CHARSET', (string) ($cfg['char_set'] ?? 'utf8mb4'));
}
if (!defined('AUTO_MIGRATE_ON_BOOT')) {
    define('AUTO_MIGRATE_ON_BOOT', true);
}

function connectMysqlPdo(?string $dbName): PDO
{
    if (!class_exists('PDO') || !extension_loaded('pdo_mysql')) {
        throw new RuntimeException('Ekstensi PHP pdo_mysql belum aktif di server hosting. Aktifkan pdo_mysql di cPanel > Select PHP Version.');
    }
    $isUnixSocket = str_starts_with(DB_HOST, '/');
    $isLocal = !$isUnixSocket && in_array(strtolower(DB_HOST), ['127.0.0.1', 'localhost', '::1', ''], true);
    $targets = [];
    if ($isUnixSocket) {
        $targets[] = ['socket' => DB_HOST];
    } elseif ($isLocal) {
        foreach (array_values(array_unique([DB_HOST ?: 'localhost', '127.0.0.1', 'localhost'])) as $h) {
            $targets[] = ['host' => $h];
        }
        $socketCandidates = [
            '/var/run/mysqld/mysqld.sock',
            '/run/mysqld/mysqld.sock',
            '/var/lib/mysql/mysql.sock',
            '/tmp/mysql.sock',
            '/opt/lampp/var/mysql/mysql.sock',
        ];
        foreach ($socketCandidates as $sock) {
            if ((!function_exists('isPathWithinOpenBasedir') || isPathWithinOpenBasedir($sock)) && @file_exists($sock)) {
                $targets[] = ['socket' => $sock];
            }
        }
    } else {
        $targets[] = ['host' => DB_HOST];
    }
    $lastErr = null;

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_TIMEOUT            => DB_DRIVER === 'auto' ? 2 : 4,
        PDO::ATTR_PERSISTENT         => DB_PERSISTENT,
    ];

    if (defined('PDO::MYSQL_ATTR_INIT_COMMAND')) {
        $options[PDO::MYSQL_ATTR_INIT_COMMAND] = 'SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci';
    }

    $sslEnabled = in_array(DB_SSL, ['1', 'true', 'yes', 'require', 'verify', 'verify-full'], true) || DB_SSL_CA !== '';
    if ($sslEnabled) {
        if (DB_SSL_CA !== '' && defined('PDO::MYSQL_ATTR_SSL_CA')) {
            $options[PDO::MYSQL_ATTR_SSL_CA] = DB_SSL_CA;
        }
        if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] =
                in_array(DB_SSL, ['verify', 'verify-full'], true) && DB_SSL_CA !== '';
        }
    }

    $maxAttemptsPerHost = $isLocal ? 1 : 2;

    foreach ($targets as $target) {
        for ($attempt = 1; $attempt <= $maxAttemptsPerHost; $attempt++) {
            try {
                $dbPart = ($dbName !== null && $dbName !== '') ? "dbname={$dbName};" : '';
                if (isset($target['socket'])) {
                    $dsn = sprintf('mysql:unix_socket=%s;%scharset=utf8mb4', $target['socket'], $dbPart);
                } else {
                    $dsn = sprintf('mysql:host=%s;port=%d;%scharset=utf8mb4', $target['host'], DB_PORT, $dbPart);
                }
                return new PDO($dsn, DB_USER, DB_PASS, $options);
            } catch (PDOException $e) {
                $lastErr = $e;
                $msg = $e->getMessage();
                $isNetworkRetryable =
                    str_contains($msg, '2002') ||
                    str_contains($msg, '2003') ||
                    str_contains($msg, '2006') ||
                    str_contains($msg, '2013') ||
                    in_array((string) $e->getCode(), ['2002', '2003', '2006', '2013'], true);

                if (!$isLocal && $attempt < $maxAttemptsPerHost && $isNetworkRetryable) {
                    usleep(150000);
                    continue;
                }
                if (!$isLocal) {
                    throw $e;
                }
            }
        }
    }

    throw $lastErr ?? new PDOException('Gagal terhubung ke MySQL.');
}

final class Database
{
    private static ?PDO $pdo = null;
    private static bool $schemaChecked = false;
    private static ?string $activeDriver = null;

    public static function connect(bool $withDatabase = true): PDO
    {
        return connectMysqlPdo($withDatabase ? DB_NAME : null);
    }

    public static function getJsonDataDir(): string
    {
        $localData = dirname(__DIR__) . '/data';
        if (@is_dir($localData) && (@is_file($localData . '/master.json') || @is_file($localData . '/school-db.json'))) {
            return $localData;
        }
        $parentData = dirname(__DIR__, 2) . '/data';
        if (
            (!function_exists('isPathWithinOpenBasedir') || isPathWithinOpenBasedir($parentData))
            && @is_dir($parentData)
            && (@is_file($parentData . '/master.json') || @is_file($parentData . '/school-db.json'))
        ) {
            return $parentData;
        }
        if (!@is_dir($localData)) {
            @mkdir($localData, 0755, true);
        }
        return $localData;
    }

    public static function hasJsonShards(): bool
    {
        $dir = self::getJsonDataDir();
        return is_file($dir . '/master.json') || is_file($dir . '/school-db.json');
    }

    public static function isJsonMode(): bool
    {
        if (self::$activeDriver !== null) {
            return self::$activeDriver === 'json';
        }
        if (DB_DRIVER === 'json') {
            self::$activeDriver = 'json';
            return true;
        }
        if (DB_DRIVER === 'mysql') {
            self::$activeDriver = 'mysql';
            return false;
        }
        try {
            self::getConnection();
            self::$activeDriver = 'mysql';
            return false;
        } catch (Throwable $e) {
            if (self::hasJsonShards()) {
                self::$activeDriver = 'json';
                return true;
            }
            throw new RuntimeException('MySQL belum siap dan berkas JSON data/ tidak ditemukan.');
        }
    }

    public static function readJsonShard(string $shard): array
    {
        $dir = self::getJsonDataDir();
        $shardPath = $dir . '/' . $shard . '.json';
        if (is_file($shardPath)) {
            $raw = @file_get_contents($shardPath);
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            return is_array($decoded) ? $decoded : [];
        }
        $legacyPath = $dir . '/school-db.json';
        if (is_file($legacyPath)) {
            $raw = @file_get_contents($legacyPath);
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            return is_array($decoded) ? $decoded : [];
        }
        return [];
    }

    public static function writeJsonShard(string $shard, array $payload): void
    {
        $dir = self::getJsonDataDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $shardPath = $dir . '/' . $shard . '.json';
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException("Gagal mengodekan JSON untuk shard {$shard}.");
        }
        $tmpPath = $shardPath . '.tmp.' . getmypid();
        if (@file_put_contents($tmpPath, $json, LOCK_EX) === false) {
            throw new RuntimeException("Gagal menulis berkas data/{$shard}.json.");
        }
        @rename($tmpPath, $shardPath);
    }

    public static function getConnection(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        try {
            self::$pdo = self::connect(true);
            self::$activeDriver = 'mysql';
        } catch (PDOException $e) {
            // Jika database belum dibuat dan AUTO_MIGRATE_ON_BOOT aktif, coba buat otomatis
            if (AUTO_MIGRATE_ON_BOOT && (str_contains($e->getMessage(), 'Unknown database') || (string) $e->getCode() === '1049')) {
                self::installSchemaAndSeed();
                self::$pdo = self::connect(true);
                self::$activeDriver = 'mysql';
            } else {
                throw $e;
            }
        }

        if (AUTO_MIGRATE_ON_BOOT && !self::$schemaChecked) {
            self::$schemaChecked = true;
            self::ensureTablesExist(self::$pdo);
        }

        return self::$pdo;
    }

    private static function ensureTablesExist(PDO $pdo): void
    {
        try {
            $stmt = $pdo->query("SHOW TABLES LIKE 'users'");
            if (!$stmt || !$stmt->fetchColumn()) {
                self::installSchemaAndSeed();
                return;
            }
            self::ensureSchemaColumns($pdo);
        } catch (Throwable $e) {
            // Abaikan error pengecekan awal; akan ditangani oleh install.php
        }
    }

    public static function ensureSchemaColumns(PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `deleted_archive` (
                `id` varchar(64) NOT NULL,
                `entity_type` varchar(64) NOT NULL,
                `category_label` varchar(64) NOT NULL,
                `title` varchar(255) NOT NULL,
                `detail` text DEFAULT NULL,
                `item_count` int(11) NOT NULL DEFAULT 1,
                `payload_json` longtext NOT NULL,
                `deleted_by` varchar(128) DEFAULT NULL,
                `deleted_at` varchar(64) NOT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `schedules` (
                `id` varchar(64) NOT NULL,
                `class_id` varchar(64) NOT NULL,
                `day` varchar(32) NOT NULL,
                `time_slot` varchar(64) NOT NULL,
                `subject` varchar(160) NOT NULL,
                `teacher_name` varchar(160) DEFAULT NULL,
                `room` varchar(100) DEFAULT NULL,
                `note` text DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `journals` (
                `id` varchar(64) NOT NULL,
                `date` varchar(32) NOT NULL,
                `class_id` varchar(64) NOT NULL,
                `subject` varchar(160) NOT NULL,
                `teacher_name` varchar(160) DEFAULT NULL,
                `hour_number` varchar(64) DEFAULT NULL,
                `topic` text NOT NULL,
                `attendance_summary` text DEFAULT NULL,
                `notes` text DEFAULT NULL,
                `created_at` datetime DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `teaching_modules` (
                `id` varchar(64) NOT NULL,
                `title` varchar(255) NOT NULL,
                `subject` varchar(160) NOT NULL,
                `grade_level` varchar(100) NOT NULL,
                `semester` varchar(32) NOT NULL DEFAULT \'Genap\',
                `allocated_hours` varchar(64) DEFAULT NULL,
                `topic` text NOT NULL,
                `learning_objectives` text DEFAULT NULL,
                `pancasila_dimensions` text DEFAULT NULL,
                `learning_model` varchar(160) DEFAULT NULL,
                `activities` text DEFAULT NULL,
                `assessment` text DEFAULT NULL,
                `file_url` text DEFAULT NULL,
                `author_name` varchar(160) DEFAULT NULL,
                `created_at` varchar(32) DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `online_presence` (
                `session_id` varchar(64) NOT NULL,
                `portal` varchar(16) NOT NULL,
                `user_id` varchar(64) NOT NULL,
                `username` varchar(64) DEFAULT \'\',
                `name` varchar(160) NOT NULL,
                `role` varchar(32) NOT NULL,
                `class_name` varchar(120) DEFAULT \'\',
                `active_menu_label` varchar(120) DEFAULT \'\',
                `ip_address` varchar(64) DEFAULT \'\',
                `logged_in_at` int(11) DEFAULT NULL,
                `last_seen` int(11) NOT NULL,
                PRIMARY KEY (`session_id`),
                KEY `idx_last_seen` (`last_seen`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        try {
            $pdo->exec('ALTER TABLE `online_presence` ADD COLUMN `username` varchar(64) DEFAULT \'\' AFTER `user_id`');
        } catch (Throwable $e) {
            // column already exists
        }
        try {
            $pdo->exec('ALTER TABLE `online_presence` ADD COLUMN `ip_address` varchar(64) DEFAULT \'\' AFTER `active_menu_label`');
        } catch (Throwable $e) {
            // column already exists
        }
        try {
            $pdo->exec('ALTER TABLE `online_presence` ADD COLUMN `logged_in_at` int(11) DEFAULT NULL AFTER `ip_address`');
        } catch (Throwable $e) {
            // column already exists
        }

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `tka_scores` (
                `id` varchar(128) NOT NULL,
                `student_id` varchar(64) NOT NULL,
                `class_id` varchar(64) NOT NULL,
                `subjects_json` longtext NOT NULL,
                `tka_mat` decimal(6,2) DEFAULT NULL,
                `tka_bin` decimal(6,2) DEFAULT NULL,
                `custom_scores_json` longtext DEFAULT NULL,
                `updated_at` varchar(64) DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `semester_scores` (
                `id` varchar(191) NOT NULL,
                `student_id` varchar(64) NOT NULL,
                `class_id` varchar(64) NOT NULL,
                `academic_year` varchar(32) NOT NULL,
                `semester` varchar(32) NOT NULL,
                `scores_json` longtext NOT NULL,
                `updated_at` varchar(64) DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `truancies` (
                `id` varchar(64) NOT NULL,
                `date` varchar(32) NOT NULL,
                `class_id` varchar(64) NOT NULL,
                `student_id` varchar(64) NOT NULL,
                `hour_slot` varchar(64) NOT NULL,
                `subject` varchar(128) DEFAULT NULL,
                `note` text DEFAULT NULL,
                `recorded_by` varchar(128) DEFAULT NULL,
                `created_at` datetime DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `sts_scores` (
                `id` varchar(191) NOT NULL,
                `student_id` varchar(64) NOT NULL,
                `class_id` varchar(64) NOT NULL,
                `academic_year` varchar(32) NOT NULL,
                `semester` varchar(64) NOT NULL,
                `subject` varchar(191) NOT NULL,
                `tp1` int(11) DEFAULT NULL,
                `tp2` int(11) DEFAULT NULL,
                `tp3` int(11) DEFAULT NULL,
                `kkm` int(11) NOT NULL DEFAULT 75,
                `score` int(11) DEFAULT NULL,
                `competency_note` text DEFAULT NULL,
                `updated_at` datetime DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `sts_attendance` (
                `id` varchar(191) NOT NULL,
                `student_id` varchar(64) NOT NULL,
                `class_id` varchar(64) NOT NULL,
                `academic_year` varchar(32) NOT NULL,
                `semester` varchar(64) NOT NULL,
                `sakit` int(11) NOT NULL DEFAULT 0,
                `izin` int(11) NOT NULL DEFAULT 0,
                `alpha` int(11) NOT NULL DEFAULT 0,
                `homeroom_note` text DEFAULT NULL,
                `updated_at` datetime DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $schemaChecks = [
            'users' => [
                'student_id' => 'varchar(64) DEFAULT NULL',
                'class_id' => 'varchar(64) DEFAULT NULL',
                'lock_login_selection' => 'tinyint(1) NOT NULL DEFAULT 0',
                'created_at' => 'timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP',
            ],
            'homeroom_teachers' => [
                'status' => "varchar(32) NOT NULL DEFAULT 'Aktif'",
            ],
            'students' => [
                'parent_phone' => "varchar(64) DEFAULT '-'",
            ],
            'subject_items' => [
                'subject_group' => "varchar(64) NOT NULL DEFAULT 'Umum'",
                'hours_per_week' => 'int(11) NOT NULL DEFAULT 2',
                'status' => "varchar(32) NOT NULL DEFAULT 'Aktif'",
            ],
            'grades' => [
                'tugas_json' => 'text DEFAULT NULL',
                'ph_json' => 'text DEFAULT NULL',
                'karakter_json' => 'text DEFAULT NULL',
            ],
            'materials' => [
                'cover_image' => 'text DEFAULT NULL',
                'target_class_ids' => 'text DEFAULT NULL',
            ],
            'tka_scores' => [
                'custom_scores_json' => 'longtext DEFAULT NULL',
            ],
            'discipline_records' => [
                'follow_up_attachments' => 'longtext DEFAULT NULL',
            ],
        ];

        $existingByTable = [];
        foreach ($schemaChecks as $table => $columns) {
            try {
                $tStmt = $pdo->query("SHOW TABLES LIKE '{$table}'");
                if (!$tStmt || !$tStmt->fetchColumn()) {
                    continue;
                }
                $cStmt = $pdo->query("SHOW COLUMNS FROM `{$table}`");
                $cols = [];
                if ($cStmt) {
                    while ($row = $cStmt->fetch(PDO::FETCH_ASSOC)) {
                        if (!empty($row['Field'])) {
                            $cols[$row['Field']] = true;
                        }
                    }
                    $cStmt->closeCursor();
                }
                $existingByTable[$table] = $cols;
                foreach ($columns as $colName => $colDef) {
                    if (!isset($cols[$colName])) {
                        $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$colName}` {$colDef}");
                        $existingByTable[$table][$colName] = true;
                    }
                }
            } catch (Throwable $e) {
                // Jangan hentikan booting bila hak ALTER terbatas
            }
        }

        // Pastikan kolom id/subject pada tabel STS cukup panjang untuk key gabungan ({classId}__{ay}__{sem}__{subject}__{studentId})
        foreach ([
            'sts_scores' => ['id' => 191, 'subject' => 191],
            'sts_attendance' => ['id' => 191],
            'materials' => ['class_id' => 255],
        ] as $stsTable => $widenCols) {
            try {
                $cStmt = $pdo->query("SHOW COLUMNS FROM `{$stsTable}`");
                if (!$cStmt) continue;
                while ($row = $cStmt->fetch(PDO::FETCH_ASSOC)) {
                    $field = (string)($row['Field'] ?? '');
                    if (!isset($widenCols[$field])) continue;
                    $type = (string)($row['Type'] ?? '');
                    if (preg_match('/varchar\((\d+)\)/i', $type, $m) && (int)$m[1] < $widenCols[$field]) {
                        $pdo->exec("ALTER TABLE `{$stsTable}` MODIFY COLUMN `{$field}` varchar({$widenCols[$field]}) NOT NULL");
                    }
                }
                $cStmt->closeCursor();
            } catch (Throwable $e) {
                // Abaikan jika hak ALTER TABLE dibatasi hosting; fallback hash diterapkan saat simpan
            }
        }

        // Migrasi kolom nilai lama (tugas -> tugas_json) jika database lama berasal dari skema terdahulu
        if (!empty($existingByTable['grades']['tugas']) && !empty($existingByTable['grades']['tugas_json'])) {
            try {
                $pdo->exec(
                    'UPDATE `grades` SET
                        `tugas_json` = COALESCE(`tugas_json`, `tugas`),
                        `ph_json` = COALESCE(`ph_json`, `ph`),
                        `karakter_json` = COALESCE(`karakter_json`, `karakter`)
                     WHERE `tugas_json` IS NULL OR `ph_json` IS NULL OR `karakter_json` IS NULL'
                );
            } catch (Throwable $e) {
                // Abaikan bila tidak diperlukan
            }
        }
    }

    public static function installSchemaAndSeed(): array
    {
        $sqlPath = dirname(__DIR__) . '/database/sistem_kelas_sekolah_digital.sql';
        if (!file_exists($sqlPath)) {
            throw new RuntimeException('Berkas SQL database/sistem_kelas_sekolah_digital.sql tidak ditemukan.');
        }

        $dbNameSafe = preg_replace('/[^a-zA-Z0-9_]/', '', DB_NAME) ?: 'sekolahku';

        try {
            // Hosting shared/cPanel biasanya sudah menyediakan database tanpa izin CREATE DATABASE
            $rootPdo = self::connect(true);
        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), 'Unknown database') || (string) $e->getCode() === '1049') {
                $rootPdo = self::connect(false);
                $rootPdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbNameSafe}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $rootPdo->exec("USE `{$dbNameSafe}`");
            } else {
                throw $e;
            }
        }

        $rawSql = file_get_contents($sqlPath);
        if ($rawSql === false) {
            throw new RuntimeException('Gagal membaca berkas SQL.');
        }

        // Hapus CREATE DATABASE / USE hardcoded jika DB_NAME dikustomisasi di config
        $cleanLines = [];
        foreach (explode("\n", $rawSql) as $line) {
            $trimmed = trim($line);
            if (str_starts_with($trimmed, '--') || $trimmed === '') {
                continue;
            }
            if (preg_match('/^(CREATE DATABASE|CHARACTER SET|COLLATE|USE\s+`)/i', $trimmed)) {
                continue;
            }
            $cleanLines[] = $line;
        }

        $statements = preg_split('/;\s*(\r?\n|$)/', implode("\n", $cleanLines)) ?: [];
        $executed = 0;
        foreach ($statements as $stmtSql) {
            $stmtSql = trim($stmtSql);
            if ($stmtSql === '') {
                continue;
            }
            $rootPdo->exec($stmtSql);
            $executed++;
        }

        self::ensureSchemaColumns($rootPdo);
        self::seedDynamicStsAndSettings($rootPdo);

        return [
            'database' => $dbNameSafe,
            'statements_executed' => $executed,
        ];
    }

    public static function seedDynamicStsAndSettings(PDO $pdo): void
    {
        // Seed sts_scores jika kosong
        $countStmt = $pdo->query('SELECT COUNT(*) FROM `sts_scores`');
        $stsCount = $countStmt ? (int)$countStmt->fetchColumn() : 0;
        if ($stsCount === 0) {
            $rawScores = [
                ['stu-01', 88, 85, 88, 82],
                ['stu-02', 78, 74, 76, 64],
                ['stu-03', 92, 90, 92, 88],
                ['stu-04', 72, 68, 70, 54],
                ['stu-05', 84, 80, 82, 76],
                ['stu-06', 68, 64, 68, 48],
                ['stu-07', 86, 82, 84, 78],
                ['stu-08', 80, 77, 75, 70],
            ];
            $otherSubjects = [
                ['Bahasa Indonesia', 4, 75],
                ['IPA Terpadu', 2, 75],
                ['Bahasa Inggris', 3, 75],
                ['Informatika', 5, 75],
            ];
            $ins = $pdo->prepare(
                'INSERT IGNORE INTO `sts_scores`
                 (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $ay = '2026/2027';
            $sem = 'Semester 1 (Ganjil)';
            foreach ($rawScores as [$stuId, $t1, $p1, $p2, $stsVal]) {
                $mathScore = min(98, max(75, $stsVal + 10));
                $note = $mathScore >= 88
                    ? 'Sangat baik dalam memahami persamaan linear dan pemecahan masalah aljabar.'
                    : 'Mampu menyelesaikan konsep dasar persamaan linear dengan baik.';
                $ins->execute([
                    "cls-xa__{$ay}__{$sem}__Matematika__{$stuId}",
                    $stuId, 'cls-xa', $ay, $sem, 'Matematika',
                    $t1, $p1, $p2, 75, $mathScore, $note,
                ]);
                foreach ($otherSubjects as [$subName, $offset, $kkm]) {
                    $val = min(98, max(75, $mathScore + $offset));
                    $subNote = $val >= 88
                        ? "Menunjukkan penguasaan kompetensi {$subName} sangat baik pada tengah semester."
                        : "Mencapai ketuntasan belajar {$subName} dengan baik.";
                    $ins->execute([
                        "cls-xa__{$ay}__{$sem}__{$subName}__{$stuId}",
                        $stuId, 'cls-xa', $ay, $sem, $subName,
                        min(98, max(75, $val - 1)),
                        min(98, max(75, $val + 1)),
                        $val,
                        $kkm,
                        $val,
                        $subNote,
                    ]);
                }
            }
        }

        // Seed app_settings jika belum ada
        $setIns = $pdo->prepare('INSERT IGNORE INTO `app_settings` (`setting_key`, `setting_value`) VALUES (?, ?)');
        $defaultStsSettings = [
            'schoolName' => 'SMP NEGERI 4 TULUNGAGUNG',
            'schoolAddress' => 'JL. KH ABDUL FATAH IV/1 TLP. (0355)322519',
            'city' => 'Tulungagung',
            'reportDate' => '2026-12-07',
            'principalName' => 'Drs. Hendra Wijaya, M.Pd.',
            'principalNip' => '197108141998021003',
            'logoLeft' => '',
            'logoRight' => '',
            'showKkm' => true,
            'showDescription' => true,
            'kopLines' => [
                'line1' => ['text' => 'PEMERINTAH DAERAH KABUPATEN TULUNGAGUNG', 'fontWeight' => 'bold', 'fontStyle' => 'normal', 'fontSize' => 13, 'spacingAfter' => 0.5],
                'line2' => ['text' => 'DINAS PENDIDIKAN', 'fontWeight' => 'bold', 'fontStyle' => 'normal', 'fontSize' => 14, 'spacingAfter' => 0.5],
                'line3' => ['text' => 'SMP NEGERI 4 TULUNGAGUNG', 'fontWeight' => 'bold', 'fontStyle' => 'normal', 'fontSize' => 18, 'spacingAfter' => 0.5],
                'line4' => ['text' => 'NPSN: 205155498', 'secondaryText' => 'NSS: 201051601080', 'fontWeight' => 'normal', 'fontStyle' => 'normal', 'fontSize' => 11, 'spacingAfter' => 0.5],
                'line5' => ['text' => 'JL. KH ABDUL FATAH IV/1 TLP. (0355)322519', 'fontWeight' => 'normal', 'fontStyle' => 'normal', 'fontSize' => 11, 'spacingAfter' => 0.5],
                'line6' => ['text' => 'T U L U N G A G U N G', 'fontWeight' => 'bold', 'fontStyle' => 'normal', 'fontSize' => 12, 'spacingAfter' => 1.8],
                'line7' => ['text' => 'LAPORAN PENILAIAN TENGAH SEMESTER GANJIL', 'fontWeight' => 'bold', 'fontStyle' => 'normal', 'fontSize' => 13, 'spacingAfter' => 0.6],
                'line8' => ['text' => 'TAHUN PELAJARAN 2026 / 2027', 'fontWeight' => 'bold', 'fontStyle' => 'normal', 'fontSize' => 12, 'spacingAfter' => 2.6],
            ],
            'printPage' => [
                'marginTop' => 9.0,
                'marginBottom' => 9.0,
                'marginLeft' => 14.0,
                'marginRight' => 14.0,
                'kopToTitleGap' => 3.5,
                'identityFontSize' => 9.0,
                'tableFontSize' => 9.0,
                'identityLeftWidth' => 52.0,
                'identityRowGap' => 1.2,
                'identityToTableGap' => 4.0,
                'tableToAbsenceGap' => 4.0,
                'signatureTopGap' => 4.5,
                'signatureSpace' => 10.0,
                'principalTopGap' => 4.8,
            ],
            'keySubjects' => [
                ['order' => 1, 'label' => 'Pendidikan Agama dan Budi Pekerti', 'sourceSubject' => '', 'enabled' => true],
                ['order' => 2, 'label' => 'Pendidikan Pancasila', 'sourceSubject' => '', 'enabled' => true],
                ['order' => 3, 'label' => 'Bahasa Indonesia', 'sourceSubject' => '', 'enabled' => true],
                ['order' => 4, 'label' => 'Matematika', 'sourceSubject' => '', 'enabled' => true],
                ['order' => 5, 'label' => 'Ilmu Pengetahuan Alam', 'sourceSubject' => '', 'enabled' => true],
                ['order' => 6, 'label' => 'Ilmu Pengetahuan Sosial', 'sourceSubject' => '', 'enabled' => true],
                ['order' => 7, 'label' => 'Bahasa Inggris', 'sourceSubject' => '', 'enabled' => true],
                ['order' => 8, 'label' => 'Pendidikan Jasmani, Olah Raga dan Kesehatan', 'sourceSubject' => '', 'enabled' => true],
                ['order' => 9, 'label' => 'Informatika', 'sourceSubject' => '', 'enabled' => true],
                ['order' => 10, 'label' => 'Seni Budaya / Prakarya', 'sourceSubject' => '', 'enabled' => true],
                ['order' => 11, 'label' => 'Bahasa Jawa', 'sourceSubject' => '', 'enabled' => true],
            ],
            'semesterSubjectOrder' => ['PAIBP', 'PPKN', 'BIN', 'BIG', 'MULOK', 'MTK', 'IPA', 'IPS', 'PJOK', 'PSB', 'INF', 'PAK'],
            'semesterPakClassIds' => [],
        ];
        $defaultLoginSettings = [
            'schoolName' => 'SMP NEGERI 4 TULUNGAGUNG',
            'schoolTagline' => 'RuangKelas — Sistem Kelas Sekolah Digital & Manajemen Akademik',
            'appName' => 'RuangKelas',
            'logoUrl' => 'assets/images/school_logo_1796660079827.jpg',
            'backgroundUrl' => 'assets/images/login_school_bg_1796660080821.jpg',
            'backgroundOpacity' => 40,
            'appBackgroundUrl' => 'assets/images/login_school_bg_1796660080821.jpg',
            'appBackgroundOpacity' => 100,
            'websiteLogoUrl' => '',
        ];
        $defaultAutoBackupSettings = [
            'enabled' => false,
            'scheduleDay' => 'everyday',
            'timerHours' => 0,
            'timerMinutes' => 30,
            'timerSeconds' => 0,
            'autoDownloadFile' => false,
            'driveUrl' => '',
            'driveFolderId' => '1Yf1ufo1kgsUTmIzr50zOpP_CBhDYS9gE',
            'connectionStatus' => 'disconnected',
            'lastStatusMessage' => 'Belum terhubung ke URL Drive.',
            'lastCheckedAt' => null,
            'lastBackupAt' => null,
            'lastBackupFileName' => '',
            'evidenceDriveUrl' => '',
            'evidenceDriveFolderId' => '1pva09Oxkjqdni4xorx6DF5vox6Hv3XIf',
            'evidenceConnectionStatus' => 'disconnected',
            'evidenceLastStatusMessage' => 'Belum diuji koneksi ke folder Drive bukti kedisiplinan.',
            'evidenceLastCheckedAt' => null,
        ];
        $defaultTkaCustomSubjects = [
            ['id' => 'tka-mat', 'code' => 'MAT', 'name' => 'Matematika'],
            ['id' => 'tka-bin', 'code' => 'BIN', 'name' => 'Bahasa Indonesia'],
        ];
        $nowSeedIso = date(DATE_ATOM);
        $defaultAcademicYears = [
            [
                'id' => 'tp-20262027-ganjil',
                'year' => '2026/2027',
                'semester' => 'Ganjil',
                'isActive' => true,
                'description' => 'Tahun Pelajaran 2026/2027 Semester Ganjil',
                'createdAt' => $nowSeedIso,
                'updatedAt' => $nowSeedIso,
            ],
        ];
        $setIns->execute(['sts_settings', json_encode($defaultStsSettings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $setIns->execute(['login_settings', json_encode($defaultLoginSettings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $setIns->execute(['auto_backup_settings', json_encode($defaultAutoBackupSettings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $setIns->execute(['tka_custom_subjects', json_encode($defaultTkaCustomSubjects, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $setIns->execute(['academic_years', json_encode($defaultAcademicYears, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $setIns->execute(['active_academic_year_id', json_encode('tp-20262027-ganjil', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $setIns->execute(['active_academic_year', json_encode('2026/2027', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $setIns->execute(['active_semester', json_encode('Ganjil', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    }
}
