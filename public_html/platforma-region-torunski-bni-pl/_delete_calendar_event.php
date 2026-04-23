<?php

session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require_once 'db/config.php';

if (isset($_GET['id'])) {

    $event_id = $_GET['id'];
    $pdo = db();

    try {
        $pdo->beginTransaction();

        // Получаем данные события
        $stmt = $pdo->prepare("
            SELECT parent_event_id, title, start_datetime, end_datetime 
            FROM calendar_events 
            WHERE id = ?
        ");
        $stmt->execute([$event_id]);
        $event = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($event) {

            if ($event['parent_event_id'] === null) {

                // Получаем всех детей
                $stmt_children = $pdo->prepare("
                    SELECT title, start_datetime, end_datetime 
                    FROM calendar_events 
                    WHERE parent_event_id = ?
                ");
                $stmt_children->execute([$event_id]);
                $children = $stmt_children->fetchAll(PDO::FETCH_ASSOC);

                // Удаляем детей из training_events
                $stmt_delete_training = $pdo->prepare("
                    DELETE FROM training_events 
                    WHERE title = ? 
                    AND start_datetime = ? 
                    AND end_datetime = ?
                ");

                foreach ($children as $child) {
                    $stmt_delete_training->execute([
                        $child['title'],
                        $child['start_datetime'],
                        $child['end_datetime']
                    ]);
                }

                // Удаляем детей из calendar_events
                $stmt_delete_children = $pdo->prepare("DELETE FROM calendar_events WHERE parent_event_id = ?");
                $stmt_delete_children->execute([$event_id]);
            }

            // Удаляем из training_events (само событие)
            $stmt_delete_training_main = $pdo->prepare("
                DELETE FROM training_events 
                WHERE title = ? 
                AND start_datetime = ? 
                AND end_datetime = ?
            ");
            $stmt_delete_training_main->execute([
                $event['title'],
                $event['start_datetime'],
                $event['end_datetime']
            ]);

            // Удаляем из calendar_events
            $stmt_delete = $pdo->prepare("DELETE FROM calendar_events WHERE id = ?");
            $stmt_delete->execute([$event_id]);
        }

        $pdo->commit();

        header("Location: calendar.php");
        exit();

    } catch (Exception $e) {
        $pdo->rollBack();
        error_log($e->getMessage());
        header("Location: calendar.php?error=db_error");
        exit();
    }

} else {
    header("Location: calendar.php");
    exit();
}