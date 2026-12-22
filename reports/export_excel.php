<?php
declare(strict_types=1);

require_once __DIR__ . '../../../vendor/autoload.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Color;

require_admin();
$pdo = db();

// Survey metadata
$sStmt = $pdo->prepare('SELECT title, event_date FROM surveys WHERE id = :id LIMIT 1');
$sStmt->execute([':id' => ACTIVE_SURVEY_ID]);
$survey = $sStmt->fetch();

$qStmt = $pdo->prepare(
    'SELECT id, display_order, question_text, question_type
     FROM questions
     WHERE survey_id = :id
     ORDER BY display_order ASC'
);
$qStmt->execute([':id' => ACTIVE_SURVEY_ID]);
$questions = $qStmt->fetchAll();

$rStmt = $pdo->prepare(
    'SELECT id, submitted_at FROM responses WHERE survey_id = :id ORDER BY submitted_at ASC'
);
$rStmt->execute([':id' => ACTIVE_SURVEY_ID]);
$responses = $rStmt->fetchAll();
$totalResponses = count($responses);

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
    $answersMap[$row['response_id']][(int)$row['question_id']] = $row['option_text'] ?? $row['answer_text'] ?? '';
}

$spreadsheet = new Spreadsheet();
$headerStyle = [
    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E81A3B']],
];

// Sheet 1: Summary
$summary = $spreadsheet->getActiveSheet();
$summary->setTitle('Summary');
$summary->fromArray([
    ['BDO Party Pulse — Summary Report', ''],
    ['Survey Title', $survey['title'] ?? APP_NAME],
    ['Event Date', $survey['event_date'] ?? '2026-12-19'],
    ['Generated At', date('Y-m-d H:i:s')],
    ['Total Anonymous Responses', $totalResponses],
], null, 'A1');
$summary->getStyle('A1:B1')->applyFromArray($headerStyle);
$summary->getColumnDimension('A')->setWidth(30);
$summary->getColumnDimension('B')->setWidth(45);

// Sheet 2: Rating Distributions
$distSheet = $spreadsheet->createSheet();
$distSheet->setTitle('Rating Distributions');
$distSheet->fromArray(['Question', 'Option', 'Count', 'Percentage (%)'], null, 'A1');
$distSheet->getStyle('A1:D1')->applyFromArray($headerStyle);

$rowIdx = 2;
foreach ([1, 3, 6] as $qid) {
    $qInfo = array_values(array_filter($questions, fn($q) => (int)$q['id'] === $qid))[0] ?? null;
    if (!$qInfo) continue;

    $dStmt = $pdo->prepare(
        'SELECT qo.option_text, COUNT(ra.id) AS cnt
         FROM question_options qo
         LEFT JOIN response_answers ra
           ON ra.selectedoptionid = qo.id AND ra.question_id = :qid_join
         WHERE qo.question_id = :qid
         GROUP BY qo.id, qo.option_text, qo.display_order
         ORDER BY qo.display_order ASC'
    );
    $dStmt->execute([':qid_join' => $qid, ':qid' => $qid]);
    $opts = $dStmt->fetchAll();
    $validTotal = array_sum(array_map(fn($o) => (int)$o['cnt'], $opts));

    foreach ($opts as $o) {
        $cnt = (int)$o['cnt'];
        $pct = $validTotal > 0 ? round(($cnt / $validTotal) * 100, 1) : 0.0;
        $distSheet->fromArray([
            'Q' . $qInfo['display_order'] . ': ' . $qInfo['question_text'],
            csv_safe($o['option_text']),
            $cnt,
            $pct,
        ], null, 'A' . $rowIdx);
        $rowIdx++;
    }
}
foreach (['A' => 45, 'B' => 22, 'C' => 12, 'D' => 16] as $col => $w) {
    $distSheet->getColumnDimension($col)->setWidth($w);
}

// Sheet 3: Anonymous Responses
$respSheet = $spreadsheet->createSheet();
$respSheet->setTitle('Anonymous Responses');
$respHeaders = ['Row #', 'Submitted At'];
foreach ($questions as $q) {
    $respHeaders[] = 'Q' . $q['display_order'] . ': ' . $q['question_text'];
}
$respSheet->fromArray(array_map('csv_safe', $respHeaders), null, 'A1');
$lastCol = $respSheet->getHighestColumn();
$respSheet->getStyle('A1:' . $lastCol . '1')->applyFromArray($headerStyle);

$rIdx = 2;
$num = 1;
foreach ($responses as $r) {
    $line = [$num++, $r['submitted_at']];
    foreach ($questions as $q) {
        $line[] = csv_safe($answersMap[$r['id']][(int)$q['id']] ?? '');
    }
    $respSheet->fromArray($line, null, 'A' . $rIdx);
    $rIdx++;
}

// Sheet 4: Written Comments
$commSheet = $spreadsheet->createSheet();
$commSheet->setTitle('Written Comments');
$commSheet->fromArray(['Question', 'Submitted At', 'Anonymous Comment'], null, 'A1');
$commSheet->getStyle('A1:C1')->applyFromArray($headerStyle);

$cRow = 2;
foreach ($questions as $q) {
    if ($q['question_type'] !== 'open_text') continue;
    $qId = (int)$q['id'];
    foreach ($responses as $r) {
        $txt = trim((string)($answersMap[$r['id']][$qId] ?? ''));
        if ($txt === '') continue;
        $commSheet->fromArray([
            'Q' . $q['display_order'] . ': ' . $q['question_text'],
            $r['submitted_at'],
            csv_safe($txt),
        ], null, 'A' . $cRow);
        $cRow++;
    }
}
$commSheet->getColumnDimension('A')->setWidth(38);
$commSheet->getColumnDimension('B')->setWidth(20);
$commSheet->getColumnDimension('C')->setWidth(70);

log_admin_action($pdo, (int)$_SESSION['admin_id'], 'Exported Excel workbook report');

$filename = 'bdo_party_pulse_report_' . date('Ymd_His') . '.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store, no-cache, must-revalidate');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;