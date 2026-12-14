<?php
/**
 * Simple PDO Database Connection ($pdo)
 */

$config = require __DIR__ . '/../config/database.php';
$db = $config['db'];

$host     = $db['host'];
$port     = $db['port'];
$dbname   = $db['dbname'];
$username = $db['username'];
$password = $db['password'];
$charset  = $db['charset'];

try {
    $pdo = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=$charset",
        $username,
        $password
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    $pdo->exec("SET time_zone = '+05:30'");
} catch (PDOException $e) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    die(json_encode([
        'success' => false,
        'message' => 'DB error: ' . $e->getMessage(),
        'data'    => null
    ]));
}
