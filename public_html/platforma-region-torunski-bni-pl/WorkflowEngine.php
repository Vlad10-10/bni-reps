<?php
// Cache-buster: 1720638682
require_once __DIR__ . '/db/config.php';
require_once __DIR__ . '/lib/WorkflowExceptions.php';

class WorkflowEngine
{
    private $pdo;

    public function __construct()
    {
        $this->pdo = db();
    }

    public function getDashboardMatrix(?string $searchTerm = null, ?int $groupId = null, ?int $activeProcessDefinitionId = null, ?int $meetingFilterGroupId = null, ?string $meetingFilterDatetime = null): array
    {
        // 1. Base query for people
        $sql_people = "SELECT p.*, bg.name as bni_group_name FROM people p LEFT JOIN bni_groups bg ON p.bni_group_id = bg.id";
        $params = [];
        $where_clauses = [];

        // 2. Add filter conditions
        if ($searchTerm) {
            $where_clauses[] = "(p.first_name LIKE :search OR p.last_name LIKE :search OR p.company_name LIKE :search OR p.email LIKE :search)";
            $params[':search'] = '%' . $searchTerm . '%';
        }
        if ($groupId) {
            $where_clauses[] = "p.bni_group_id = :group_id";
            $params[':group_id'] = $groupId;
        }

        if ($activeProcessDefinitionId) {
            $terminal_statuses = ['positive', 'negative', 'completed', 'error', 'inactive'];
            $in_clause = implode(',', array_map([$this->pdo, 'quote'], $terminal_statuses));

            $sql_people .= " INNER JOIN process_instances pi ON p.id = pi.person_id";
            $where_clauses[] = "pi.process_definition_id = :active_process_id AND (pi.current_status IS NOT NULL AND pi.current_status NOT IN ($in_clause))";
            $params[':active_process_id'] = $activeProcessDefinitionId;
        }

        if ($meetingFilterGroupId && $meetingFilterDatetime) {
            $meetingId = $this->getOrCreateMeeting($meetingFilterGroupId, $meetingFilterDatetime);
            $sql_people .= " INNER JOIN meeting_attendance ma ON p.id = ma.person_id";
            $where_clauses[] = "ma.meeting_id = :meeting_id";
            $where_clauses[] = "ma.attendance_status IN ('present', 'absent', 'substitute')";
            $params[':meeting_id'] = $meetingId;
        }

        if (!empty($where_clauses)) {
            $sql_people .= " WHERE " . implode(" AND ", $where_clauses);
        }

        $sql_people .= " ORDER BY p.last_name, p.first_name";

        // 3. Execute query to get filtered people
        $stmt_people = $this->pdo->prepare($sql_people);
        $stmt_people->execute($params);
        $people = $stmt_people->fetchAll(PDO::FETCH_ASSOC);

        // 4. Fetch all process definitions with their JSON
        $stmt_defs = $this->pdo->prepare("SELECT id, code, name, definition_json, is_active FROM process_definitions WHERE is_active = 1 AND is_latest = 1 AND subject_scope = 'person' ORDER BY sort_order, name");
        $stmt_defs->execute();
        $process_definitions_raw = $stmt_defs->fetchAll(PDO::FETCH_ASSOC);

        $definitions = [];
        $definition_map = [];
        $codeToIdMap = [];
        foreach ($process_definitions_raw as $def) {
            $codeToIdMap[$def['code']] = $def['id'];
            $definitions[$def['id']] = [
                'id' => $def['id'],
                'code' => $def['code'],
                'name' => $def['name'],
                'is_active' => $def['is_active']
            ];
            $definition_map[$def['id']] = !empty($def['definition_json']) ? json_decode($def['definition_json'], true) : null;
        }

        // 5. Fetch instances ONLY for the filtered people
        $instances = [];
        $person_ids = array_column($people, 'id');
        if (!empty($person_ids)) {
            $placeholders = implode(',', array_fill(0, count($person_ids), '?'));
            $stmt_instances = $this->pdo->prepare("SELECT pi.*, pd.code as process_code, pd.definition_json as pd_definition_json FROM process_instances pi JOIN process_definitions pd ON pi.process_definition_id = pd.id WHERE pi.person_id IN ($placeholders) ORDER BY pi.last_activity_at DESC");
            $stmt_instances->execute($person_ids);
            $instances_data = $stmt_instances->fetchAll(PDO::FETCH_ASSOC);

            foreach ($instances_data as $instance) {
                $enriched_instance = $instance;
                $def_id = $instance['process_definition_id'];
                $node_id = $instance['current_node_id'];

                $definition = !empty($instance['pd_definition_json']) ? json_decode($instance['pd_definition_json'], true) : ($definition_map[$def_id] ?? null);

                if ($definition && isset($definition['type']) && $definition['type'] === 'checklist') {
                    $tasks = $definition['tasks'] ?? [];
                    $instanceData = $instance['data_json'] ? json_decode($instance['data_json'], true) : [];
                    $totalTasks = count($tasks);
                    $completedTasks = 0;
                    if (is_array($instanceData)) {
                        foreach ($tasks as $task) {
                            if (!empty($instanceData[$task['code']])) {
                                $completedTasks++;
                            }
                        }
                    }

                    if ($totalTasks > 0 && $completedTasks === $totalTasks) {
                        $status = 'completed';
                    } elseif ($completedTasks > 0) {
                        $status = 'in_progress';
                    } else {
                        $status = 'inactive';
                    }
                    $enriched_instance['computed_status'] = $status;
                    $enriched_instance['computed_reason'] = "$completedTasks/$totalTasks completed";
                    $enriched_instance['computed_next_step'] = '';
                } else if ($definition && isset($definition['nodes'][$node_id])) {
                    $node_info = $definition['nodes'][$node_id];
                    $enriched_instance['computed_status'] = $node_info['ui_hints']['status'] ?? $instance['current_status'];
                    $enriched_instance['computed_reason'] = $node_info['ui_hints']['reason'] ?? $instance['current_reason'];
                    $enriched_instance['computed_next_step'] = $node_info['ui_hints']['next_step'] ?? $instance['suggested_next_step'];
                } else {
                    $enriched_instance['computed_status'] = $instance['current_status'];
                    $enriched_instance['computed_reason'] = $instance['current_reason'];
                    $enriched_instance['computed_next_step'] = $instance['suggested_next_step'];
                }

                // Use process_code to map to the latest active column
                $code = $instance['process_code'] ?? null;
                if ($code && isset($codeToIdMap[$code])) {
                    $latestDefId = $codeToIdMap[$code];
                    // Only keep the most recently active instance per code (since ordered by last_activity_at DESC)
                    if (!isset($instances[$instance['person_id']][$latestDefId])) {
                        $instances[$instance['person_id']][$latestDefId] = $enriched_instance;
                    }
                }
            }
        }

        // 6. Fetch ancillary data
        $stmt_functions = $this->pdo->query("SELECT * FROM functions ORDER BY display_order");
        $all_functions = $stmt_functions->fetchAll(PDO::FETCH_ASSOC);

        $stmt_person_functions = $this->pdo->query("SELECT user_id, function_id FROM user_functions");
        $person_functions_map = [];
        while ($row = $stmt_person_functions->fetch(PDO::FETCH_ASSOC)) {
            $person_functions_map[$row['user_id']][] = $row['function_id'];
        }

        $stmt_bni_groups = $this->pdo->query("SELECT * FROM bni_groups ORDER BY name");
        $bni_groups = $stmt_bni_groups->fetchAll(PDO::FETCH_ASSOC);

        // 7. Fetch Spotkania columns (upcoming meetings)
        $today = date('Y-m-d H:i:s');
        $spotkania_cols = [];
        $meeting_ids = [];

        // Try event_type_id = 1 first
        foreach ($bni_groups as $bg) {
            $stmt_bg = $this->pdo->prepare(
                "SELECT ce.id as event_id, ce.start_datetime
                 FROM calendar_events ce
                 JOIN calendar_event_groups ceg ON ce.id = ceg.calendar_event_id
                 WHERE ceg.bni_group_id = :group_id
                   AND ce.start_datetime >= :today
                   AND ce.event_type_id = 1
                 ORDER BY ce.start_datetime ASC"
            );
            $stmt_bg->execute([':group_id' => $bg['id'], ':today' => $today]);
            $rows = $stmt_bg->fetchAll(PDO::FETCH_ASSOC);
            if (!empty($rows)) {
                foreach ($rows as $r) {
                    $meetingId = $this->getOrCreateMeeting($bg['id'], $r['start_datetime']);
                    $meeting_ids[] = $meetingId;
                    $spotkania_cols[$bg['id']]['group_id'] = $bg['id'];
                    $spotkania_cols[$bg['id']]['group_name'] = $bg['name'];
                    $spotkania_cols[$bg['id']]['meetings'][] = [
                        'datetime' => $r['start_datetime'],
                        'meeting_id' => $meetingId,
                        'cycle_key' => $bg['id'] . '_' . $r['start_datetime']
                    ];
                }
            }
        }

        // If no meetings found for event_type_id = 1, fallback to any event type
        if (empty($meeting_ids)) {
            foreach ($bni_groups as $bg) {
                $stmt_bg = $this->pdo->prepare(
                    "SELECT ce.id as event_id, ce.start_datetime
                     FROM calendar_events ce
                     JOIN calendar_event_groups ceg ON ce.id = ceg.calendar_event_id
                     WHERE ceg.bni_group_id = :group_id
                       AND ce.start_datetime >= :today
                     ORDER BY ce.start_datetime ASC"
                );
                $stmt_bg->execute([':group_id' => $bg['id'], ':today' => $today]);
                $rows = $stmt_bg->fetchAll(PDO::FETCH_ASSOC);
                if (!empty($rows)) {
                    foreach ($rows as $r) {
                        $meetingId = $this->getOrCreateMeeting($bg['id'], $r['start_datetime']);
                        $meeting_ids[] = $meetingId;
                        $spotkania_cols[$bg['id']]['group_id'] = $bg['id'];
                        $spotkania_cols[$bg['id']]['group_name'] = $bg['name'];
                        $spotkania_cols[$bg['id']]['meetings'][] = [
                            'datetime' => $r['start_datetime'],
                            'meeting_id' => $meetingId,
                            'cycle_key' => $bg['id'] . '_' . $r['start_datetime']
                        ];
                    }
                }
            }
        }

        // Fetch process states for these meetings
        $meeting_processes = [];
        if (!empty($meeting_ids)) {
            $placeholders = implode(',', array_fill(0, count($meeting_ids), '?'));
            $stmt_mp = $this->pdo->prepare(
                "SELECT pi.*, pd.code as process_code, pd.definition_json as pd_definition_json 
                FROM process_instances pi 
                JOIN process_definitions pd ON pi.process_definition_id = pd.id     
                WHERE pi.subject_type = 'meeting' AND pi.subject_id IN ($placeholders)"
            );
            $stmt_mp->execute($meeting_ids);
            $mp_data = $stmt_mp->fetchAll(\PDO::FETCH_ASSOC);

            foreach ($mp_data as $instance) {
                $def_id = $instance['process_definition_id'];
                $node_id = $instance['current_node_id'];
                $definition = !empty($instance['pd_definition_json']) ? json_decode($instance['pd_definition_json'], true) : ($definition_map[$def_id] ?? null);

                if ($definition && isset($definition['nodes'][$node_id])) {
                    $node_info = $definition['nodes'][$node_id];
                    $instance['computed_status'] = $node_info['ui_hints']['status'] ?? $instance['current_status'];
                } else {
                    $instance['computed_status'] = $instance['current_status'];
                }

                $meeting_processes[$instance['subject_id']][$instance['process_code']] = $instance;
            }
        }

        return [
            'people' => $people,
            'definitions' => array_values($definitions),
            'instances' => $instances,
            'all_functions' => $all_functions,
            'person_functions_map' => $person_functions_map,
            'bni_groups' => $bni_groups,
            'spotkania_cols' => $spotkania_cols,
            'meeting_processes' => $meeting_processes,
        ];
    }

    public function startProcess(string $processCode, int $personId, int $userId): int
    {
        $inTransaction = $this->pdo->inTransaction();
        if (!$inTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            // 1. Find active process definition by code.
            $stmt_def = $this->pdo->prepare("SELECT * FROM process_definitions WHERE code = ? AND is_active = 1");
            $stmt_def->execute([$processCode]);
            $definition = $stmt_def->fetch(PDO::FETCH_ASSOC);

            if (!$definition) {
                // If no process definition is found, check if there is a definition for a checklist
                $stmt_def = $this->pdo->prepare("SELECT * FROM process_definitions WHERE id = ?");
                $stmt_def->execute([$processCode]);
                $definition = $stmt_def->fetch(PDO::FETCH_ASSOC);

                if (!$definition) {
                    throw new WorkflowNotFoundException("Process definition with code or id '$processCode' not found.");
                }

                $definition_json = !empty($definition['definition_json']) ? json_decode($definition['definition_json'], true) : [];
                if (empty($definition_json) || $definition_json['type'] !== 'checklist') {
                    throw new WorkflowNotAllowedException("Process definition with code '$processCode' not found or not a checklist.");
                }

                // For checklists, there's no start_node_id, so we can proceed with instance creation
                $startNodeId = null;
            } else {
                $definition_json = !empty($definition['definition_json']) ? json_decode($definition['definition_json'], true) : [];
                if (empty($definition_json) || !isset($definition_json['start_node_id'])) {
                    throw new WorkflowRuleFailedException("Process definition is missing start_node_id.");
                }
                $startNodeId = $definition_json['start_node_id'];
            }

            // 2. Create a new process instance.
            $initialDataJson = null;
            if (isset($definition_json['initial_data'])) {
                $initialDataJson = json_encode($definition_json['initial_data']);
            }

            $stmt_insert = $this->pdo->prepare(
                "INSERT INTO process_instances (person_id, subject_type, subject_id, process_definition_id, current_node_id, current_status, last_activity_at, data_json) VALUES (?, 'person', ?, ?, ?, 'in_progress', NOW(), ?)"
            );
            $stmt_insert->execute([$personId, $personId, $definition['id'], $startNodeId, $initialDataJson]);
            $instanceId = $this->pdo->lastInsertId();

            // 3. Create a system event for process start.
            $this->addEvent($instanceId, 'system', 'Process started.', $startNodeId, [], $userId);

            if (!$inTransaction) {
                $this->pdo->commit();
            }
            return (int)$instanceId;
        } catch (Exception $e) {
            if (!$inTransaction) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function getProcessState(int $instanceId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM process_instances WHERE id = ?");
        $stmt->execute([$instanceId]);
        $instance = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$instance) {
            return null;
        }

        $stmt_def = $this->pdo->prepare("SELECT definition_json FROM process_definitions WHERE id = ?");
        $stmt_def->execute([$instance['process_definition_id']]);
        $definition_json = $stmt_def->fetchColumn();
        $definition = !empty($definition_json) ? json_decode($definition_json, true) : [];

        $currentNodeId = $instance['current_node_id'];
        $nodeInfo = $definition['nodes'][$currentNodeId] ?? null;

        return [
            'instance' => $instance,
            'definition' => $definition,
            'currentNode' => $nodeInfo,
        ];
    }

    public function applyTransition(int $instanceId, string $transitionId, array $inputPayload, int $userId): array
    {
        $inTransaction = $this->pdo->inTransaction();
        if (!$inTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            $state = $this->getProcessState($instanceId);
            if (!$state) {
                throw new WorkflowNotFoundException("Process instance not found.");
            }

            $instance = $state['instance'];
            $definition = $state['definition'];
            $currentNodeId = $instance['current_node_id'];

            $transition = null;
            foreach ($definition['transitions'] as $t) {
                if ($t['from'] === $currentNodeId && $t['id'] === $transitionId) {
                    $transition = $t;
                    break;
                }
            }

            if (!$transition) {
                throw new WorkflowNotAllowedException("Transition not found or not allowed from the current node.");
            }

            // Apply the initial, user-triggered transition
            $newNodeId = $this->applySingleTransition($instanceId, $instance, $definition, $transition, $inputPayload, $userId);
            $instance['current_node_id'] = $newNodeId;

            // Loop for automatic transitions (router nodes)
            for ($i = 0; $i < 10; $i++) {
                $autoTransition = $this->findAutomaticTransition($instance, $definition);
                if ($autoTransition) {
                    $newNodeId = $this->applySingleTransition($instanceId, $instance, $definition, $autoTransition, [], $userId);
                    $instance['current_node_id'] = $newNodeId;
                } else {
                    break;
                }
            }

            if (!$inTransaction) {
                $this->pdo->commit();
            }

            // Refetch the final state of the instance
            $finalState = $this->getProcessState($instanceId)['instance'];
            $finalNodeInfo = $definition['nodes'][$finalState['current_node_id']] ?? null;

            return [
                'instanceId' => $instanceId,
                'currentNodeId' => $finalState['current_node_id'],
                'currentStatus' => $finalNodeInfo['ui_hints']['status'] ?? $finalState['current_status'],
                'currentReason' => $finalNodeInfo['ui_hints']['reason'] ?? $finalState['current_reason'],
                'suggestedNextStep' => $finalNodeInfo['ui_hints']['next_step'] ?? $finalState['suggested_next_step'],
                'lastActivityAt' => $finalState['last_activity_at'],
            ];
        } catch (Exception $e) {
            if (!$inTransaction) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function applySingleTransition(int $instanceId, array &$instance, array $definition, array $transition, array $inputPayload, int $userId): string
    {
        $newNodeId = $transition['to'];
        $newNodeInfo = $definition['nodes'][$newNodeId] ?? null;

        $newStatus = $newNodeInfo['ui_hints']['status'] ?? 'in_progress';
        $newReason = $newNodeInfo['ui_hints']['reason'] ?? '';
        $newNextStep = $newNodeInfo['ui_hints']['next_step'] ?? '';

        $stmt_update = $this->pdo->prepare(
            "UPDATE process_instances SET current_node_id = ?, current_status = ?, current_reason = ?, suggested_next_step = ?, last_activity_at = NOW() WHERE id = ?"
        );
        $stmt_update->execute([
            $newNodeId,
            $newStatus,
            $newReason,
            $newNextStep,
            $instanceId
        ]);

        $message = $inputPayload['note'] ?? $inputPayload['message'] ?? $transition['name'];
        $this->addEvent($instanceId, 'transition_applied', $message, $newNodeId, $inputPayload, $userId);

        if (isset($transition['actions'])) {
            foreach ($transition['actions'] as $action) {
                if ($action['type'] === 'start_process') {
                    $this->executeStartProcessAction($instance['person_id'], $action, $userId);
                } elseif ($action['type'] === 'set_data') {
                    $this->executeSetDataAction($instanceId, $instance, $action, $inputPayload);
                } elseif ($action['type'] === 'increment_data') {
                    $this->executeIncrementDataAction($instanceId, $instance, $action);
                } elseif ($action['type'] === 'reset_data') {
                    $this->executeResetDataAction($instanceId, $instance, $action);
                }
            }
        }

        return $newNodeId;
    }

    private function findAutomaticTransition(array $instance, array $definition): ?array
    {
        $currentNodeId = $instance['current_node_id'];
        foreach ($definition['transitions'] as $transition) {
            if ($transition['from'] === $currentNodeId) {
                if (isset($transition['condition'])) {
                    if ($this->checkTransitionCondition($transition, $instance)) {
                        return $transition;
                    }
                }
            }
        }
        return null;
    }

    public function addNote(int $instanceId, string $message, int $userId): bool
    {
        $state = $this->getProcessState($instanceId);
        if (!$state) {
            throw new WorkflowNotFoundException("Process instance #$instanceId not found.");
        }
        $currentNodeId = $state['instance']['current_node_id'];
        $payload = ['message' => $message];
        $this->addEvent($instanceId, 'note', $message, $currentNodeId, $payload, $userId);
        return true;
    }

    public function applyManualStatus(int $instanceId, string $status, string $reasonOrNote, int $userId): bool
    {
        $inTransaction = $this->pdo->inTransaction();
        if (!$inTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            $state = $this->getProcessState($instanceId);
            if (!$state) {
                throw new WorkflowNotFoundException("Process instance #$instanceId not found.");
            }

            $stmt_update = $this->pdo->prepare(
                "UPDATE process_instances SET current_status = ?, current_reason = ?, last_activity_at = NOW() WHERE id = ?"
            );
            $stmt_update->execute([$status, $reasonOrNote, $instanceId]);

            $currentNodeId = $state['instance']['current_node_id'];
            $message = "Status manually set to '$status'.";
            if (!empty($reasonOrNote)) {
                $message .= " Reason: $reasonOrNote";
            }

            $this->addEvent($instanceId, 'manual_status_change', $message, $currentNodeId, ['status' => $status, 'reason' => $reasonOrNote], $userId);

            if (!$inTransaction) {
                $this->pdo->commit();
            }
            return true;
        } catch (Exception $e) {
            if (!$inTransaction) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function bulkAddNotes(array $notes): array
    {
        $results = [];
        foreach ($notes as $note) {
            try {
                $this->addNote((int)$note['instance_id'], $note['message'], (int)$note['user_id']);
                $results[] = ['instance_id' => $note['instance_id'], 'success' => true];
            } catch (Exception $e) {
                $results[] = ['instance_id' => $note['instance_id'], 'success' => false, 'error' => $e->getMessage()];
            }
        }
        return $results;
    }

    public function bulkManualStatus(array $statuses): array
    {
        $results = [];
        foreach ($statuses as $status) {
            try {
                $this->applyManualStatus((int)$status['instance_id'], $status['status'], $status['reason'] ?? '', (int)$status['user_id']);
                $results[] = ['instance_id' => $status['instance_id'], 'success' => true];
            } catch (Exception $e) {
                $results[] = ['instance_id' => $status['instance_id'], 'success' => false, 'error' => $e->getMessage()];
            }
        }
        return $results;
    }

    public function updateChecklistStatus(int $instanceId, string $taskCode, bool $isChecked, int $userId): array
    {
        $inTransaction = $this->pdo->inTransaction();
        if (!$inTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            // Get current data_json
            $stmt = $this->pdo->prepare("SELECT data_json, process_definition_id FROM process_instances WHERE id = ?");
            $stmt->execute([$instanceId]);
            $instance = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$instance) {
                throw new WorkflowNotFoundException("Process instance #$instanceId not found.");
            }

            $data = $instance['data_json'] ? json_decode($instance['data_json'], true) : [];

            // Update the specific task status
            $data[$taskCode] = $isChecked ? '1' : '0';
            $newDataJson = json_encode($data);

            // Save new data_json
            $stmt_update = $this->pdo->prepare(
                "UPDATE process_instances SET data_json = ?, last_activity_at = CURRENT_TIMESTAMP WHERE id = ?"
            );
            $stmt_update->execute([$newDataJson, $instanceId]);

            // Add an event for the checklist update
            $message = "Checklist task '$taskCode' marked as " . ($isChecked ? 'complete' : 'incomplete') . ".";
            $this->addEvent($instanceId, 'checklist_update', $message, null, ['task' => $taskCode, 'checked' => $isChecked], $userId);

            // Calculate progress
            $stmt_def = $this->pdo->prepare("SELECT definition_json FROM process_definitions WHERE id = ?");
            $stmt_def->execute([$instance['process_definition_id']]);
            $definitionJson = $stmt_def->fetchColumn();
            $definition = json_decode($definitionJson, true);
            $totalTasks = count($definition['tasks'] ?? []);
            $completedTasks = count(array_filter($data));

            if (!$inTransaction) {
                $this->pdo->commit();
            }

            return [
                'success' => true,
                'progress' => [
                    'completed' => $completedTasks,
                    'total' => $totalTasks
                ],
                'lastActivityAt' => date('d/m/y')
            ];
        } catch (Exception $e) {
            if (!$inTransaction) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function addEvent(int $instanceId, string $eventType, string $message, ?string $nodeId, array $payload, int $userId): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO process_events (process_instance_id, event_type, message, node_id, payload_json, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())"
        );
        $stmt->execute([$instanceId, $eventType, $message, $nodeId, json_encode($payload), $userId]);
    }

    public function createNewInstance(int $personId, int $processDefinitionId, int $userId, array $context = []): array
    {
        if (!is_int($processDefinitionId) || $processDefinitionId <= 0) {
            throw new InvalidArgumentException("processDefinitionId must be a positive integer.");
        }
        if (!is_int($personId) || $personId <= 0) {
            throw new InvalidArgumentException("personId must be a positive integer.");
        }

        $stmt_def = $this->pdo->prepare("SELECT definition_json, code, is_active FROM process_definitions WHERE id = ?");
        $stmt_def->execute([$processDefinitionId]);
        $definition = $stmt_def->fetch(PDO::FETCH_ASSOC);

        if (!$definition) {
            throw new WorkflowNotFoundException("Process definition #$processDefinitionId not found.");
        }

        if (empty($definition['is_active'])) {
            throw new WorkflowNotAllowedException("Process is not active and cannot be started.");
        }

        $eligibility = $this->checkEligibility($personId, $processDefinitionId, $context);
        if (!$eligibility['is_eligible']) {
            throw new WorkflowEligibilityException("Person is not eligible to start this process.", $eligibility['reasons']);
        }

        $definition_json = !empty($definition['definition_json']) ? json_decode($definition['definition_json'], true) : [];
        $start_node = $definition_json['start_node_id'] ?? 'start';
        $initial_data_map = $definition_json['initial_data'] ?? [];
        $data_json = !empty($initial_data_map) ? json_encode($initial_data_map) : null;

        $stmt = $this->pdo->prepare(
            "INSERT INTO process_instances (person_id, subject_type, subject_id, process_definition_id, current_node_id, current_status, data_json, last_activity_at) VALUES (?, 'person', ?, ?, ?, 'in_progress', ?, NOW())"
        );
        $stmt->execute([$personId, $personId, $processDefinitionId, $start_node, $data_json]);
        $newInstanceId = $this->pdo->lastInsertId();

        $this->addEvent($newInstanceId, 'process_started', 'Process started', $start_node, ['context' => $context], $userId);

        $stmt = $this->pdo->prepare("SELECT * FROM process_instances WHERE id = ?");
        $stmt->execute([$newInstanceId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function getOrCreateInstanceByDefId(int $personId, int $processDefinitionId, int $userId, array $context = []): ?array
    {
        if (!is_int($processDefinitionId) || $processDefinitionId <= 0) {
            throw new InvalidArgumentException("processDefinitionId must be a positive integer.");
        }
        if (!is_int($personId) || $personId <= 0) {
            throw new InvalidArgumentException("personId must be a positive integer.");
        }

        $instance = $this->getInstanceByDefId($personId, $processDefinitionId);

        if (!$instance) {
            $stmt_def = $this->pdo->prepare("SELECT definition_json, code, is_active FROM process_definitions WHERE id = ?");
            $stmt_def->execute([$processDefinitionId]);
            $definition = $stmt_def->fetch(PDO::FETCH_ASSOC);

            if (!$definition) {
                throw new WorkflowNotFoundException("Process definition #$processDefinitionId not found.");
            }

            if (empty($definition['is_active'])) {
                throw new WorkflowNotAllowedException("Process is not active and cannot be started.");
            }

            $eligibility = $this->checkEligibility($personId, $processDefinitionId, $context);
            if (!$eligibility['is_eligible']) {
                throw new WorkflowEligibilityException("Person is not eligible to start this process.", $eligibility['reasons']);
            }

            $definition_json = !empty($definition['definition_json']) ? json_decode($definition['definition_json'], true) : [];

            $processCode = ($definition_json && isset($definition_json['type']) && $definition_json['type'] === 'checklist')
                ? (string) $processDefinitionId
                : $definition['code'];

            if ($processCode) {
                $instanceId = $this->startProcess($processCode, $personId, $userId);
                if ($instanceId) {
                    $stmt = $this->pdo->prepare("SELECT * FROM process_instances WHERE id = ?");
                    $stmt->execute([$instanceId]);
                    $instance = $stmt->fetch(PDO::FETCH_ASSOC);
                }
            }
        }

        return $instance ?: null;
    }

    public function getInstanceByDefId(int $personId, int $processDefinitionId): ?array
    {
        $stmt_code = $this->pdo->prepare("SELECT code FROM process_definitions WHERE id = ?");
        $stmt_code->execute([$processDefinitionId]);
        $code = $stmt_code->fetchColumn();

        if (!$code) return null;

        $stmt = $this->pdo->prepare("
            SELECT pi.* 
            FROM process_instances pi
            JOIN process_definitions pd ON pi.process_definition_id = pd.id
            WHERE pi.person_id = ? AND pd.code = ?
            ORDER BY pi.last_activity_at DESC, pi.id DESC
            LIMIT 1
        ");
        $stmt->execute([$personId, $code]);
        $instance = $stmt->fetch(PDO::FETCH_ASSOC);
        return $instance ?: null;
    }

    public function getEvents(int $instanceId): array
    {
        $stmt_events = $this->pdo->prepare("SELECT pe.*, p.email as user_email, p.first_name, p.last_name FROM process_events pe JOIN people p ON pe.created_by = p.id WHERE pe.process_instance_id = ? ORDER BY pe.created_at DESC");
        $stmt_events->execute([$instanceId]);
        return $stmt_events->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getAvailableTransitions($instanceId)
    {
        $pdo = db();
        $stmt = $pdo->prepare("SELECT pi.process_definition_id, pi.current_node_id
                             FROM process_instances pi WHERE pi.id = ?");
        $stmt->execute([$instanceId]);
        $inst = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$inst) return [];

        $stmtT = $pdo->prepare("SELECT transition_code, name, from_node_code, to_node_code
                              FROM process_transitions
                              WHERE process_definition_id = ? AND from_node_code = ?
                              ORDER BY sort_order, id");
        $stmtT->execute([$inst['process_definition_id'], $inst['current_node_id']]);

        $out = [];
        foreach ($stmtT->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $out[] = [
                'id'   => $t['transition_code'],
                'name' => $t['name'],
                'from' => $t['from_node_code'],
                'to'   => $t['to_node_code'],
            ];
        }
        return $out;
    }

    public function getChecklistTasks($processDefId)
    {
        $pdo = db();
        $stmt = $pdo->prepare("SELECT task_code AS code, task_name AS name
                             FROM process_checklist_tasks
                             WHERE process_definition_id = ?
                             ORDER BY sort_order, id");
        $stmt->execute([$processDefId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getInstanceData($instanceId)
    {
        $pdo = db();
        $stmt = $pdo->prepare("SELECT field_name, field_value FROM process_instance_data
                             WHERE process_instance_id = ?");
        $stmt->execute([$instanceId]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[$r['field_name']] = $r['field_value'];
        }
        return $out;
    }

    public function setInstanceField($instanceId, $fieldName, $value)
    {
        $pdo = db();
        $pdo->prepare("INSERT INTO process_instance_data (process_instance_id, field_name, field_value)
                   VALUES (?,?,?)
                   ON DUPLICATE KEY UPDATE field_value = VALUES(field_value), updated_at = NOW()")
            ->execute([$instanceId, $fieldName, is_scalar($value) ? (string)$value : json_encode($value)]);
    }

    public function getProcessDefinitionNodes($processDefId)
    {
        $pdo = db();

        $stmtN = $pdo->prepare("SELECT id, node_code, name, node_type, title, status, reason, next_step
                              FROM process_nodes
                              WHERE process_definition_id = ?
                              ORDER BY sort_order, id");
        $stmtN->execute([$processDefId]);
        $nodes = [];
        foreach ($stmtN->fetchAll(PDO::FETCH_ASSOC) as $n) {
            $nodeId = (int)$n['id'];

            $stmtF = $pdo->prepare("SELECT id, field_name, field_label, field_type, is_required, default_value
                                  FROM process_node_fields
                                  WHERE node_id = ?
                                  ORDER BY sort_order, id");
            $stmtF->execute([$nodeId]);
            $fields = [];
            foreach ($stmtF->fetchAll(PDO::FETCH_ASSOC) as $f) {
                $field = [
                    'name'     => $f['field_name'],
                    'label'    => $f['field_label'],
                    'type'     => $f['field_type'],
                    'required' => (bool)$f['is_required'],
                    'default'  => $f['default_value'],
                ];
                if ($f['field_type'] === 'select') {
                    $stmtO = $pdo->prepare("SELECT option_value, option_label
                                          FROM process_node_field_options
                                          WHERE field_id = ?
                                          ORDER BY sort_order, id");
                    $stmtO->execute([$f['id']]);
                    $field['options'] = array_map(
                        fn($o) => ['value' => $o['option_value'], 'label' => $o['option_label']],
                        $stmtO->fetchAll(PDO::FETCH_ASSOC)
                    );
                }
                $fields[] = $field;
            }

            $nodes[$n['node_code']] = [
                'id'        => $n['node_code'],
                'name'      => $n['name'],
                'type'      => $n['node_type'],
                'ui_hints'  => [
                    'title'       => $n['title'],
                    'status'      => $n['status'],
                    'reason'      => $n['reason'],
                    'next_step'   => $n['next_step'],
                    'form_schema' => $fields,
                ],
            ];
        }
        return $nodes;
    }

    public function checkEligibility(int $personId, int $processDefinitionId, array $context = []): array
    {
        $stmt_def = $this->pdo->prepare("SELECT definition_json FROM process_definitions WHERE id = ?");
        $stmt_def->execute([$processDefinitionId]);
        $definition_json = $stmt_def->fetchColumn();

        $definition = !empty($definition_json) ? json_decode($definition_json, true) : [];

        $reasons = [];
        if (empty($definition) || empty($definition['eligibility_rules'])) {
            return ['is_eligible' => true, 'reasons' => []];
        }

        foreach ($definition['eligibility_rules'] as $rule) {
            try {
                $params = $rule['params'] ?? $rule;
                switch ($rule['type']) {
                    case 'checkProcessCompletedRule':
                    case 'process_completed':
                        $this->checkProcessCompletedRule($personId, $params);
                        break;
                    case 'checkProcessDataRule':
                        $this->checkProcessDataRule($personId, $params);
                        break;
                    case 'deny_manual_start':
                        $this->checkDenyManualStartRule($context);
                        break;
                    case 'person_property_equals':
                        $this->checkPersonPropertyEqualsRule($personId, $params);
                        break;
                }
            } catch (WorkflowNotAllowedException $e) {
                $reasons[] = $e->getMessage();
            }
        }

        return ['is_eligible' => empty($reasons), 'reasons' => $reasons];
    }

    private function checkDenyManualStartRule(array $context): void
    {
        if (!isset($context['source']) || $context['source'] !== 'chain') {
            throw new WorkflowNotAllowedException("This process can only be started automatically by another process.");
        }
    }

    private function checkPersonPropertyEqualsRule(int $personId, array $params): void
    {
        $stmt = $this->pdo->prepare("SELECT * FROM people WHERE id = ?");
        $stmt->execute([$personId]);
        $person = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$person) {
            throw new WorkflowNotAllowedException("Person not found.");
        }

        $property = $params['property'];
        $expectedValue = $params['value'];

        if (!isset($person[$property])) {
            throw new WorkflowNotAllowedException("Property '{$property}' not found on person.");
        }

        if ($person[$property] !== $expectedValue) {
            throw new WorkflowNotAllowedException("Person's property '{$property}' is not '{$expectedValue}'.");
        }
    }

    private function checkProcessCompletedRule(int $personId, array $params): void
    {
        $stmt = $this->pdo->prepare("
            SELECT pi.id
            FROM process_instances pi
            JOIN process_definitions pd ON pi.process_definition_id = pd.id
            WHERE pi.person_id = ? AND pd.code = ? AND pi.current_status = ?
            ORDER BY pi.last_activity_at DESC
            LIMIT 1
        ");
        $stmt->execute([$personId, $params['process_code'], $params['expected_status']]);
        $instance = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$instance) {
            throw new WorkflowNotAllowedException("Prerequisite process '{$params['process_code']}' not completed with status '{$params['expected_status']}'.");
        }
    }

    private function checkProcessDataRule(int $personId, array $params): void
    {
        $stmt = $this->pdo->prepare("
            SELECT pi.data_json
            FROM process_instances pi
            JOIN process_definitions pd ON pi.process_definition_id = pd.id
            WHERE pi.person_id = ? AND pd.code = ? AND pi.current_status = ?
            ORDER BY pi.last_activity_at DESC
            LIMIT 1
        ");
        $stmt->execute([$personId, $params['process_code'], $params['expected_status']]);
        $data_json = $stmt->fetchColumn();

        if (!$data_json) {
            throw new WorkflowNotAllowedException("Not eligible to start this process. Prerequisite process '{$params['process_code']}' not found with status '{$params['expected_status']}'.");
        }

        $data = json_decode($data_json, true);
        if (!is_array($data)) {
            $data = [];
        }

        foreach ($params['expected_data'] as $key => $expected_value) {
            if (!isset($data[$key]) || $data[$key] !== $expected_value) {
                throw new WorkflowNotAllowedException("Not eligible. Condition not met: '$key' is not '$expected_value'.");
            }
        }
    }

    private function checkTransitionCondition(array $transition, array $instanceData): bool
    {
        if (!isset($transition['condition'])) {
            return true;
        }

        $condition = $transition['condition'];
        $data = isset($instanceData['data_json']) ? json_decode($instanceData['data_json'], true) : [];

        if (isset($condition['type']) && $condition['type'] === 'always_true') {
            return true;
        }

        if (isset($condition['type']) && $condition['type'] === 'all_true') {
            if (!isset($condition['fields']) || !is_array($condition['fields'])) return false;
            foreach ($condition['fields'] as $f) {
                if (empty($data[$f]) || $data[$f] == '0' || $data[$f] == false) return false;
            }
            return true;
        }

        $field = $condition['field'] ?? null;
        $expectedValue = $condition['value'] ?? null;

        if ($field === null || $expectedValue === null) {
            return false;
        }

        return isset($data[$field]) && $data[$field] === $expectedValue;
    }

    private function executeStartProcessAction(int $personId, array $action, int $userId): void
    {
        $stmt = $this->pdo->prepare("SELECT id FROM process_definitions WHERE code = ?");
        $stmt->execute([$action['process_code']]);
        $processDefinitionId = $stmt->fetchColumn();

        if ($processDefinitionId) {
            $this->getOrCreateInstanceByDefId($personId, $processDefinitionId, $userId, ['source' => 'chain']);
        }
    }

    private function executeSetDataAction(int $instanceId, array &$instance, array $action, array $payload): void
    {
        $dataJson = $instance['data_json'];
        $data = $dataJson ? json_decode($dataJson, true) : [];

        if (isset($action['params']['keys']) && is_array($action['params']['keys'])) {
            foreach ($action['params']['keys'] as $key) {
                if (array_key_exists($key, $payload)) {
                    $data[$key] = $payload[$key];
                }
            }
        }

        if (isset($action['params']['map']) && is_array($action['params']['map'])) {
            foreach ($action['params']['map'] as $key => $val) {
                $data[$key] = $val;
            }
        }

        $newDataJson = json_encode($data);

        // Update the database
        $stmt = $this->pdo->prepare(
            "UPDATE process_instances 
             SET data_json = ?, last_activity_at = CURRENT_TIMESTAMP 
             WHERE id = ?"
        );
        $stmt->execute([$newDataJson, $instanceId]);

        // Also update the in-memory instance for the next step in the chain
        $instance['data_json'] = $newDataJson;
    }

    private function executeIncrementDataAction(int $instanceId, array &$instance, array $action): void
    {
        $dataJson = $instance['data_json'];
        $data = $dataJson ? json_decode($dataJson, true) : [];

        $key = $action['params']['key'] ?? null;
        $by = $action['params']['by'] ?? 1;

        if ($key) {
            $default_base = $action['params']['default_base'] ?? 0;
            $val = isset($data[$key]) ? (int)$data[$key] : $default_base;
            $data[$key] = $val + $by;
        }

        $newDataJson = json_encode($data);
        $stmt = $this->pdo->prepare(
            "UPDATE process_instances 
             SET data_json = ?, last_activity_at = CURRENT_TIMESTAMP 
             WHERE id = ?"
        );
        $stmt->execute([$newDataJson, $instanceId]);
        $instance['data_json'] = $newDataJson;
    }

    private function executeResetDataAction(int $instanceId, array &$instance, array $action): void
    {
        $dataJson = $instance['data_json'];
        $data = $dataJson ? json_decode($dataJson, true) : [];

        if (isset($action['params']['keys']) && is_array($action['params']['keys'])) {
            foreach ($action['params']['keys'] as $key) {
                $data[$key] = null;
            }
        }

        $newDataJson = json_encode($data);
        $stmt = $this->pdo->prepare(
            "UPDATE process_instances 
             SET data_json = ?, last_activity_at = CURRENT_TIMESTAMP 
             WHERE id = ?"
        );
        $stmt->execute([$newDataJson, $instanceId]);
        $instance['data_json'] = $newDataJson;
    }

    public function deleteInstance(int $instanceId): void
    {
        $inTransaction = $this->pdo->inTransaction();
        if (!$inTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            // Delete events
            $stmt_events = $this->pdo->prepare("DELETE FROM process_events WHERE process_instance_id = ?");
            $stmt_events->execute([$instanceId]);

            // Delete instance
            $stmt_instance = $this->pdo->prepare("DELETE FROM process_instances WHERE id = ?");
            $stmt_instance->execute([$instanceId]);

            if (!$inTransaction) {
                $this->pdo->commit();
            }
        } catch (Exception $e) {
            if (!$inTransaction) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function getOrCreateMeeting(int $bniGroupId, string $meetingDatetime): int
    {
        $meetingKey = $bniGroupId . '_' . $meetingDatetime;
        $stmt = $this->pdo->prepare("SELECT id FROM meetings WHERE meeting_key = ?");
        $stmt->execute([$meetingKey]);
        $meetingId = $stmt->fetchColumn();

        if (!$meetingId) {
            $stmt = $this->pdo->prepare("INSERT INTO meetings (bni_group_id, meeting_datetime, meeting_key) VALUES (?, ?, ?)");
            $stmt->execute([$bniGroupId, $meetingDatetime, $meetingKey]);
            $meetingId = $this->pdo->lastInsertId();
        }

        return (int)$meetingId;
    }

    public function getMeetingAttendance(int $meetingId): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM meeting_attendance WHERE meeting_id = ?");
        $stmt->execute([$meetingId]);
        $attendance_raw = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $attendance = [];
        foreach ($attendance_raw as $att) {
            $attendance[$att['person_id']] = $att;
        }

        return $attendance;
    }

    public function updateMeetingAttendance(int $meetingId, int $personId, int $bniGroupId, string $status, int $userId, ?string $guestSurvey = null): void
    {
        $sql = "INSERT INTO meeting_attendance (meeting_id, person_id, bni_group_id, attendance_status, guest_survey, updated_by) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE attendance_status = VALUES(attendance_status), guest_survey = VALUES(guest_survey), updated_by = VALUES(updated_by), bni_group_id = VALUES(bni_group_id)";

        $params = [$meetingId, $personId, $bniGroupId, $status, $guestSurvey, $userId];
        error_log("SQL: $sql");
        error_log("Params: " . json_encode($params));

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
    }

    public function getMeetingAttendanceByGroupAndDate(int $groupId, string $meetingDatetime): array
    {
        $meetingId = $this->getOrCreateMeeting($groupId, $meetingDatetime);
        return $this->getMeetingAttendance($meetingId);
    }

    public function isMemberOfGroup(int $personId, int $bniGroupId): bool
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM people WHERE id = ? AND bni_group_id = ?");
        $stmt->execute([$personId, $bniGroupId]);
        return (int)$stmt->fetchColumn() > 0;
    }

    public function getMeetingDetails(int $personId, int $bniGroupId, string $meetingDatetime): array
    {
        $meetingId = $this->getOrCreateMeeting($bniGroupId, $meetingDatetime);

        $stmt = $this->pdo->prepare("SELECT * FROM meeting_attendance WHERE meeting_id = ? AND person_id = ?");
        $stmt->execute([$meetingId, $personId]);
        $attendance = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($attendance) {
            return $attendance;
        }

        // If no record, return default state
        $isMember = $this->isMemberOfGroup($personId, $bniGroupId);
        return [
            'meeting_id' => $meetingId,
            'cycle_key' => $bniGroupId . '_' . $meetingDatetime,
            'person_id' => $personId,
            'attendance_status' => $isMember ? 'present' : 'none',
            'guest_survey' => null,
        ];
    }

    public function getPeopleDetails(array $personIds): array
    {
        if (empty($personIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($personIds), '?'));

        $sql = "SELECT p.id, p.first_name, p.last_name, p.company_name, p.industry, bg.name as bni_group_name 
                FROM people p 
                LEFT JOIN bni_groups bg ON p.bni_group_id = bg.id
                WHERE p.id IN ($placeholders)";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($personIds);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function startProcessForSubject(string $processCode, string $subjectType, int $subjectId, int $userId, string $mode = 'resume_or_create', ?string $cycleKey = null): int
    {
        $inTransaction = $this->pdo->inTransaction();
        if (!$inTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            $stmt_def = $this->pdo->prepare("SELECT * FROM process_definitions WHERE code = ? AND is_active = 1");
            $stmt_def->execute([$processCode]);
            $definition = $stmt_def->fetch(PDO::FETCH_ASSOC);

            if (!$definition) {
                // If no active definition by code, try by ID if it's a checklist fallback
                $stmt_def = $this->pdo->prepare("SELECT * FROM process_definitions WHERE id = ?");
                $stmt_def->execute([$processCode]);
                $definition = $stmt_def->fetch(PDO::FETCH_ASSOC);

                if (!$definition) {
                    throw new WorkflowNotFoundException("Process definition '$processCode' not found.");
                }

                $definition_json = !empty($definition['definition_json']) ? json_decode($definition['definition_json'], true) : [];
                if (empty($definition_json) || $definition_json['type'] !== 'checklist') {
                    throw new WorkflowNotAllowedException("Process definition '$processCode' not found or not a checklist.");
                }
                $startNodeId = null;
            } else {
                $definition_json = !empty($definition['definition_json']) ? json_decode($definition['definition_json'], true) : [];
                if (empty($definition_json) || !isset($definition_json['start_node_id'])) {
                    throw new WorkflowRuleFailedException("Process definition is missing start_node_id.");
                }
                $startNodeId = $definition_json['start_node_id'];
            }

            $initialDataJson = null;
            if (isset($definition_json['initial_data'])) {
                $initialDataJson = json_encode($definition_json['initial_data']);
            }

            // Map person_id for backward compatibility
            $personId = ($subjectType === 'person') ? $subjectId : 0;

            $stmt_insert = $this->pdo->prepare(
                "INSERT INTO process_instances (person_id, subject_type, subject_id, cycle_key, process_definition_id, current_node_id, current_status, last_activity_at, data_json) VALUES (?, ?, ?, ?, ?, ?, 'in_progress', NOW(), ?)"
            );
            $stmt_insert->execute([$personId, $subjectType, $subjectId, $cycleKey, $definition['id'], $startNodeId, $initialDataJson]);
            $instanceId = $this->pdo->lastInsertId();

            $this->addEvent($instanceId, 'system', 'Process started.', $startNodeId, [], $userId);

            if (!$inTransaction) {
                $this->pdo->commit();
            }
            return (int)$instanceId;
        } catch (Exception $e) {
            if (!$inTransaction) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function getOrCreateInstanceForSubject(int $processDefinitionId, string $subjectType, int $subjectId, int $userId, string $mode = 'resume_or_create', ?string $cycleKey = null): array
    {
        $stmt_def = $this->pdo->prepare("SELECT code, is_active FROM process_definitions WHERE id = ?");
        $stmt_def->execute([$processDefinitionId]);
        $definition = $stmt_def->fetch(PDO::FETCH_ASSOC);

        if (!$definition) {
            throw new WorkflowNotFoundException("Process definition #$processDefinitionId not found.");
        }

        $code = $definition['code'];
        $instance = null;

        if ($mode !== 'create_new_run') {
            $instance = $this->getActiveInstanceForSubject($code, $subjectType, $subjectId, $cycleKey);
        }

        if (!$instance) {
            if (empty($definition['is_active'])) {
                throw new WorkflowNotAllowedException("Process is not active and cannot be started.");
            }
            $instanceId = $this->startProcessForSubject($code, $subjectType, $subjectId, $userId, $mode, $cycleKey);
            $stmt = $this->pdo->prepare("SELECT * FROM process_instances WHERE id = ?");
            $stmt->execute([$instanceId]);
            $instance = $stmt->fetch(PDO::FETCH_ASSOC);
        }

        return $instance;
    }

    public function getActiveInstanceForSubject(string $processCode, string $subjectType, int $subjectId, ?string $cycleKey = null): ?array
    {
        $sql = "
            SELECT pi.*
            FROM process_instances pi
            JOIN process_definitions pd ON pi.process_definition_id = pd.id
            WHERE pi.subject_type = ? AND pi.subject_id = ? AND pd.code = ?
        ";
        $params = [$subjectType, $subjectId, $processCode];

        if ($cycleKey !== null) {
            $sql .= " AND pi.cycle_key = ?";
            $params[] = $cycleKey;
        }

        $sql .= " ORDER BY pi.last_activity_at DESC, pi.id DESC LIMIT 1";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $instance = $stmt->fetch(PDO::FETCH_ASSOC);
        return $instance ?: null;
    }

    public function getInstancesHistoryForSubject(string $processCode, string $subjectType, int $subjectId, int $limit = 5): array
    {
        $sql = "
            SELECT pi.*
            FROM process_instances pi
            JOIN process_definitions pd ON pi.process_definition_id = pd.id
            WHERE pi.subject_type = ? AND pi.subject_id = ? AND pd.code = ?
            ORDER BY pi.last_activity_at DESC, pi.id DESC
            LIMIT ?
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(1, $subjectType, PDO::PARAM_STR);
        $stmt->bindValue(2, $subjectId, PDO::PARAM_INT);
        $stmt->bindValue(3, $processCode, PDO::PARAM_STR);
        $stmt->bindValue(4, $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getOrCreateInstanceBySubject(string $subjectType, int $subjectId, string $processCode, int $userId, string $mode = 'resume_or_create'): array
    {
        if (!in_array($subjectType, ['person', 'meeting', 'bni_group', 'organization'])) {
            throw new \InvalidArgumentException("Invalid subjectType.");
        }
        if ($subjectId <= 0) {
            throw new \InvalidArgumentException("subjectId must be > 0.");
        }
        if (empty($processCode)) {
            throw new \InvalidArgumentException("processCode cannot be empty.");
        }

        $inTransaction = $this->pdo->inTransaction();
        if (!$inTransaction) {
            $this->pdo->beginTransaction();
        }

        try {
            $sql = "SELECT * FROM process_definitions WHERE code = ? AND is_active = 1 AND subject_scope = ? ORDER BY version DESC, id DESC LIMIT 1";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$processCode, $subjectType]);
            $definition = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$definition) {
                $stmt = $this->pdo->prepare("SELECT * FROM process_definitions WHERE code = ? AND is_active = 1 ORDER BY version DESC, id DESC LIMIT 1");
                $stmt->execute([$processCode]);
                $definition = $stmt->fetch(\PDO::FETCH_ASSOC);
                if (!$definition) {
                    throw new WorkflowNotFoundException("No active process definition found for code '$processCode'");
                }
            }

            $defId = $definition['id'];
            $defJson = json_decode($definition['definition_json'], true);
            $startNodeId = $defJson['start_node_id'] ?? null;
            if (!$startNodeId) {
                throw new \Exception("Process definition missing start_node_id");
            }

            $instance = null;
            if ($mode === 'resume_or_create') {
                $stmt = $this->pdo->prepare(
                    "SELECT pi.* FROM process_instances pi
                    JOIN process_definitions pd ON pi.process_definition_id = pd.id
                    WHERE pi.subject_type = ? AND pi.subject_id = ? AND pd.code = ?
                    ORDER BY pi.id DESC LIMIT 1"
                );
                $stmt->execute([$subjectType, $subjectId, $processCode]);
                $instance = $stmt->fetch(\PDO::FETCH_ASSOC);
            }

            if (!$instance) {
                $stmt = $this->pdo->prepare(
                    "SELECT MAX(pi.run_number) 
                    FROM process_instances pi
                    JOIN process_definitions pd ON pi.process_definition_id = pd.id
                    WHERE pi.subject_type = ? AND pi.subject_id = ? AND pd.code = ?"
                );
                $stmt->execute([$subjectType, $subjectId, $processCode]);
                $maxRun = (int)$stmt->fetchColumn();
                $runNumber = $maxRun + 1;

                $personIdVal = ($subjectType === 'person') ? $subjectId : null;
                $status = $defJson['nodes'][$startNodeId]['ui_hints']['status'] ?? 'in_progress';
                $reason = $defJson['nodes'][$startNodeId]['ui_hints']['reason'] ?? '';
                $nextStep = $defJson['nodes'][$startNodeId]['ui_hints']['next_step'] ?? '';

                $stmt = $this->pdo->prepare(
                    "INSERT INTO process_instances 
                    (subject_type, subject_id, person_id, process_definition_id, current_node_id, current_status, current_reason, suggested_next_step, run_number, last_activity_at, data_json)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), '{}')"
                );
                $stmt->execute([
                    $subjectType,
                    $subjectId,
                    $personIdVal,
                    $defId,
                    $startNodeId,
                    $status,
                    $reason,
                    $nextStep,
                    $runNumber
                ]);

                $instanceId = $this->pdo->lastInsertId();
                $this->addEvent($instanceId, 'system', 'Process started.', $startNodeId, [], $userId);

                $stmt = $this->pdo->prepare("SELECT * FROM process_instances WHERE id = ?");
                $stmt->execute([$instanceId]);
                $instance = $stmt->fetch(\PDO::FETCH_ASSOC);
            }

            if (!$inTransaction) {
                $this->pdo->commit();
            }

            return [
                'instance_id' => $instance['id'],
                'process_definition_id' => $instance['process_definition_id'],
                'process_code' => $processCode,
                'subject_type' => $instance['subject_type'],
                'subject_id' => $instance['subject_id'],
                'person_id' => $instance['person_id'],
                'current_node_id' => $instance['current_node_id'],
                'current_status' => $instance['current_status'],
                'last_activity_at' => $instance['last_activity_at'],
                'data_json' => $instance['data_json']
            ];
        } catch (\Exception $e) {
            if (!$inTransaction) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}