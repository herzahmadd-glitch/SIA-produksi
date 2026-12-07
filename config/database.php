<?php
/**
 * Koneksi database untuk deployment dan lokal.
 * Prioritas: DATABASE_URL, lalu variabel DB_HOST/DB_PORT/DB_NAME/DB_USER/DB_PASS.
 * Jangan pernah menyimpan kredensial database di source code.
 */
function getPDO(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $databaseUrl = getenv('DATABASE_URL') ?: '';
    if ($databaseUrl !== '') {
        $parts = parse_url($databaseUrl);
        if ($parts === false || empty($parts['host']) || empty($parts['user']) || !isset($parts['pass'])) {
            throw new RuntimeException('DATABASE_URL tidak valid. Periksa Environment Variables di Vercel.');
        }

        $scheme = strtolower($parts['scheme'] ?? 'mysql');
        if (!in_array($scheme, ['mysql', 'mysql2'], true)) {
            throw new RuntimeException('Skema DATABASE_URL harus mysql://.');
        }

        $host = $parts['host'];
        $port = (int) ($parts['port'] ?? 3306);
        $database = ltrim($parts['path'] ?? '', '/');
        $username = rawurldecode($parts['user']);
        $password = rawurldecode($parts['pass']);
    } else {
        $host = getenv('DB_HOST') ?: '';
        $port = (int) (getenv('DB_PORT') ?: 3306);
        $database = getenv('DB_NAME') ?: '';
        $username = getenv('DB_USER') ?: '';
        $password = getenv('DB_PASS') ?: '';
    }

    if ($host === '' || $database === '' || $username === '' || $password === '') {
        throw new RuntimeException('Konfigurasi database belum lengkap. Atur DATABASE_URL di Vercel Environment Variables.');
    }

    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $database);

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => true,
        PDO::ATTR_TIMEOUT => 10,
    ];

    // TiDB Cloud mewajibkan TLS. Gunakan CA bundle yang tersedia pada runtime.
    $caFile = getenv('DB_SSL_CA') ?: '/etc/ssl/cert.pem';
    if (defined('PDO::MYSQL_ATTR_SSL_CA') && is_file($caFile)) {
        $options[PDO::MYSQL_ATTR_SSL_CA] = $caFile;
        if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }
    }

    $pdo = new PDO($dsn, $username, $password, $options);
    return $pdo;
}
