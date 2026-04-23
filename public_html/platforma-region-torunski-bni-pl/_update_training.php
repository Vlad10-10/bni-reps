<?php

require_once __DIR__ . '/db/config.php';

session_start();

if (isset($_POST['edit'])) {

    $id = $_POST['id'];
    $name = $_POST['name'];
    $description = $_POST['description'];
    $display_order = $_POST['display_order'] ?? 0;

    if (empty($name) || empty($id)) {
        $_SESSION['error_message'] = 'Name and ID are required.';
        header('Location: training.php');
        exit;
    }

    try {
        $pdo = db();

        $stmt = $pdo->prepare("
            UPDATE training 
            SET name = :name, 
                description = :description, 
                display_order = :display_order 
            WHERE id = :id
        ");

        $stmt->bindParam(':id', $id, PDO::PARAM_INT);
        $stmt->bindParam(':name', $name);
        $stmt->bindParam(':description', $description);
        $stmt->bindParam(':display_order', $display_order, PDO::PARAM_INT);

        $stmt->execute();

        $_SESSION['success_message'] = 'Training updated successfully!';
    } catch (PDOException $e) {
        $_SESSION['error_message'] = 'Error updating training: ' . $e->getMessage();
    }
}

header('Location: training.php');
exit;