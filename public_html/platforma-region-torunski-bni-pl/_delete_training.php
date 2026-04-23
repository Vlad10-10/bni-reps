<?php

require_once __DIR__ . '/db/config.php';

session_start();

if (isset($_GET['id'])) {

    $id = (int) $_GET['id'];

    try {
        $pdo = db();

        $stmt = $pdo->prepare("DELETE FROM training WHERE id = :id");
        $stmt->bindParam(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $_SESSION['success_message'] = 'Training deleted successfully!';
    } catch (PDOException $e) {
        $_SESSION['error_message'] = 'Error deleting training: ' . $e->getMessage();
    }
}

header('Location: training.php');
exit;