<?php
require_once __DIR__ . '/../../db/config.php';

try {
    $pdo = db();

    $sql = "CREATE TABLE training (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL,
    description TEXT NOT NULL,
    display_order INT DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

    $pdo->exec($sql);

    // Add some default values
    $sql_insert = "INSERT INTO training (name, description, display_order) VALUES
    ('Meeting', 'A meeting event', 1),
    ('Training', 'A training session', 2),
    ('Other', 'Other events', 3);";
    $pdo->exec($sql_insert);


    echo "Migration 041 completed successfully.\n";
} catch (PDOException $e) {
    die("Migration 041 failed: " . $e->getMessage() . "\n");
}