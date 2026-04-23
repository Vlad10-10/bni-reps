<?php

session_start();

require_once 'db/config.php';
require_once 'lib/ErrorHandler.php';
require_once 'lib/WorkflowExceptions.php';

if (!isset($_SESSION['user_id'])) {
    throw new WorkflowNotAllowedException('Authentication required.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $event_id = $_POST['event_id'] ?? null;
    $title = $_POST['title'] ?? '';
    $description = $_POST['description'] ?? '';
    $start_datetime = $_POST['start_datetime'] ?? '';
    $end_datetime = $_POST['end_datetime'] ?? '';
    $event_type_id = $_POST['event_type_id'] ?? null;
    $training_id = $_POST['training_id'] ?? null;
    $update_scope = $_POST['update_scope'] ?? 'one';
    $group_ids = $_POST['group_ids'] ?? [];

    if (empty($event_id) || empty($title) || empty($event_type_id) || !is_array($group_ids)) {
        throw new WorkflowRuleFailedException('Empty fields');
    }

    $pdo = db();

    try {
        $pdo->beginTransaction();

        $event_ids_to_update = [];

        if ($update_scope === 'all') {

            $stmt = $pdo->prepare("SELECT parent_event_id FROM calendar_events WHERE id = ?");
            $stmt->execute([$event_id]);
            $event = $stmt->fetch(PDO::FETCH_ASSOC);

            $parent_event_id = $event['parent_event_id'] ?? $event_id;

            $stmt = $pdo->prepare("
                SELECT id 
                FROM calendar_events 
                WHERE id = ? OR parent_event_id = ?
            ");
            $stmt->execute([$parent_event_id, $parent_event_id]);
            $event_ids_to_update = $stmt->fetchAll(PDO::FETCH_COLUMN);

        } else {
            $event_ids_to_update[] = $event_id;
        }

        // UPDATE calendar
        $stmt_update_event = $pdo->prepare("
            UPDATE calendar_events 
            SET title = ?, description = ?, start_datetime = ?, end_datetime = ?, event_type_id = ?
            WHERE id = ?
        ");

        // groups
        $stmt_delete_groups = $pdo->prepare("DELETE FROM calendar_event_groups WHERE calendar_event_id = ?");
        $stmt_add_groups = $pdo->prepare("INSERT INTO calendar_event_groups (calendar_event_id, bni_group_id) VALUES (?, ?)");

        foreach ($event_ids_to_update as $id) {

            // старые данные
            $stmt_old = $pdo->prepare("
                SELECT title, start_datetime, end_datetime 
                FROM calendar_events 
                WHERE id = ?
            ");
            $stmt_old->execute([$id]);
            $old = $stmt_old->fetch(PDO::FETCH_ASSOC);

            if (!$old) continue;

            // 👉 проверяем было ли training
            $stmt_check_training = $pdo->prepare("
                SELECT id FROM training_events 
                WHERE title = ? AND start_datetime = ? AND end_datetime = ?
            ");
            $stmt_check_training->execute([
                $old['title'],
                $old['start_datetime'],
                $old['end_datetime']
            ]);

            $wasTraining = $stmt_check_training->fetch(PDO::FETCH_ASSOC) ? true : false;
            $isTraining = ($event_type_id == 2);

            // =========================
            // 1. UPDATE calendar_events
            // =========================
            $stmt_update_event->execute([
                $title,
                $description,
                $start_datetime,
                $end_datetime,
                $event_type_id,
                $id
            ]);

            // =========================
            // 2. ЛОГИКА training_events
            // =========================

            // ❌ Был training → стал обычный → удалить
            if ($wasTraining && !$isTraining) {

                $stmt_delete_training = $pdo->prepare("
                    DELETE FROM training_events 
                    WHERE title = ? AND start_datetime = ? AND end_datetime = ?
                ");

                $stmt_delete_training->execute([
                    $old['title'],
                    $old['start_datetime'],
                    $old['end_datetime']
                ]);
            }

            // ➕ НЕ был training → стал training → создать
            if (!$wasTraining && $isTraining) {

                $stmt_insert_training = $pdo->prepare("
                    INSERT INTO training_events 
                    (title, description, start_datetime, end_datetime, training_id) 
                    VALUES (?, ?, ?, ?, ?)
                ");

                $stmt_insert_training->execute([
                    $title,
                    $description,
                    $start_datetime,
                    $end_datetime,
                    $training_id
                ]);
            }

            // 🔄 Был training → остался training → обновить
            if ($wasTraining && $isTraining) {

                $stmt_update_training = $pdo->prepare("
                    UPDATE training_events 
                    SET title = ?, description = ?, training_id = ?, start_datetime = ?, end_datetime = ?
                    WHERE title = ? AND start_datetime = ? AND end_datetime = ?
                ");

                $stmt_update_training->execute([
                    $title,
                    $description,
                    $training_id,
                    $start_datetime,
                    $end_datetime,

                    $old['title'],
                    $old['start_datetime'],
                    $old['end_datetime']
                ]);
            }

            // =========================
            // 3. GROUPS
            // =========================
            $stmt_delete_groups->execute([$id]);

            foreach ($group_ids as $group_id) {
                $stmt_add_groups->execute([$id, $group_id]);
            }
        }

        $pdo->commit();

        header("Location: calendar.php");
        exit();

    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("Error updating event: " . $e->getMessage());
        throw $e;
    }
}