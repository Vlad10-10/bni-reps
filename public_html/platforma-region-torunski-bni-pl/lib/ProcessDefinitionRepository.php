<?php
/**
 * ProcessDefinitionRepository
 *
 * Reads/writes a process definition using the relational tables created in
 * migration 042, and exposes an array shape IDENTICAL to the legacy
 * `definition_json` format, so that existing WorkflowEngine logic keeps
 * working with the smallest possible change.
 *
 * Legacy shape returned by load():
 * [
 *   'start_node_id' => '...',
 *   'nodes' => [
 *      'node_key' => [
 *         'id' => 'node_key',
 *         'name' => '...',
 *         'ui_hints' => [
 *            'title' => '...', 'status' => '...', 'reason' => '...',
 *            'next_step' => '...',
 *            'form_schema' => [ ['name'=>..,'label'=>..,'type'=>..], ... ]
 *         ]
 *      ], ...
 *   ],
 *   'transitions' => [
 *      [
 *        'id' => '...', 'name' => '...', 'from' => '...', 'to' => '...',
 *        'condition' => ['type' => 'all_true', 'fields' => [...]]  // optional
 *        'actions'   => [ ['type'=>'set_data', 'params'=>['keys'=>[...]]], ... ]  // optional
 *      ], ...
 *   ],
 *   'eligibility_rules' => [...],
 *   'initial_data'      => ['k'=>'v', ...]
 * ]
 */
class ProcessDefinitionRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Load a definition in legacy array shape.
     */
    public function load(int $processDefinitionId): array
    {
        $nodes = $this->loadNodes($processDefinitionId);
        $transitions = $this->loadTransitions($processDefinitionId);
        $rules = $this->loadEligibilityRules($processDefinitionId);
        $initial = $this->loadInitialData($processDefinitionId);

        $startNodeId = null;
        foreach ($nodes as $nodeKey => $node) {
            if (!empty($node['_is_start'])) {
                $startNodeId = $nodeKey;
                break;
            }
        }

        // Strip internal flag before returning
        foreach ($nodes as &$n) {
            unset($n['_is_start']);
        }
        unset($n);

        $out = [
            'start_node_id' => $startNodeId,
            'nodes' => $nodes,
            'transitions' => $transitions,
        ];
        if (!empty($rules)) {
            $out['eligibility_rules'] = $rules;
        }
        if (!empty($initial)) {
            $out['initial_data'] = $initial;
        }
        return $out;
    }

    /**
     * Save from POST payload coming from the new (non-JSON) UI.
     * Expected POST keys are documented in _save_process_definition.php.
     */
    public function saveFromPost(int $processDefinitionId, array $post): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->wipe($processDefinitionId);

            // Nodes
            $nodes = $post['nodes'] ?? [];
            $startNodeKey = $post['start_node_key'] ?? null;
            $nodeKeyToId = [];
            $order = 0;
            foreach ($nodes as $node) {
                $key = trim((string)($node['key'] ?? ''));
                if ($key === '') {
                    continue;
                }
                $stmt = $this->pdo->prepare("
                    INSERT INTO process_nodes
                        (process_definition_id, node_key, name, is_start,
                         ui_title, ui_status, ui_reason, ui_next_step, sort_order)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $processDefinitionId,
                    $key,
                    $node['name'] ?? $key,
                    ($key === $startNodeKey) ? 1 : 0,
                    $node['ui_title'] ?? null,
                    $node['ui_status'] ?? null,
                    $node['ui_reason'] ?? null,
                    $node['ui_next_step'] ?? null,
                    $order++,
                ]);
                $nodeId = (int)$this->pdo->lastInsertId();
                $nodeKeyToId[$key] = $nodeId;

                $fields = $node['fields'] ?? [];
                $fOrder = 0;
                foreach ($fields as $f) {
                    $fname = trim((string)($f['name'] ?? ''));
                    if ($fname === '') continue;
                    $stmtF = $this->pdo->prepare("
                        INSERT INTO process_node_form_fields
                            (node_id, field_name, field_label, field_type, sort_order)
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    $stmtF->execute([
                        $nodeId,
                        $fname,
                        $f['label'] ?? $fname,
                        $f['type'] ?? 'checkbox',
                        $fOrder++,
                    ]);
                }
            }

            // Transitions
            $transitions = $post['transitions'] ?? [];
            $tOrder = 0;
            foreach ($transitions as $t) {
                $key  = trim((string)($t['key']  ?? ''));
                $from = trim((string)($t['from'] ?? ''));
                $to   = trim((string)($t['to']   ?? ''));
                if ($key === '' || $from === '' || $to === '') {
                    continue;
                }

                $cType = $t['condition_type'] ?? null;
                $cFields = null;
                $cField = null;
                $cValue = null;

                if ($cType === 'all_true') {
                    $raw = $t['condition_fields'] ?? '';
                    if (is_array($raw)) {
                        $raw = implode(',', $raw);
                    }
                    $cFields = trim((string)$raw);
                } elseif ($cType === 'field_equals') {
                    $cField = $t['condition_field'] ?? null;
                    $cValue = $t['condition_value'] ?? null;
                } elseif ($cType === '' || $cType === null) {
                    $cType = null;
                }

                $stmt = $this->pdo->prepare("
                    INSERT INTO process_transitions
                        (process_definition_id, transition_key, name, from_node, to_node,
                         condition_type, condition_fields, condition_field, condition_value, sort_order)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $processDefinitionId,
                    $key,
                    $t['name'] ?? $key,
                    $from,
                    $to,
                    $cType,
                    $cFields,
                    $cField,
                    $cValue,
                    $tOrder++,
                ]);
                $transitionId = (int)$this->pdo->lastInsertId();

                $actions = $t['actions'] ?? [];
                $aOrder = 0;
                foreach ($actions as $a) {
                    $type = $a['type'] ?? '';
                    if ($type === '') continue;

                    $paramKeys = $a['keys'] ?? null;
                    if (is_array($paramKeys)) $paramKeys = implode(',', $paramKeys);

                    $stmtA = $this->pdo->prepare("
                        INSERT INTO process_transition_actions
                            (transition_id, action_type, param_keys, param_map_json,
                             param_key, param_by, param_default_base, param_process_code, sort_order)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmtA->execute([
                        $transitionId,
                        $type,
                        $paramKeys !== null && $paramKeys !== '' ? $paramKeys : null,
                        !empty($a['map_json']) ? $a['map_json'] : null,
                        $a['key'] ?? null,
                        isset($a['by']) && $a['by'] !== '' ? (int)$a['by'] : null,
                        isset($a['default_base']) && $a['default_base'] !== '' ? (int)$a['default_base'] : null,
                        $a['process_code'] ?? null,
                        $aOrder++,
                    ]);
                }
            }

            // Eligibility rules
            $rules = $post['eligibility_rules'] ?? [];
            $rOrder = 0;
            foreach ($rules as $r) {
                $type = $r['type'] ?? '';
                if ($type === '') continue;
                $stmt = $this->pdo->prepare("
                    INSERT INTO process_eligibility_rules
                        (process_definition_id, rule_type, process_code, expected_status,
                         property_name, expected_value, expected_data_json, sort_order)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $processDefinitionId,
                    $type,
                    $r['process_code'] ?? null,
                    $r['expected_status'] ?? null,
                    $r['property'] ?? null,
                    $r['value'] ?? null,
                    !empty($r['expected_data_json']) ? $r['expected_data_json'] : null,
                    $rOrder++,
                ]);
            }

            // Initial data
            $initial = $post['initial_data'] ?? [];
            foreach ($initial as $row) {
                $k = trim((string)($row['key'] ?? ''));
                if ($k === '') continue;
                $stmt = $this->pdo->prepare("
                    INSERT INTO process_initial_data (process_definition_id, data_key, data_value)
                    VALUES (?, ?, ?)
                ");
                $stmt->execute([$processDefinitionId, $k, $row['value'] ?? null]);
            }

            // Clear legacy JSON column so we have a single source of truth
            $stmt = $this->pdo->prepare("UPDATE process_definitions SET definition_json = NULL, start_node_id = ? WHERE id = ?");
            $stmt->execute([$startNodeKey, $processDefinitionId]);

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Back-fill relational rows from an existing legacy JSON array (migration 043).
     */
    public function saveFromLegacyArray(int $processDefinitionId, array $def): void
    {
        // Translate legacy array into the same POST shape used by saveFromPost
        $post = [
            'start_node_key' => $def['start_node_id'] ?? null,
            'nodes' => [],
            'transitions' => [],
            'eligibility_rules' => [],
            'initial_data' => [],
        ];

        foreach (($def['nodes'] ?? []) as $key => $node) {
            $fields = [];
            foreach ($node['ui_hints']['form_schema'] ?? [] as $f) {
                $fields[] = [
                    'name'  => $f['name'] ?? '',
                    'label' => $f['label'] ?? ($f['name'] ?? ''),
                    'type'  => $f['type']  ?? 'checkbox',
                ];
            }
            $post['nodes'][] = [
                'key'          => $key,
                'name'         => $node['name'] ?? $key,
                'ui_title'     => $node['ui_hints']['title']     ?? null,
                'ui_status'    => $node['ui_hints']['status']    ?? null,
                'ui_reason'    => $node['ui_hints']['reason']    ?? null,
                'ui_next_step' => $node['ui_hints']['next_step'] ?? null,
                'fields'       => $fields,
            ];
        }

        foreach (($def['transitions'] ?? []) as $t) {
            $condType = null; $condFields = null; $condField = null; $condValue = null;
            if (isset($t['condition'])) {
                $c = $t['condition'];
                $condType = $c['type'] ?? null;
                if ($condType === 'all_true') {
                    $condFields = implode(',', $c['fields'] ?? []);
                } elseif (!empty($c['field'])) {
                    $condType = 'field_equals';
                    $condField = $c['field'];
                    $condValue = (string)($c['value'] ?? '');
                }
            }

            $actions = [];
            foreach ($t['actions'] ?? [] as $a) {
                $actions[] = [
                    'type'         => $a['type'] ?? '',
                    'keys'         => isset($a['params']['keys']) ? implode(',', $a['params']['keys']) : null,
                    'map_json'     => isset($a['params']['map']) ? json_encode($a['params']['map']) : null,
                    'key'          => $a['params']['key'] ?? null,
                    'by'           => $a['params']['by'] ?? null,
                    'default_base' => $a['params']['default_base'] ?? null,
                    'process_code' => $a['process_code'] ?? ($a['params']['process_code'] ?? null),
                ];
            }

            $post['transitions'][] = [
                'key'              => $t['id']   ?? '',
                'name'             => $t['name'] ?? '',
                'from'             => $t['from'] ?? '',
                'to'               => $t['to']   ?? '',
                'condition_type'   => $condType,
                'condition_fields' => $condFields,
                'condition_field'  => $condField,
                'condition_value'  => $condValue,
                'actions'          => $actions,
            ];
        }

        foreach (($def['eligibility_rules'] ?? []) as $r) {
            $params = $r['params'] ?? $r;
            $post['eligibility_rules'][] = [
                'type'             => $r['type'] ?? '',
                'process_code'     => $params['process_code']    ?? null,
                'expected_status'  => $params['expected_status'] ?? null,
                'property'         => $params['property']        ?? null,
                'value'            => $params['value']           ?? null,
                'expected_data_json' => isset($params['expected_data']) ? json_encode($params['expected_data']) : null,
            ];
        }

        foreach (($def['initial_data'] ?? []) as $k => $v) {
            $post['initial_data'][] = ['key' => (string)$k, 'value' => (string)$v];
        }

        $this->saveFromPost($processDefinitionId, $post);
    }

    // ---------- internals ----------

    private function wipe(int $processDefinitionId): void
    {
        // ON DELETE CASCADE handles child tables
        $this->pdo->prepare("DELETE FROM process_nodes             WHERE process_definition_id = ?")->execute([$processDefinitionId]);
        $this->pdo->prepare("DELETE FROM process_transitions       WHERE process_definition_id = ?")->execute([$processDefinitionId]);
        $this->pdo->prepare("DELETE FROM process_eligibility_rules WHERE process_definition_id = ?")->execute([$processDefinitionId]);
        $this->pdo->prepare("DELETE FROM process_initial_data      WHERE process_definition_id = ?")->execute([$processDefinitionId]);
    }

    private function loadNodes(int $pdId): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM process_nodes WHERE process_definition_id = ? ORDER BY sort_order, id");
        $stmt->execute([$pdId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $nodes = [];
        $nodeIds = [];
        foreach ($rows as $r) {
            $nodes[$r['node_key']] = [
                'id'        => $r['node_key'],
                'name'      => $r['name'],
                '_is_start' => (int)$r['is_start'] === 1,
                'ui_hints'  => [
                    'title'       => $r['ui_title'],
                    'status'      => $r['ui_status'],
                    'reason'      => $r['ui_reason'],
                    'next_step'   => $r['ui_next_step'],
                    'form_schema' => [],
                ],
            ];
            $nodeIds[$r['id']] = $r['node_key'];
        }

        if (!empty($nodeIds)) {
            $ph = implode(',', array_fill(0, count($nodeIds), '?'));
            $stmt = $this->pdo->prepare("SELECT * FROM process_node_form_fields WHERE node_id IN ($ph) ORDER BY sort_order, id");
            $stmt->execute(array_keys($nodeIds));
            while ($f = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $key = $nodeIds[$f['node_id']];
                $nodes[$key]['ui_hints']['form_schema'][] = [
                    'name'  => $f['field_name'],
                    'label' => $f['field_label'],
                    'type'  => $f['field_type'],
                ];
            }
        }

        return $nodes;
    }

    private function loadTransitions(int $pdId): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM process_transitions WHERE process_definition_id = ? ORDER BY sort_order, id");
        $stmt->execute([$pdId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $transitions = [];
        $idMap = [];
        foreach ($rows as $r) {
            $t = [
                'id'   => $r['transition_key'],
                'name' => $r['name'],
                'from' => $r['from_node'],
                'to'   => $r['to_node'],
            ];

            if ($r['condition_type'] === 'all_true') {
                $fields = array_values(array_filter(array_map('trim', explode(',', (string)$r['condition_fields']))));
                $t['condition'] = ['type' => 'all_true', 'fields' => $fields];
            } elseif ($r['condition_type'] === 'field_equals') {
                $t['condition'] = [
                    'type'  => 'field_equals',
                    'field' => $r['condition_field'],
                    'value' => $r['condition_value'],
                ];
            } elseif ($r['condition_type'] === 'always_true') {
                $t['condition'] = ['type' => 'always_true'];
            }

            $transitions[] = $t;
            $idMap[$r['id']] = count($transitions) - 1;
        }

        if (!empty($idMap)) {
            $ph = implode(',', array_fill(0, count($idMap), '?'));
            $stmt = $this->pdo->prepare("SELECT * FROM process_transition_actions WHERE transition_id IN ($ph) ORDER BY sort_order, id");
            $stmt->execute(array_keys($idMap));
            while ($a = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $idx = $idMap[$a['transition_id']];
                $action = ['type' => $a['action_type'], 'params' => []];

                if (!empty($a['param_keys'])) {
                    $action['params']['keys'] = array_values(array_filter(array_map('trim', explode(',', $a['param_keys']))));
                }
                if (!empty($a['param_map_json'])) {
                    $decoded = json_decode($a['param_map_json'], true);
                    if (is_array($decoded)) $action['params']['map'] = $decoded;
                }
                if ($a['param_key'] !== null)          $action['params']['key']          = $a['param_key'];
                if ($a['param_by'] !== null)           $action['params']['by']           = (int)$a['param_by'];
                if ($a['param_default_base'] !== null) $action['params']['default_base'] = (int)$a['param_default_base'];
                if ($a['param_process_code'] !== null) $action['process_code']           = $a['param_process_code'];

                $transitions[$idx]['actions'][] = $action;
            }
        }

        return $transitions;
    }

    private function loadEligibilityRules(int $pdId): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM process_eligibility_rules WHERE process_definition_id = ? ORDER BY sort_order, id");
        $stmt->execute([$pdId]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $params = [];
            if ($r['process_code'])    $params['process_code']    = $r['process_code'];
            if ($r['expected_status']) $params['expected_status'] = $r['expected_status'];
            if ($r['property_name'])   $params['property']        = $r['property_name'];
            if ($r['expected_value'] !== null) $params['value']   = $r['expected_value'];
            if ($r['expected_data_json']) {
                $decoded = json_decode($r['expected_data_json'], true);
                if (is_array($decoded)) $params['expected_data'] = $decoded;
            }
            $out[] = ['type' => $r['rule_type'], 'params' => $params];
        }
        return $out;
    }

    private function loadInitialData(int $pdId): array
    {
        $stmt = $this->pdo->prepare("SELECT data_key, data_value FROM process_initial_data WHERE process_definition_id = ?");
        $stmt->execute([$pdId]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[$r['data_key']] = $r['data_value'];
        }
        return $out;
    }
}