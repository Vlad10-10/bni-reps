<?php

function migrate_001($pdo) {
    $sql = "ALTER TABLE process_definitions ADD COLUMN definition_json TEXT NULL AFTER name;";
    $pdo->exec($sql);
    echo "Migration 001 applied: Added definition_json to process_definitions.\n";
}

