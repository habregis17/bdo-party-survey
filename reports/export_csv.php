<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

require_admin();
$pdo = db();

// Fetch questions in display order
$qStmt = $pdo->prepare(
    'SELECT id, display_order, question_text, question_type
     FROM questions
     WHERE survey_id = :id
     ORDER BY display_order ASC'
);
$qStmt->execute([':id' => ACTIVE_SURVEY_ID]);
$questions = $qStmt->fetchAll();

// Fetch all responses
$rStmt = $pdo->prepare(
    'SELECT id, submitted_at
     FROM responses
     WHERE survey_id = :id
     ORDER BY submitted_at ASC'
);
$rStmt->execute([':id' => ACTIVE_SURVEY_ID]);
$responses = $rStmt->fetchAll();

// Fetch all answers indexed by response_id -> question_id
$aStmt = $pdo->prepare(
    'SELECT ra.response_id, ra.question_id, qo.option_text, ra.answer_text
     FROM response_answers ra
     INNER JOIN responses r ON r.id = ra.response_id
     LEFT JOIN question_options qo ON qo.id = ra.selectedoptionid
     WHERE r.survey_id = :id'
);
$aStmt->execute([':id' => ACTIVE_SURVEY_ID]);
$answersMap = [];
foreach ($aStmt->fetchAll() as $row) {
    $val = $row['option_text'] ?? $row['answer_text'] ?? '';
    $answersMap[$row['response_id']][(int)$row['question_id']] = $val;
}

log_admin_action($pdo, (int)$_SESSION['admin_id'], 'Exported CSV report');

$filename = 'bdo_party_pulse_anonymous_' . date('Ymd_His') . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store, no-cache, must-revalidate');

$out = fopen('php://output', 'wb');
// UTF-8 BOM for clean Excel opening
fwrite($out, "\xEF\xBB\xBF");

$headers = ['Row #', 'Submitted At'];
foreach ($questions as $q) {
    $headers[] = 'Q' . $q['display_order'] . ': ' . $q['question_text'];
}
fputcsv($out, array_map('csv_safe', $headers));

$rowNum = 1;
foreach ($responses as $r) {
    $line = [(string)$rowNum++, $r['submitted_at']];
    foreach ($questions as $q) {
        $qId = (int)$q['id'];
        $line[] = $answersMap[$r['id']][$qId] ?? '';
    }
    fputcsv($out, array_map('csv_safe', $line));
}

fclose($out);
exit;