<?php
/*
 * connect.php - database connection for the Crown Knitwear Inventory System.
 * XAMPP defaults: host localhost, user root, empty password.
 * Every page that needs the database does:  require_once __DIR__ . '/connect.php';
 * and then uses the $pdo object.
 */
$DB_HOST = 'localhost';
$DB_NAME = 'garments';
$DB_USER = 'root';
$DB_PASS = '';

try {
    $pdo = new PDO(
        "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
    $DB_ERROR = null;
} catch (PDOException $e) {
    $pdo = null;
    $DB_ERROR = 'Could not connect to the database. Start MySQL in XAMPP and make sure the "garments" database has been imported.';
}
