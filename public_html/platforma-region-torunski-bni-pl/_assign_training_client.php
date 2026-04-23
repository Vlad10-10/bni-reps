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

    $check = $pdo->prepare("SELECT
        (SELECT COUNT(*) FROM training WHERE id = :tid) AS t_ok,
        (SELECT COUNT(*) FROM people   WHERE id = :pid) AS p_ok");
    $check->execute(['tid' => $trainingId, 'pid' => $personId]);
    $row = $check->fetch(PDO::FETCH_ASSOC);
    if (!$row['t_ok'] || !$row['p_ok']) {
        $response['message'] = 'Training or person not found';
        echo json_encode($response); exit;
    }

    $stmt = $pdo->prepare("
        INSERT IGNORE INTO training_clients (training_id, person_id, created_at)
        VALUES (:tid, :pid, NOW())
    ");
    $stmt->execute(['tid' => $trainingId, 'pid' => $personId]);

    $response['success'] = true;
    $response['message'] = $stmt->rowCount() > 0 ? 'Klient dodany do szkolenia.' : 'Klient już był przypisany.';
} catch (Exception $e) {
    error_log($e->getMessage());
    $response['message'] = 'Error: ' . $e->getMessage();
}

echo json_encode($response);