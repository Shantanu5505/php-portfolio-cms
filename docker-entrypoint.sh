#!/usr/bin/env bash
set -e

# Configure Apache port dynamically for PaaS hosts (Railway/Render use $PORT)
PORT_NUM="${PORT:-80}"
sed -ri "s/Listen 80/Listen ${PORT_NUM}/g" /etc/apache2/ports.conf
sed -ri "s/:80>/:${PORT_NUM}>/g" /etc/apache2/sites-available/000-default.conf

# Auto-import database.sql if portfolio tables do not exist yet
php -r '
$host = getenv("MYSQLHOST") ?: (getenv("DB_HOST") ?: "");
$port = getenv("MYSQLPORT") ?: (getenv("DB_PORT") ?: "3306");
$db   = getenv("MYSQLDATABASE") ?: (getenv("DB_NAME") ?: "portfolio_cms");
$user = getenv("MYSQLUSER") ?: (getenv("DB_USER") ?: "root");
$pass = getenv("MYSQLPASSWORD") !== false ? getenv("MYSQLPASSWORD") : (getenv("DB_PASS") ?: "");
$url  = getenv("MYSQL_URL") ?: (getenv("DATABASE_URL") ?: "");
if ($url && ($p = parse_url($url)) && !empty($p["host"])) {
    $host = $p["host"]; $port = $p["port"] ?? "3306";
    $db = ltrim($p["path"] ?? "/portfolio_cms", "/");
    $user = urldecode($p["user"] ?? "root"); $pass = urldecode($p["pass"] ?? "");
}
if ($host !== "") {
    try {
        $pdo = new PDO("mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $exists = $pdo->query("SHOW TABLES LIKE \"admins\"")->fetchColumn();
        if (!$exists) {
            $sql = file_get_contents("/var/www/html/database.sql");
            // Strip CREATE DATABASE / USE statements for managed cloud databases
            $sql = preg_replace("/^CREATE DATABASE.*?;\s*/mi", "", $sql);
            $sql = preg_replace("/^USE\s+`?[^;`]+`?;\s*/mi", "", $sql);
            $pdo->exec($sql);
            echo "Imported database.sql into cloud MySQL.\n";
        }
    } catch (Throwable $e) {
        echo "DB init skipped: " . $e->getMessage() . "\n";
    }
}
'

exec apache2-foreground
