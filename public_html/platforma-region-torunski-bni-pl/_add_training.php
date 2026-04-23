<?php

require_once 'db/config.php';

if (isset($_POST['add'])) {

    $name = $_POST['name'];
    $description = $_POST['description'];

    // если display_order не передаётся — можно задать автоматически
    $pdo = db();

    // получаем максимальный порядок + 1
    $stmt = $pdo->query("SELECT MAX(display_order) as max_order FROM training");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $display_order = $row['max_order'] + 1;

    $stmt = $pdo->prepare("INSERT INTO training (name, description, display_order) VALUES (?, ?, ?)");
    $stmt->execute([$name, $description, $display_order]);

    session_start();
    $_SESSION['success_message'] = 'Training added successfully.';

    header('Location: training.php');
    exit;
}