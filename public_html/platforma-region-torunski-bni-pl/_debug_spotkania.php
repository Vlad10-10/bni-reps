<?php
require_once 'WorkflowEngine.php';

$we = new WorkflowEngine();
$result = $we->getDashboardMatrix();
header('Content-Type: application/json');
echo json_encode([
    'spotkania_cols' => $result['spotkania_cols'] ?? [],
    'meeting_processes' => array_keys($result['meeting_processes'] ?? []),
    'bni_groups_count' => count($result['bni_groups'] ?? []),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
