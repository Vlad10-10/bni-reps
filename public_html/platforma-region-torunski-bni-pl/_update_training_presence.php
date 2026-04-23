<?php
require_once 'db/config.php';
header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

$trainingId = isset($_POST['training_id']) ? (int)$_POST['training_id'] : 0;
$personId   = isset($_POST['person_id'])   ? (int)$_POST['person_id']   : 0;
$declared   = isset($_POST['declared'])    ? (int)!!$_POST['declared']  : 0;

if ($trainingId <= 0 || $personId <= 0) {
    $response['message'] = 'Missing training_id or person_id';
    echo json_encode($response); exit;
}

try {
    $pdo  = db();
    $stmt = $pdo->prepare("
        UPDATE training_clients
           SET presence_declaration = :d,
               presence_updated_at  = NOW()
         WHERE training_id = :tid AND person_id = :pid
    ");
    $stmt->execute(['d' => $declared, 'tid' => $trainingId, 'pid' => $personId]);

    if ($stmt->rowCount() === 0) {
        // клиент ещё не приписан — игнорируем (или можно авто-приписать)
        $response['message'] = 'Klient nie jest przypisany do szkolenia.';
        echo json_encode($response); exit;
    }

    $response['success'] = true;
    $response['message'] = $declared ? 'Deklaracja obecności zapisana.' : 'Deklaracja cofnięta.';
} catch (Exception $e) {
    error_log($e->getMessage());
    $response['message'] = 'Error: ' . $e->getMessage();
}

echo json_encode($response);