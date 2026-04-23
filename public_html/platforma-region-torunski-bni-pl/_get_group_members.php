<?php
require_once 'db/config.php';
header('Content-Type: application/json');
$groupId = isset($_GET['group_id']) ? (int)$_GET['group_id'] : null;
if (!$groupId) {
    echo json_encode([]);
    exit;
}
$pdo = db();
$hasPresenceCol = false;
$colStmt = $pdo->prepare("SHOW COLUMNS FROM people LIKE 'presence_confirm'");
$colStmt->execute();
if ($colStmt->fetch()) {
    $hasPresenceCol = true;
}

// Select columns (presence_confirm may not exist)
if ($hasPresenceCol) {
    $selectCols = "id, first_name, last_name, bni_group_id, role, presence_confirm";
} else {
    $selectCols = "id, first_name, last_name, bni_group_id, role, NULL as presence_confirm";
}

// 1) Fetch members of the group
$stmt = $pdo->prepare("SELECT $selectCols FROM people WHERE bni_group_id = ? ORDER BY last_name, first_name");
$stmt->execute([$groupId]);
$members = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 2) Fetch all guests (role = 'guest') so frontend can decide which guests to include (presence filtering done in PHP/JS)
$guestStmt = $pdo->prepare("SELECT $selectCols FROM people WHERE role = 'guest' ORDER BY last_name, first_name");
$guestStmt->execute();
$guestsAll = $guestStmt->fetchAll(PDO::FETCH_ASSOC);

// Merge: include guests that aren't already group members
$memberIds = array_column($members, 'id');
$guests = [];
foreach ($guestsAll as $g) {
    if (!in_array($g['id'], $memberIds)) {
        $guests[] = $g;
    }
}

// Return members first then guests (frontend will order guests first if desired)
$rows = array_merge($members, $guests);
echo json_encode($rows);
