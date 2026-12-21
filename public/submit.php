<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=UTF-8');

start_secure_session('bdo_pulse_sess', 3600);

function json_response(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(405, ['ok' => false, 'message' => 'Method not allowed.']);
}

if (!verify_csrf($_POST['csrf_token'] ?? null)) {
    json_response(403, ['ok' => false, 'message' => 'Invalid security token. Please refresh the page and try again.']);
}

$surveyId = (int)($_POST['survey_id'] ?? 0);
if ($surveyId !== ACTIVE_SURVEY_ID) {
    json_response(400, ['ok' => false, 'message' => 'Invalid survey identifier.']);
}

// Short-lived non-identifying session check to prevent accidental duplicate submission
$sessionKey = 'submitted_survey_' . $surveyId;
if (!empty($_SESSION[$sessionKey])) {
    json_response(409, ['ok' => false, 'message' => 'Your response has already been recorded in this session. Thank you!']);
}

$pdo = db();

// Verify survey is open
$sStmt = $pdo->prepare('SELECT status, closes_at FROM surveys WHERE id = :id LIMIT 1');
$sStmt->execute([':id' => $surveyId]);
$survey = $sStmt->fetch();

if (!$survey || !is_survey_open($survey)) {
    json_response(403, ['ok' => false, 'message' => 'This survey is currently closed.']);
}

// Load questions & valid options for server-side validation
$qStmt = $pdo->prepare('SELECT id, question_type, is_required, display_order FROM questions WHERE survey_id = :id ORDER BY display_order ASC');
$qStmt->execute([':id' => $surveyId]);
$questions = $qStmt->fetchAll();

$optStmt = $pdo->prepare(
    'SELECT qo.id, qo.question_id
     FROM question_options qo
     INNER JOIN questions q ON q.id = qo.question_id
     WHERE q.survey_id = :id'
);
$optStmt->execute([':id' => $surveyId]);
$validOptions = [];
foreach ($optStmt->fetchAll() as $row) {
    $validOptions[(int)$row['question_id']][(int)$row['id']] = true;
}

$submittedAnswers = $_POST['answers'] ?? [];
if (!is_array($submittedAnswers)) {
    $submittedAnswers = [];
}

$cleanRows = [];
foreach ($questions as $q) {
    $qId = (int)$q['id'];
    $type = $q['question_type'];
    $required = (int)$q['is_required'] === 1;
    $raw = $submittedAnswers[$qId] ?? null;

    if ($type === 'single_choice') {
        $optId = is_numeric($raw) ? (int)$raw : 0;
        if ($optId === 0) {
            if ($required) {
                json_response(422, [
                    'ok' => false,
                    'message' => 'Please answer required Question ' . (int)$q['display_order'] . '.',
                    'question_id' => $qId,
                ]);
            }
            continue;
        }
        if (empty($validOptions[$qId][$optId])) {
            json_response(422, [
                'ok' => false,
                'message' => 'Invalid selection for Question ' . (int)$q['display_order'] . '.',
                'question_id' => $qId,
            ]);
        }
        $cleanRows[] = [
            'question_id'      => $qId,
            'selectedoptionid' => $optId,
            'answer_text'      => null,
        ];
    } else {
        $text = is_string($raw) ? trim($raw) : '';
        if ($text === '') {
            if ($required) {
                json_response(422, [
                    'ok' => false,
                    'message' => 'Please answer required Question ' . (int)$q['display_order'] . '.',
                    'question_id' => $qId,
                ]);
            }
            continue;
        }
        if (mb_strlen($text, 'UTF-8') > 2000) {
            $text = mb_substr($text, 0, 2000, 'UTF-8');
        }
        $cleanRows[] = [
            'question_id'      => $qId,
            'selectedoptionid' => null,
            'answer_text'      => $text,
        ];
    }
}

// Persist inside a transaction
$responseId = generate_uuid_v4();
try {
    $pdo->beginTransaction();

    $rStmt = $pdo->prepare('INSERT INTO responses (id, survey_id) VALUES (:id, :survey_id)');
    $rStmt->execute([
        ':id'        => $responseId,
        ':survey_id' => $surveyId,
    ]);

    $aStmt = $pdo->prepare(
        'INSERT INTO response_answers (response_id, question_id, selectedoptionid, answer_text)
         VALUES (:response_id, :question_id, :selectedoptionid, :answer_text)'
    );

    foreach ($cleanRows as $row) {
        $aStmt->execute([
            ':response_id'      => $responseId,
            ':question_id'      => $row['question_id'],
            ':selectedoptionid' => $row['selectedoptionid'],
            ':answer_text'      => $row['answer_text'],
        ]);
    }

    $pdo->commit();
    $_SESSION[$sessionKey] = true;

    // Never return the internal response UUID to the respondent
    json_response(200, ['ok' => true, 'message' => 'Thank you! Your anonymous feedback has been recorded.']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Survey submission failed: ' . $e->getMessage());
    json_response(500, ['ok' => false, 'message' => 'We could not save your feedback right now. Please try again.']);
}