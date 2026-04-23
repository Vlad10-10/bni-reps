<?php
require_once 'db/config.php';
header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

$trainingId = isset($_POST['training_id']) ? (int)$_POST['training_id'] : 0;
$personId   = isset($_POST['person_id'])   ? (int)$_POST['person_id']   : 0;

if ($trainingId <= 0 || $personId <= 0) {
    $response['message'] = 'Missing training_id or person_id';
    echo json_encode($response); exit;
}

try {
    $pdo = db();
    $stmt = $pdo->prepare("DELETE FROM training_clients WHERE training_id = :tid AND person_id = :pid");
    $stmt->execute(['tid' => $trainingId, 'pid' => $personId]);

    $response['success'] = true;
    $response['message'] = $stmt->rowCount() > 0 ? 'Klient usunięty ze szkolenia.' : 'Nie było takiego przypisania.';
} catch (Exception $e) {
    error_log($e->getMessage());
    $response['message'] = 'Error: ' . $e->getMessage();
}

echo json_encode($response);