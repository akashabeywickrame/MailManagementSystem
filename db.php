<?php
$host = 'mydb8p.pdn.ac.lk';
$db   = 'mailmgtsenate_db';
$user = 'mailmgtsenate-admin'; // Change to your DB username
$pass = 'Fp$QS9#w0ZXa';     // Change to your DB password
$charset = 'utf8mb4';

// $host = 'localhost';
// $db   = 'mail_tracker';
// $user = 'root'; // Change to your DB username
// $pass = '2001';     // Change to your DB password
// $charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    throw new \PDOException($e->getMessage(), (int)$e->getCode());
}
session_start();
?>