<?php
require_once __DIR__ . '/../../db/config.php';

try {
    $pdo = db();

    $sql = "CREATE TABLE IF NOT EXISTS training_events (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        description TEXT NULL,
        start_datetime DATETIME NOT NULL,
        end_datetime DATETIME NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        training_id INT NULL,
        recurrence VARCHAR(50) NULL,
        recurrence_end_date DATE NULL,
        parent_event_id INT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

    $pdo->exec($sql);

    echo "Migration training_events completed successfully.\n";
} catch (PDOException $e) {
    die("Migration training_events failed: " . $e->getMessage() . "\n");
}