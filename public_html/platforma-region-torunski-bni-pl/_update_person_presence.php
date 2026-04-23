<?php
require_once 'db/config.php';
session_start();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Invalid method']);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Authentication required']);
    exit;
}

$personId = isset($_POST['person_id']) ? (int)$_POST['person_id'] : null;
$presence = isset($_POST['presence_confirm']) ? $_POST['presence_confirm'] : null;

if (!$personId || !in_array($presence, ['yes','no','1','0','tak','nie',''], true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid parameters']);
    exit;
}

$pdo = db();

// Ensure column exists; if not, try to add it safely
$colStmt = $pdo->prepare("SHOW COLUMNS FROM people LIKE 'presence_confirm'");
$colStmt->execute();
if (!$colStmt->fetch()) {
    // Try to add column
    try {
        $pdo->exec("ALTER TABLE people ADD COLUMN presence_confirm VARCHAR(10) DEFAULT NULL");
    } catch (PDOException $e) {
        // If alter fails, return error
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Could not add presence_confirm column: ' . $e->getMessage()]);
        exit;
    }
}

try {
    $stmt = $pdo->prepare("UPDATE people SET presence_confirm = ? WHERE id = ?");
    $stmt->execute([$presence, $personId]);
    echo json_encode(['success' => true]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

exit;
