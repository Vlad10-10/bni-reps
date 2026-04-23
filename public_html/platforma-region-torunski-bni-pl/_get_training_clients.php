<?php
require_once 'db/config.php';
header('Content-Type: application/json');

$response = ['success' => false, 'message' => '', 'clients' => []];

$trainingId = isset($_GET['training_id']) ? (int)$_GET['training_id'] : 0;
if ($trainingId <= 0) {
    $response['message'] = 'Missing training_id';
    echo json_encode($response); exit;
}

try {
    $pdo = db();

    // Все активные люди + инфа о приписке к этому тренингу
    $stmt = $pdo->prepare("
        SELECT p.id, p.first_name, p.last_name, p.email, p.phone,
               p.company_name, p.role, p.active, p.person_photo_path,
               tc.id IS NOT NULL AS assigned,
               COALESCE(tc.presence_declaration, 0) AS presence_declaration
        FROM people p
        LEFT JOIN training_clients tc
               ON tc.person_id = p.id AND tc.training_id = :tid
        ORDER BY assigned DESC, p.last_name, p.first_name
    ");
    $stmt->execute(['tid' => $trainingId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {
        $r['assigned']              = (bool)$r['assigned'];
        $r['presence_declaration']  = (bool)$r['presence_declaration'];
    }

    $response['success'] = true;
    $response['clients'] = $rows;
} catch (Exception $e) {
    error_log($e->getMessage());
    $response['message'] = 'Error: ' . $e->getMessage();
}

echo json_encode($response);