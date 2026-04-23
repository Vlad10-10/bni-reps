<?php
require_once __DIR__ . '/../../db/config.php';

try {
    $pdo = db();

    $sql = "CREATE TABLE IF NOT EXISTS training_event_groups (
        id INT AUTO_INCREMENT PRIMARY KEY,
        training_event_id INT NOT NULL,
        bni_group_id INT NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

    $pdo->exec($sql);

    echo "Migration training_event_groups completed successfully.\n";
} catch (PDOException $e) {
    die("Migration training_event_groups failed: " . $e->getMessage() . "\n");
}