<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

require_admin();
$pdo = db();

// Fetch survey status
$sStmt = $pdo->prepare('SELECT * FROM surveys WHERE id = :id LIMIT 1');
$sStmt->execute([':id' => ACTIVE_SURVEY_ID]);
$survey = $sStmt->fetch();

// KPI 1 & 5: Total responses & Latest submission date
$kpiStmt = $pdo->prepare(
    'SELECT COUNT(*) AS total, MAX(submitted_at) AS latest
     FROM responses
     WHERE survey_id = :id'
);
$kpiStmt->execute([':id' => ACTIVE_SURVEY_ID]);
$kpiData = $kpiStmt->fetch();
$totalResponses = (int)($kpiData['total'] ?? 0);
$latestSubmission = $kpiData['latest'] ? date('d M Y, H:i', strtotime($kpiData['latest'])) : 'No responses yet';

// Helper to fetch option distribution for a single-choice question
function get_question_distribution(PDO $pdo, int $questionId): array
{
    $stmt = $pdo->prepare(
        'SELECT qo.option_text, COUNT(ra.id) AS cnt
         FROM question_options qo
         LEFT JOIN response_answers ra
           ON ra.selectedoptionid = qo.id
          AND ra.question_id = :qid_join
         WHERE qo.question_id = :qid
         GROUP BY qo.id, qo.option_text, qo.display_order
         ORDER BY qo.display_order ASC'
    );
    $stmt->execute([':qid_join' => $questionId, ':qid' => $questionId]);
    $rows = $stmt->fetchAll();

    $validTotal = 0;
    foreach ($rows as $r) {
        $validTotal += (int)$r['cnt'];
    }
    return ['rows' => $rows, 'total' => $validTotal];
}

function calc_positive_pct(array $dist, array $positiveLabels): array
{
    if ($dist['total'] === 0) {
        return ['count' => 0, 'total' => 0, 'pct' => 0.0];
    }
    $pos = 0;
    foreach ($dist['rows'] as $r) {
        if (in_array($r['option_text'], $positiveLabels, true)) {
            $pos += (int)$r['cnt'];
        }
    }
    return [
        'count' => $pos,
        'total' => $dist['total'],
        'pct'   => round(($pos / $dist['total']) * 100, 1),
    ];
}

// Q1: Overall Experience, Q3: Venue & Atmosphere, Q6: Event Organization
$q1Dist = get_question_distribution($pdo, 1);
$q3Dist = get_question_distribution($pdo, 3);
$q6Dist = get_question_distribution($pdo, 6);

$q1Pos = calc_positive_pct($q1Dist, ['Excellent', 'Very Good']);
$q3Pos = calc_positive_pct($q3Dist, ['Very Satisfied', 'Satisfied']);
$q6Pos = calc_positive_pct($q6Dist, ['Excellent', 'Very Good']);

// Positive vs Neutral vs Negative summary across all 3 rating questions
$sentimentBuckets = ['Positive' => 0, 'Neutral / Fair' => 0, 'Negative' => 0];
$allRatings = array_merge($q1Dist['rows'], $q3Dist['rows'], $q6Dist['rows']);
foreach ($allRatings as $r) {
    $label = $r['option_text'];
    $cnt = (int)$r['cnt'];
    if (in_array($label, ['Excellent', 'Very Good', 'Very Satisfied', 'Satisfied'], true)) {
        $sentimentBuckets['Positive'] += $cnt;
    } elseif (in_array($label, ['Good', 'Neutral', 'Fair'], true)) {
        $sentimentBuckets['Neutral / Fair'] += $cnt;
    } else {
        $sentimentBuckets['Negative'] += $cnt;
    }
}

// Submission trend by date
$trendStmt = $pdo->prepare(
    'SELECT DATE(submitted_at) AS sub_date, COUNT(*) AS cnt
     FROM responses
     WHERE survey_id = :id
     GROUP BY DATE(submitted_at)
     ORDER BY sub_date ASC'
);
$trendStmt->execute([':id' => ACTIVE_SURVEY_ID]);
$trendRows = $trendStmt->fetchAll();

// Written feedback questions metadata
$openQuestionsStmt = $pdo->prepare(
    "SELECT id, display_order, question_text
     FROM questions
     WHERE survey_id = :id AND question_type = 'open_text'
     ORDER BY display_order ASC"
);
$openQuestionsStmt->execute([':id' => ACTIVE_SURVEY_ID]);
$openQuestions = $openQuestionsStmt->fetchAll();

// Filters for written feedback
$filterQ = isset($_GET['q']) && is_numeric($_GET['q']) ? (int)$_GET['q'] : 0;
$search = trim((string)($_GET['search'] ?? ''));

$sqlComments = "SELECT q.id AS question_id, q.display_order, q.question_text, ra.answer_text, r.submitted_at
                FROM response_answers ra
                INNER JOIN responses r ON r.id = ra.response_id
                INNER JOIN questions q ON q.id = ra.question_id
                WHERE r.survey_id = :survey_id
                  AND q.question_type = 'open_text'
                  AND ra.answer_text IS NOT NULL
                  AND TRIM(ra.answer_text) <> ''";
$params = [':survey_id' => ACTIVE_SURVEY_ID];

if ($filterQ > 0) {
    $sqlComments .= ' AND q.id = :qid';
    $params[':qid'] = $filterQ;
}
if ($search !== '') {
    $sqlComments .= ' AND ra.answer_text LIKE :search';
    $params[':search'] = '%' . $search . '%';
}
$sqlComments .= ' ORDER BY q.display_order ASC, r.submitted_at DESC';

$cStmt = $pdo->prepare($sqlComments);
$cStmt->execute($params);
$comments = $cStmt->fetchAll();

// Group comments by question
$commentsByQ = [];
$allTextBlob = '';
foreach ($comments as $c) {
    $commentsByQ[(int)$c['question_id']][] = $c;
    $allTextBlob .= ' ' . $c['answer_text'];
}

// Keyword frequency summary (simple stop-word filtered word counts — clearly labeled as estimate)
$stopWords = [
    'the','and','was','very','for','that','with','this','have','from','were','about','good','great',
    'more','some','what','would','like','could','there','they','their','them','just','also','been',
    'event','party','bdo','really','time','will','into','your','our','are','not','but','too','had',
    'all','can','get','one','out','well','much','make','next','should','think','yes','because'
];
$words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($allTextBlob, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY);
$freq = [];
foreach ($words as $w) {
    if (mb_strlen($w, 'UTF-8') < 4 || in_array($w, $stopWords, true)) {
        continue;
    }
    $freq[$w] = ($freq[$w] ?? 0) + 1;
}
arsort($freq);
$topKeywords = array_slice($freq, 0, 12, true);

// Chart payload for charts.js
$chartPayload = [
    'q1' => [
        'labels' => array_column($q1Dist['rows'], 'option_text'),
        'data'   => array_map('intval', array_column($q1Dist['rows'], 'cnt')),
    ],
    'q3' => [
        'labels' => array_column($q3Dist['rows'], 'option_text'),
        'data'   => array_map('intval', array_column($q3Dist['rows'], 'cnt')),
    ],
    'q6' => [
        'labels' => array_column($q6Dist['rows'], 'option_text'),
        'data'   => array_map('intval', array_column($q6Dist['rows'], 'cnt')),
    ],
    'sentiment' => [
        'labels' => array_keys($sentimentBuckets),
        'data'   => array_values($sentimentBuckets),
    ],
    'trend' => [
        'labels' => array_column($trendRows, 'sub_date'),
        'data'   => array_map('intval', array_column($trendRows, 'cnt')),
    ],
];
$logoPath = __DIR__ . '/../public/assets/images/bdo-logo.png';
$hasLogo = is_file($logoPath);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Dashboard — <?= e(APP_NAME) ?> Admin</title>
    <link rel="stylesheet" href="../public/assets/css/admin.css">
    <link rel="stylesheet" href="../public/assets/css/app.css">
</head>
<body>
    <header class="admin-header">
        <div class="header-inner">
            <div class="brand-lockup">
                <!-- if picture  -->
                 <?php if ($hasLogo): ?>
                    <img src="../public/assets/images/bdo-logo.png" alt="BDO" class="bdo-logo">
                <?php else: ?>
                    <span class="brand-wordmark">BDO</span>
                <?php endif; ?>
                <span class="brand-divider"></span>
                <span class="brand-sub">Year Party Survey </span>
            </div>
            <nav class="admin-nav">
                <a href="index.php" class="active">Dashboard</a>
                <a href="settings.php">Settings &amp; Logs</a>
                <a href="logout.php" class="nav-logout">Sign Out (<?= e($_SESSION['admin_username']) ?>)</a>
            </nav>
        </div>
    </header>

    <main class="container">
        <div class="page-head">
            <div>
                <h1>End-of-Year Party Feedback Overview</h1>
            </div>
            <!-- <div class="export-actions">
                <a href="../reports/export_pdf.php" class="btn btn-primary">Download PDF Report</a>
                <a href="../reports/export_excel.php" class="btn btn-secondary">Export Excel</a>
                <a href="/reports/export_csv.php" class="btn btn-secondary">Export CSV</a>
            </div> -->
        </div>

        <!-- KPI Cards -->
        <section class="kpi-grid">
            <div class="kpi-card">
                <div class="kpi-label">Total Responses</div>
                <div class="kpi-value"><?= $totalResponses ?></div>
                <!-- <div class="kpi-sub">Anonymous submissions</div> -->
            </div>
            <div class="kpi-card kpi-red">
                <div class="kpi-label">Overall Positive Experience</div>
                <div class="kpi-value"><?= $q1Pos['pct'] ?>%</div>
                <div class="kpi-sub"><?= $q1Pos['count'] ?> of <?= $q1Pos['total'] ?> valid (Excellent / Very Good)</div>
            </div>
            <div class="kpi-card kpi-ocean">
                <div class="kpi-label">Venue Satisfaction</div>
                <div class="kpi-value"><?= $q3Pos['pct'] ?>%</div>
                <div class="kpi-sub"><?= $q3Pos['count'] ?> of <?= $q3Pos['total'] ?> valid (Very Satisfied / Satisfied)</div>
            </div>
            <div class="kpi-card kpi-jade">
                <div class="kpi-label">Event Organization</div>
                <div class="kpi-value"><?= $q6Pos['pct'] ?>%</div>
                <div class="kpi-sub"><?= $q6Pos['count'] ?> of <?= $q6Pos['total'] ?> valid (Excellent / Very Good)</div>
            </div>
            <!-- <div class="kpi-card kpi-slate">
                <div class="kpi-label">Latest Submission</div>
                <div class="kpi-value kpi-value-sm"><?= e($latestSubmission) ?></div>
                <div class="kpi-sub">GMT + 2</div>
            </div> -->
        </section>

        <?php if ($totalResponses === 0): ?>
            <div class="empty-state">
                <h2>No responses yet</h2>
                <p class="muted">Share the public survey link or QR code with staff. Charts and feedback analysis will populate automatically once submissions arrive.</p>
            </div>
        <?php else: ?>
            <!-- Interactive Charts -->
            <section class="charts-grid">
                <div class="panel">
                    <h2>Overall Experience Distribution (Q1)</h2>
                    <div class="chart-box"><canvas id="chart-q1"></canvas></div>
                </div>
                <div class="panel">
                    <h2>Venue &amp; Atmosphere Satisfaction (Q3)</h2>
                    <div class="chart-box"><canvas id="chart-q3"></canvas></div>
                </div>
                <div class="panel">
                    <h2>Event Organization Ratings (Q6)</h2>
                    <div class="chart-box"><canvas id="chart-q6"></canvas></div>
                </div>
                <div class="panel">
                    <h2>Rating Breakdown (All 3 Scaled Questions)</h2>
                    <div class="chart-box"><canvas id="chart-sentiment"></canvas></div>
                </div>

            </section>

                    <!-- Written Feedback Explorer -->
            <section class="panel" id="feedback-explorer">
                <div class="panel-head-row">
                    <h2>Open Ended Feedback</h2>
                    <form method="GET" action="index.php" class="filter-bar">
                        <select name="q" aria-label="Filter by question">
                            <option value="0">All Open-Text Questions</option>
                            <?php foreach ($openQuestions as $oq): ?>
                                <option value="<?= (int)$oq['id'] ?>" <?= $filterQ === (int)$oq['id'] ? 'selected' : '' ?>>
                                    Q<?= (int)$oq['display_order'] ?>: <?= e(mb_strimwidth($oq['question_text'], 0, 50, '…')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <input type="search" name="search" value="<?= e($search) ?>" placeholder="Search comments...">
                        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                        <?php if ($filterQ > 0 || $search !== ''): ?>
                            <a href="index.php" class="btn btn-secondary btn-sm">Reset</a>
                        <?php endif; ?>
                    </form>
                </div>

                <?php if (empty($comments)): ?>
                    <p class="muted">No written comments match your current filter.</p>
                <?php else: ?>
                    <?php
                        $activeFeedbackSections = [];
                        foreach ($openQuestions as $oq) {
                            $oqId = (int)$oq['id'];
                            if (!empty($commentsByQ[$oqId])) {
                                $activeFeedbackSections[] = $oq;
                            }
                        }
                        $totalFeedbackQ = count($activeFeedbackSections);
                    ?>

                    <!-- Question Stepper Controls -->
                    <div class="explorer-nav" id="explorer-nav" <?= $totalFeedbackQ <= 1 ? 'hidden' : '' ?>>
                        <button type="button" class="btn btn-secondary btn-sm" style="background-color: #f0f0f0; border: 1px solid #ccc;" id="btn-fb-prev">
                            <i class="fa-solid fa-arrow-left"></i> Previous Question
                        </button>
                        <span class="explorer-counter" id="explorer-counter">
                            Question 1 of <?= $totalFeedbackQ ?>
                        </span>
                        <button type="button" class="btn btn-primary btn-sm" id="btn-fb-next">
                            Next Question <i class="fa-solid fa-arrow-right"></i>
                        </button>
                    </div>

                    <!-- Question Slides -->
                    <div class="explorer-slides" id="explorer-slides">
                        <?php foreach ($activeFeedbackSections as $slideIdx => $oq): ?>
                            <?php $oqId = (int)$oq['id']; ?>
                            <div class="feedback-section feedback-slide" data-slide="<?= $slideIdx ?>" <?= $slideIdx === 0 ? '' : 'hidden' ?>>
                                <h3>
                                    Q<?= (int)$oq['display_order'] ?>: <?= e($oq['question_text']) ?>
                                    <span class="count-pill"><?= count($commentsByQ[$oqId]) ?></span>
                                </h3>

                                <div class="comment-grid">
                                    <?php foreach ($commentsByQ[$oqId] as $item): ?>
                                        <?php
                                            $rawText = trim((string)$item['answer_text']);
                                            $isLong = mb_strlen($rawText) > 180;
                                        ?>
                                        <article class="comment-card <?= $isLong ? 'is-collapsible' : '' ?>">
                                            <div class="comment-body <?= $isLong ? 'is-collapsed' : '' ?>">
                                                <p><?= nl2br(e($rawText)) ?></p>
                                            </div>
                                            <div class="comment-card-footer">
                                                <span class="comment-date">
                                                    <i class="fa-regular fa-clock"></i>
                                                    <?= e(date('d M Y, H:i', strtotime($item['submitted_at']))) ?>
                                                </span>
                                                <?php if ($isLong): ?>
                                                    <button type="button" class="btn-toggle-comment" aria-expanded="false">
                                                        Read more <i class="fa-solid fa-chevron-down"></i>
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </article>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </main>

    <script id="chart-data" type="application/json"><?= json_encode($chartPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?></script>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script src="../public/assets/js/charts.js" defer></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    // Question Next / Previous switcher
    const slides = Array.from(document.querySelectorAll('.feedback-slide'));
    const prevBtn = document.getElementById('btn-fb-prev');
    const nextBtn = document.getElementById('btn-fb-next');
    const counter = document.getElementById('explorer-counter');
    let currentSlide = 0;

    function showSlide(index) {
        if (!slides.length) return;
        currentSlide = Math.max(0, Math.min(index, slides.length - 1));
        slides.forEach((slide, i) => {
            slide.hidden = (i !== currentSlide);
        });
        if (counter) counter.textContent = `Question ${currentSlide + 1} of ${slides.length}`;
        if (prevBtn) prevBtn.disabled = (currentSlide === 0);
        if (nextBtn) nextBtn.disabled = (currentSlide === slides.length - 1);
    }

    if (prevBtn) prevBtn.addEventListener('click', () => showSlide(currentSlide - 1));
    if (nextBtn) nextBtn.addEventListener('click', () => showSlide(currentSlide + 1));
    showSlide(0);

    // Expand / Collapse long answer cards
    document.querySelectorAll('.btn-toggle-comment').forEach((btn) => {
        btn.addEventListener('click', () => {
            const card = btn.closest('.comment-card');
            const body = card.querySelector('.comment-body');
            const expanded = btn.getAttribute('aria-expanded') === 'true';

            body.classList.toggle('is-collapsed', expanded);
            btn.setAttribute('aria-expanded', String(!expanded));
            btn.innerHTML = expanded
                ? 'Read more <i class="fa-solid fa-chevron-down"></i>'
                : 'Show less <i class="fa-solid fa-chevron-up"></i>';
        });
    });
});
</script>
</body>
</html>