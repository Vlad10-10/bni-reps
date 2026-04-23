
 <?php

require_once 'lib/ErrorHandler.php';
register_error_handler();

require_once 'db/config.php';
require_once 'WorkflowEngine.php';

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

try {


    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode([
            'success' => false,
            'error' => ['message' => 'Authentication required']
        ]);
        exit;
    }

    $userId = (int) $_SESSION['user_id'];


    $subjectType = filter_input(INPUT_POST, 'subject_type', FILTER_SANITIZE_STRING);
    $subjectId   = filter_input(INPUT_POST, 'subject_id', FILTER_VALIDATE_INT);

    $processId   = filter_input(INPUT_POST, 'process_id', FILTER_VALIDATE_INT);
    $processCode = filter_input(INPUT_POST, 'process_code', FILTER_SANITIZE_STRING);

    $mode = filter_input(INPUT_POST, 'mode', FILTER_SANITIZE_STRING) ?: 'resume_or_create';


    file_put_contents(
        __DIR__ . '/debug_init.log',
        date('c') . ' ' . json_encode([
            'subjectType' => $subjectType,
            'subjectId' => $subjectId,
            'processId' => $processId,
            'processCode' => $processCode,
            'mode' => $mode,
            'POST' => $_POST
        ], JSON_UNESCAPED_UNICODE) . PHP_EOL,
        FILE_APPEND
    );


    if (!$subjectType) {
        throw new Exception("Missing subject_type");
    }

    if (!$subjectId) {
        throw new Exception("Missing or invalid subject_id");
    }


    $pdo = db();

if (!$processCode && $processId) {
    $stmt = $pdo->prepare("SELECT code FROM process_definitions WHERE id = ?");
    $stmt->execute([$processId]);
    $processCode = $stmt->fetchColumn();

    if (!$processCode) {
        throw new Exception("Invalid process_id: cannot resolve process_code");
    }
}


    if (!$processCode) {
        throw new Exception("Missing process_code (cannot resolve process)");
    }


    $engine = new WorkflowEngine();

    $instance = $engine->getOrCreateInstanceBySubject(
        $subjectType,
        $subjectId,
        $processCode,
        $userId,
        $mode
    );

    if (!empty($instance['instance_id'])) {
        echo json_encode([
            'success' => true,
            'instance_id' => $instance['instance_id']
        ]);
        exit;
    }

    throw new Exception("Failed to initialize workflow instance");

} catch (Throwable $e) {

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'error' => [
            'message' => $e->getMessage()
        ]
    ]);
}
?> 