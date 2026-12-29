<?php
declare(strict_types=1);

/**
 * Returns a shared PDO instance using credentials loaded from:
 *   1. File path in AMGS_DB_CONFIG environment variable (recommended for production)
 *   2. Sibling file outside project root: dirname(__DIR__, 2) . '/amgs_db_config.php'
 *   3. Local gitignored file: __DIR__ . '/database.local.php'
 *   4. Environment variables (AMGS_DB_HOST, AMGS_DB_PORT, AMGS_DB_NAME, AMGS_DB_USER, AMGS_DB_PASS)
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = load_db_config();
    $host    = (string) ($config['host'] ?? 'localhost');
    $port    = (int) ($config['port'] ?? 3306);
    $dbname  = (string) ($config['database'] ?? 'amgs_fpog');
    $charset = (string) ($config['charset'] ?? 'utf8mb4');
    $user    = (string) ($config['username'] ?? 'root');
    $pass    = (string) ($config['password'] ?? '');

    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $dbname, $charset);

    try {
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+00:00'",
        ]);
    } catch (PDOException $e) {
        error_log('[AMGS DB Error] ' . $e->getMessage());
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "Database connection failed. Check your external config or config/database.local.php.\n");
            exit(1);
        }
        http_response_code(503);
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Service Unavailable</title>'
           . '<style>body{font-family:system-ui,sans-serif;background:#F5F7FB;color:#101D35;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:1.5rem}'
           . '.card{background:#fff;border:1px solid #D2DCEC;border-radius:12px;max-width:480px;padding:2rem;box-shadow:0 4px 20px rgba(16,29,53,.08)}h1{margin:0 0 .5rem;font-size:1.25rem}p{color:#52627A;line-height:1.5;margin:0}</style></head>'
           . '<body><div class="card"><h1>Database connection unavailable</h1>'
           . '<p>AMGS could not connect to the database. Please ensure MySQL is running and configured via <code>config/database.local.php</code> or an external configuration file outside the public web root.</p></div></body></html>';
        exit;
    }

    return $pdo;
}

/**
 * @return array<string, mixed>
 */
function load_db_config(): array
{
    $candidates = [];
    $envPath = getenv('AMGS_DB_CONFIG');
    if (is_string($envPath) && $envPath !== '') {
        $candidates[] = $envPath;
    }
    $candidates[] = dirname(__DIR__, 2) . '/amgs_db_config.php';
    $candidates[] = __DIR__ . '/database.local.php';

    foreach ($candidates as $path) {
        if (is_file($path) && is_readable($path)) {
            $loaded = require $path;
            if (is_array($loaded)) {
                return $loaded;
            }
        }
    }

    return [
        'host'     => getenv('AMGS_DB_HOST') ?: '127.0.0.1',
        'port'     => (int) (getenv('AMGS_DB_PORT') ?: 3306),
        'database' => getenv('AMGS_DB_NAME') ?: 'amgs_fpog',
        'username' => getenv('AMGS_DB_USER') ?: 'root',
        'password' => getenv('AMGS_DB_PASS') ?: '',
        'charset'  => 'utf8mb4',
    ];
}
