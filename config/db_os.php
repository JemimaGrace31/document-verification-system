<?php
$host = "localhost";
$port = "5432";
$dbname = "os2025";
$user = "os2025";
$password = "MANGO123";

try {
    $osConn = new PDO(
        "pgsql:host=$host;port=$port;dbname=$dbname",
        $user,
        $password
    );
    $osConn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}
