<?php

date_default_timezone_set('Africa/Lagos');
$host = 'localhost'; // Your database host
$db = 'cbt'; // Your database name
$user = 'root'; // Your database username
$pass = '@Gusau00'; // Your database password

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
} catch (PDOException $e) {
    echo 'Connection failed: '.$e->getMessage();
}
