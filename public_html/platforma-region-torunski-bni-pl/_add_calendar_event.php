<?php
require_once 'db/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $title = $_POST['title'] ?? '';
    $description = $_POST['description'] ?? '';
    $start_datetime = $_POST['start_datetime'] ?? '';
    $end_datetime = $_POST['end_datetime'] ?? '';
    $event_type_id = $_POST['event_type_id'] ?? null;
    $training_id = $_POST['training_id'] ?? null;

    $recurrence = $_POST['recurrence'] ?? '';
    $recurrence_end_date = $_POST['recurrence_end_date'] ?? '';

    if (empty($recurrence)) $recurrence = null;
    if (empty($recurrence_end_date)) $recurrence_end_date = null;

    if (empty($title) || empty($start_datetime) || empty($end_datetime) || empty($event_type_id)) {
        header("Location: calendar.php?error=empty_fields");
        exit();
    }

    $isTraining = ($event_type_id == 2);


    if ($isTraining && empty($training_id)) {
        header("Location: calendar.php?error=no_training_selected");
        exit();
    }

    $pdo = db();

    try {
        $pdo->beginTransaction();

        // =========================
        // 1. MAIN EVENT (calendar_events)
        // =========================
        $stmt = $pdo->prepare("
            INSERT INTO calendar_events 
            (title, description, start_datetime, end_datetime, event_type_id, recurrence, recurrence_end_date) 
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $title,
            $description,
            $start_datetime,
            $end_datetime,
            $event_type_id,
            $recurrence,
            $recurrence_end_date
        ]);

        $calendar_event_id = $pdo->lastInsertId();

        // =========================
        // 2. TRAINING EVENT (если нужно)
        // =========================
        $training_event_id = null;

        if ($isTraining) {
            $stmt_training = $pdo->prepare("
                INSERT INTO training_events 
                (title, description, start_datetime, end_datetime, training_id, recurrence, recurrence_end_date) 
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt_training->execute([
                $title,
                $description,
                $start_datetime,
                $end_datetime,
                $training_id,
                $recurrence,
                $recurrence_end_date,
                
            ]);

            $training_event_id = $pdo->lastInsertId();
        }

        $parent_event_id = $calendar_event_id;

        // =========================
        // 3. GROUPS
        // =========================
        if (isset($_POST['group_ids']) && is_array($_POST['group_ids'])) {

            // calendar groups
            $stmt_groups = $pdo->prepare("
                INSERT INTO calendar_event_groups (calendar_event_id, bni_group_id) 
                VALUES (?, ?)
            ");

            foreach ($_POST['group_ids'] as $group_id) {
                $stmt_groups->execute([$calendar_event_id, $group_id]);
            }

            // training groups
            if ($isTraining && $training_event_id) {
                $stmt_groups_training = $pdo->prepare("
                    INSERT INTO training_event_groups (training_event_id, bni_group_id) 
                    VALUES (?, ?)
                ");

                foreach ($_POST['group_ids'] as $group_id) {
                    $stmt_groups_training->execute([$training_event_id, $group_id]);
                }
            }

        } else {
            throw new Exception("Group IDs are required.");
        }

        // =========================
        // 4. RECURRENCE
        // =========================
        if ($recurrence && !empty($recurrence_end_date)) {

            $start_date = new DateTime($start_datetime);
            $end_date = new DateTime($end_datetime);
            $recurrence_end = new DateTime($recurrence_end_date);

            $interval_spec = '';

            switch ($recurrence) {
                case 'daily': $interval_spec = 'P1D'; break;
                case 'weekly': $interval_spec = 'P1W'; break;
                case 'monthly': $interval_spec = 'P1M'; break;
            }

            if ($interval_spec) {

                $interval = new DateInterval($interval_spec);
                $period_start = clone $start_date;
                $period_start->add($interval);

                $period = new DatePeriod($period_start, $interval, $recurrence_end);

                // подготовка запросов
                $stmt_recur_calendar = $pdo->prepare("
                    INSERT INTO calendar_events 
                    (title, description, start_datetime, end_datetime, event_type_id, parent_event_id) 
                    VALUES (?, ?, ?, ?, ?, ?)
                ");

                if ($isTraining) {
                    $stmt_recur_training = $pdo->prepare("
                        INSERT INTO training_events 
                        (title, description, start_datetime, end_datetime, training_id, parent_event_id) 
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");

                    $stmt_recur_groups_training = $pdo->prepare("
                        INSERT INTO training_event_groups (training_event_id, bni_group_id) 
                        VALUES (?, ?)
                    ");
                }

                $stmt_recur_groups_calendar = $pdo->prepare("
                    INSERT INTO calendar_event_groups (calendar_event_id, bni_group_id) 
                    VALUES (?, ?)
                ");

                foreach ($period as $date) {

                    $new_start = $date->format('Y-m-d H:i:s');

                    $end_clone = clone $date;
                    $new_end = $end_clone
                        ->add($start_date->diff($end_date))
                        ->format('Y-m-d H:i:s');

                    // calendar insert
                    $stmt_recur_calendar->execute([
                        $title,
                        $description,
                        $new_start,
                        $new_end,
                        $event_type_id,
                        $parent_event_id
                    ]);

                    $new_calendar_id = $pdo->lastInsertId();

                    // calendar groups
                    foreach ($_POST['group_ids'] as $group_id) {
                        $stmt_recur_groups_calendar->execute([$new_calendar_id, $group_id]);
                    }

                    // training insert
                    if ($isTraining) {

                        $stmt_recur_training->execute([
                            $title,
                            $description,
                            $new_start,
                            $new_end,
                            $training_id,
                            $parent_event_id,
                            $new_calendar_id
                        ]);

                        $new_training_id = $pdo->lastInsertId();

                        foreach ($_POST['group_ids'] as $group_id) {
                            $stmt_recur_groups_training->execute([$new_training_id, $group_id]);
                        }
                    }
                }
            }
        }

        $pdo->commit();

        header("Location: calendar.php");
        exit();

    } catch (Exception $e) {

        $pdo->rollBack();
        error_log($e->getMessage());

echo "ERROR: " . $e->getMessage();
exit();
    }
}