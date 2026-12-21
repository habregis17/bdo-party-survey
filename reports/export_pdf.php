<?php
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

use Dompdf\Dompdf;
use Dompdf\Options;

require_admin();
$pdo = db();

$sStmt = $pdo->prepare('SELECT title, event_date FROM surveys WHERE id = :id LIMIT 1');
$sStmt->execute([':id' => ACTIVE_SURVEY_ID]);
$survey = $sStmt->fetch();

$totalResponses = (int)$pdo->query(
    'SELECT COUNT(*) FROM responses WHERE survey_id = ' . (int)ACTIVE_SURVEY_ID
)->fetchColumn();

function pdf_distribution(PDO $pdo, int $questionId): array
{
    $stmt = $pdo->prepare(
        'SELECT qo.option_text, COUNT(ra.id) AS cnt
         FROM question_options qo
         LEFT JOIN response_answers ra
           ON ra.selectedoptionid = qo.id AND ra.question_id = :qid_join
         WHERE qo.question_id = :qid
         GROUP BY qo.id, qo.option_text, qo.display_order
         ORDER BY qo.display_order ASC'
    );
    $stmt->execute([':qid_join' => $questionId, ':qid' => $questionId]);
    $rows = $stmt->fetchAll();
    $total = array_sum(array_map(fn($r) => (int)$r['cnt'], $rows));
    return ['rows' => $rows, 'total' => $total];
}

function pdf_positive_pct(array $dist, array $posLabels): array
{
    if ($dist['total'] === 0) return ['cnt' => 0, 'total' => 0, 'pct' => 0.0];
    $cnt = 0;
    foreach ($dist['rows'] as $r) {
        if (in_array($r['option_text'], $posLabels, true)) {
            $cnt += (int)$r['cnt'];
        }
    }
    return ['cnt' => $cnt, 'total' => $dist['total'], 'pct' => round(($cnt / $dist['total']) * 100, 1)];
}

$q1 = pdf_distribution($pdo, 1);
$q3 = pdf_distribution($pdo, 3);
$q6 = pdf_distribution($pdo, 6);

$q1Pos = pdf_positive_pct($q1, ['Excellent', 'Very Good']);
$q3Pos = pdf_positive_pct($q3, ['Very Satisfied', 'Satisfied']);
$q6Pos = pdf_positive_pct($q6, ['Excellent', 'Very Good']);

// Written feedback grouped by question
$cStmt = $pdo->prepare(
    "SELECT q.id, q.display_order, q.question_text, ra.answer_text
     FROM response_answers ra
     INNER JOIN responses r ON r.id = ra.response_id
     INNER JOIN questions q ON q.id = ra.question_id
     WHERE r.survey_id = :id AND q.question_type = 'open_text'
       AND ra.answer_text IS NOT NULL AND TRIM(ra.answer_text) <> ''
     ORDER BY q.display_order ASC, r.submitted_at ASC"
);
$cStmt->execute([':id' => ACTIVE_SURVEY_ID]);
$commentsByQ = [];
foreach ($cStmt->fetchAll() as $row) {
    $key = 'Q' . $row['display_order'] . ': ' . $row['question_text'];
    $commentsByQ[$key][] = $row['answer_text'];
}

function render_bar_table(array $dist): string
{
    $html = '<table class="dist-table"><tr><th style="width:28%;">Option</th><th style="width:12%;">Count</th><th style="width:14%;">%</th><th style="width:46%;">Distribution</th></tr>';
    foreach ($dist['rows'] as $r) {
        $cnt = (int)$r['cnt'];
        $pct = $dist['total'] > 0 ? round(($cnt / $dist['total']) * 100, 1) : 0.0;
        $html .= '<tr>'
            . '<td>' . e($r['option_text']) . '</td>'
            . '<td>' . $cnt . '</td>'
            . '<td>' . $pct . '%</td>'
            . '<td><div class="bar-bg"><div class="bar-fill" style="width:' . $pct . '%;"></div></div></td>'
            . '</tr>';
    }
    return $html . '</table>';
}

$logoFile = dirname(__DIR__) . '/public/assets/images/bdo-logo.png';
$logoHtml = is_file($logoFile)
    ? '<img src="data:image/png;base64,' . base64_encode((string)file_get_contents($logoFile)) . '" style="height:36px;" alt="BDO">'
    : '<span style="font-size:28px;font-weight:bold;color:#FFFFFF;letter-spacing:2px;">BDO</span>';

$genDate = date('d F Y, H:i');

$html = '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><style>
    body { font-family: "DejaVu Sans", sans-serif; color: #333333; font-size: 11px; line-height: 1.45; margin: 0; padding: 0; }
    .cover { background: #98002E; color: #FFFFFF; padding: 120px 50px; page-break-after: always; }
    .cover h1 { font-size: 32px; margin: 28px 0 10px; }
    .cover p { font-size: 14px; opacity: 0.92; margin: 6px 0; }
    .accent-line { width: 80px; height: 5px; background: #E81A3B; margin: 24px 0; }
    .section { padding: 10px 30px; }
    h2 { color: #98002E; border-bottom: 2px solid #E81A3B; padding-bottom: 4px; margin-top: 20px; font-size: 15px; }
    h3 { color: #333333; margin: 14px 0 6px; font-size: 12px; }
    .kpi-row { width: 100%; border-collapse: collapse; margin: 14px 0; }
    .kpi-row td { width: 25%; border: 1px solid #E7E7E7; padding: 10px; text-align: center; background: #FAFAFB; }
    .kpi-num { font-size: 20px; font-weight: bold; color: #E81A3B; }
    .dist-table { width: 100%; border-collapse: collapse; margin: 8px 0 14px; }
    .dist-table th, .dist-table td { border: 1px solid #E7E7E7; padding: 6px 8px; text-align: left; }
    .dist-table th { background: #F4F5F7; font-size: 10px; text-transform: uppercase; }
    .bar-bg { width: 100%; background: #E7E7E7; height: 10px; border-radius: 4px; }
    .bar-fill { background: #E81A3B; height: 10px; border-radius: 4px; }
    .comment { background: #F9FAFB; border-left: 3px solid #5B6E7F; padding: 6px 10px; margin: 5px 0; font-size: 10.5px; }
    .note { font-size: 9.5px; color: #5B6E7F; }
</style></head><body>';

// Cover Page
$html .= '<div class="cover">'
    . $logoHtml
    . '<div class="accent-line"></div>'
    . '<h1>BDO Party Pulse</h1>'
    . '<p style="font-size:18px;font-weight:bold;">Staff End-of-Year Party Feedback Report</p>'
    . '<p>BDO East Africa (Rwanda)</p>'
    . '<p>Event Date: Saturday, 19 December 2026</p>'
    . '<p style="margin-top:60px;font-size:11px;">Report Generated: ' . e($genDate) . '</p>'
    . '<p style="font-size:11px;">Confidential — Internal Management Use &bull; All Responses Anonymous</p>'
    . '</div>';

// Executive Summary & Distributions
$html .= '<div class="section">'
    . '<h2>1. Executive Summary</h2>'
    . '<p>This report presents the actual, unedited anonymous feedback collected through <strong>BDO Party Pulse</strong> for the End-of-Year Party held on <strong>19 December 2026</strong>. All percentages use the number of valid answers to each question as the denominator.</p>'
    . '<table class="kpi-row"><tr>'
    . '<td><div class="kpi-num">' . $totalResponses . '</div><div>Total Responses</div></td>'
    . '<td><div class="kpi-num">' . $q1Pos['pct'] . '%</div><div>Positive Experience<br><span class="note">(' . $q1Pos['cnt'] . '/' . $q1Pos['total'] . ')</span></div></td>'
    . '<td><div class="kpi-num">' . $q3Pos['pct'] . '%</div><div>Venue Satisfaction<br><span class="note">(' . $q3Pos['cnt'] . '/' . $q3Pos['total'] . ')</span></div></td>'
    . '<td><div class="kpi-num">' . $q6Pos['pct'] . '%</div><div>Organization<br><span class="note">(' . $q6Pos['cnt'] . '/' . $q6Pos['total'] . ')</span></div></td>'
    . '</tr></table>'
    . '<h2>2. Overall Experience (Q1)</h2>' . render_bar_table($q1)
    . '<h2>3. Venue &amp; Atmosphere Satisfaction (Q3)</h2>' . render_bar_table($q3)
    . '<h2>4. Event Organization Ratings (Q6)</h2>' . render_bar_table($q6)
    . '<h2 style="page-break-before:always;">5. Appendix: Anonymous Written Feedback</h2>'
    . '<p class="note">Actual respondent comments are displayed verbatim below. No respondent identifiers are stored or included.</p>';

if (empty($commentsByQ)) {
    $html .= '<p>No written comments have been submitted yet.</p>';
} else {
    foreach ($commentsByQ as $heading => $items) {
        $html .= '<h3>' . e($heading) . ' (' . count($items) . ')</h3>';
        foreach ($items as $txt) {
            $html .= '<div class="comment">' . nl2br(e($txt)) . '</div>';
        }
    }
}

$html .= '</div></body></html>';

log_admin_action($pdo, (int)$_SESSION['admin_id'], 'Exported PDF report');

$options = new Options();
$options->set('isRemoteEnabled', false);
$options->set('defaultFont', 'DejaVu Sans');

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();
$dompdf->stream('bdo_party_pulse_report_' . date('Ymd_His') . '.pdf', ['Attachment' => true]);
exit;