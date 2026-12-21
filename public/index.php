<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);
start_secure_session('bdo_pulse_sess', 3600);

$pdo = db();

// Fetch active survey
$surveyStmt = $pdo->prepare('SELECT * FROM surveys WHERE id = :id LIMIT 1');
$surveyStmt->execute([':id' => ACTIVE_SURVEY_ID]);
$survey = $surveyStmt->fetch();

if (!$survey) {
    http_response_code(404);
    exit('Survey not found.');
}

$surveyOpen = is_survey_open($survey);
$alreadySubmitted = !empty($_SESSION['submitted_survey_' . ACTIVE_SURVEY_ID]);

// Fetch questions & options
$qStmt = $pdo->prepare(
    'SELECT id, question_text, question_type, is_required, display_order
     FROM questions
     WHERE survey_id = :survey_id
     ORDER BY display_order ASC'
);
$qStmt->execute([':survey_id' => ACTIVE_SURVEY_ID]);
$questions = $qStmt->fetchAll();

$optStmt = $pdo->prepare(
    'SELECT qo.id, qo.question_id, qo.option_text, qo.display_order
     FROM question_options qo
     INNER JOIN questions q ON q.id = qo.question_id
     WHERE q.survey_id = :survey_id
     ORDER BY qo.question_id ASC, qo.display_order ASC'
);
$optStmt->execute([':survey_id' => ACTIVE_SURVEY_ID]);
$optionsByQuestion = [];
foreach ($optStmt->fetchAll() as $opt) {
    $optionsByQuestion[(int)$opt['question_id']][] = $opt;
}

$csrf = csrf_token();
$logoPath = __DIR__ . '/assets/images/bdo-logo.png';
$hasLogo = is_file($logoPath);
$totalQuestions = count($questions);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>BDO SURVEY — STAFF END OF YEAR PARTY </title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/app.css">
    <link rel="icon" type="image/x-icon" href="assets/images/favicon.ico">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/images/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="assets/images/favicon-16x16.png">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/images/apple-touch-icon.png">
</head>
<body>
    <header class="site-header">
        <div class="header-inner">
            <div class="brand-lockup">
                <?php if ($hasLogo): ?>
                    <img src="assets/images/bdo-logo.png" alt="BDO" class="bdo-logo">
                <?php else: ?>
                    <span class="brand-wordmark">BDO</span>
                <?php endif; ?>
                <span class="brand-divider" aria-hidden="true"></span>
                <span class="brand-sub">Staff End Of Year Party Survey</span>
            </div>
            <span class="privacy-pill" title="No personal data collected"> <i class="fas fa-user-secret"></i> Anonymous</span>
        </div>
    </header>

    <main class="app-shell">
        <?php if ($alreadySubmitted): ?>
            <!-- Completion Screen -->
            <section class="card completion-card active" id="screen-complete" aria-live="polite">
                <canvas id="confetti-canvas" class="confetti-canvas" aria-hidden="true"></canvas>
                <div class="completion-content">
                    <div class="success-icon" aria-hidden="true">✓</div>
                    <h1>YOU'RE AWESOME!</h1>
                    <p class="lead">Thank you for sharing your thoughts!</p>
                    <p>Your feedback will help us make future BDO celebrations even more memorable.</p>
                    <p>Here's to more great moments, stronger connections, and unforgettable experiences together!</p>
                    <p class="highlight-line">See you at the next celebration! <i class="fas fa-glass-cheers"></i></p>
                    <div class="confirmation-meta">
                        <span class="badge badge-jade"> <i class="fas fa-check"></i> Response Recorded</span>
                        <span class="badge badge-slate"> <i class="fas fa-user-secret"></i> 100% Anonymous</span>
                    </div>
                </div>
            </section>

        <?php elseif (!$surveyOpen): ?>
            <!-- Survey Closed Screen -->
            <section class="card closed-card active">
                <div class="closed-icon" aria-hidden="true">
                    <i class="fas fa-clock"></i>
                </div>
                <h1>Survey Closed</h1>
                <p>Thank you for your interest in sharing feedback for the BDO End-of-Year Party (19 December 2026).</p>
                <p class="muted">This survey is no longer accepting new responses.</p>
            </section>

        <?php else: ?>
         <!-- Vertical Party Photos flanking the survey on desktop (2 left, 2 right) -->
            <div class="side-photos side-left" aria-hidden="true">
                <div class="photo-frame tilt-left-1">
                    <img src="assets/images/bg-1.jpg" alt="End-of-Year Party moment 1">
                </div>
                <div class="photo-frame tilt-left-2">
                    <img src="assets/images/bg-2.jpg" alt="End-of-Year Party moment 2">
                </div>
            </div>

            <div class="side-photos side-right" aria-hidden="true">
                <div class="photo-frame tilt-right-1">
                    <img src="assets/images/bg-3.jpg" alt="End-of-Year Party moment 3">
                </div>
                <div class="photo-frame tilt-right-2">
                    <img src="assets/images/bg-4.jpg" alt="End-of-Year Party moment 4">
                </div>
            </div>
            <!-- Welcome Screen -->
            <section class="card welcome-card active" id="screen-welcome">
                <div class="hero-banner">
                    <div class="hero-glow" aria-hidden="true"></div>
                    <p class="event-date-tag">BDO East Africa (Rwanda) Ltd </p>
                    <h1 class="hero-title">STAFF END OF YEAR PARTY SURVEY</h1>
                    <!-- <p class="hero-tagline"><?= e(APP_TAGLINE) ?></p> -->
                </div>

                <div class="welcome-body">
                    <p class="greeting">Hey Team!</p>
                    <p class="greeting-sub"></p>
                    <p>We would love to hear your thoughts on our Staff End-of-Year Party held on Saturday, 19 December 2026. Your feedback will help us make future events more enjoyable, strengthen team spirit, and create more opportunities to relax and have fun together.</p>
                    <p>Your feedback is completely anonymous, so feel free to be honest! Let's make the next one even better!</p>

                    <div class="badges-row">
                        <span class="info-badge"> <i class="fas fa-user-secret"></i> 100% Anonymous</span>
                        <span class="info-badge"> <i class="fas fa-clock"></i> Quick &amp; Easy</span>
                        <span class="info-badge"> <i class="fas fa-comments"></i> Your Opinion Matters</span>
                    </div>

                    <button type="button" class="btn btn-primary btn-lg" id="btn-start">
                        LET'S GET STARTED <i class="fas fa-arrow-right"></i>
                    </button>

                    <details class="privacy-notice">
                        <summary>Privacy &amp; Anonymity Notice</summary>
                        <p><strong>What is collected:</strong> Only your answers to the survey questions. We never collect names, emails, employee IDs, departments, IP addresses, cookies for tracking, or device information.</p>
                        <p><strong>How it is used:</strong> Aggregated results are viewed only by authorized BDO administrators to improve future staff events.</p>
                        <p><strong>Retention:</strong> Responses are retained for post-event review and planning before archival or deletion.</p>
                        <p><strong>Tip:</strong> Please avoid writing names or other personal details in your comments.</p>
                    </details>
                </div>
            </section>

            <!-- Survey Form -->
            <form id="survey-form" action="submit.php" method="POST" novalidate hidden>
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="survey_id" value="<?= (int)ACTIVE_SURVEY_ID ?>">

                <!-- Progress Header -->
                <div class="progress-wrapper" id="progress-wrapper">
                    <div class="progress-meta">
                        <span id="progress-label">Question 1 of <?= $totalQuestions ?></span>
                        <span id="progress-percent">0%</span>
                    </div>
                    <div class="progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="progress-track">
                        <div class="progress-fill" id="progress-fill"></div>
                    </div>
                </div>

                <!-- Alert Banner -->
                <div class="alert alert-error" id="form-error" role="alert" hidden></div>

                <!-- Step Cards -->
                <div class="steps-container" id="steps-container">
                    <?php foreach ($questions as $index => $q): ?>
                        <?php
                            $qId = (int)$q['id'];
                            $isRequired = (int)$q['is_required'] === 1;
                            $qOpts = $optionsByQuestion[$qId] ?? [];
                        ?>
                        <section class="card step-card" data-step="<?= $index ?>" data-question-id="<?= $qId ?>" data-required="<?= $isRequired ? '1' : '0' ?>" data-type="<?= e($q['question_type']) ?>" hidden>
                            <div class="step-header">
                                <span class="step-number">Q<?= (int)$q['display_order'] ?></span>
                                <?php if ($isRequired): ?>
                                    <span class="req-badge req-yes">Required</span>
                                <?php else: ?>
                                    <span class="req-badge req-no">Optional</span>
                                <?php endif; ?>
                            </div>

                            <h2 class="question-title" id="label-q-<?= $qId ?>">
                                <?= e($q['question_text']) ?>
                            </h2>

                            <?php if ($q['question_type'] === 'single_choice'): ?>
                                <div class="rating-cards" role="radiogroup" aria-labelledby="label-q-<?= $qId ?>">
                                    <?php foreach ($qOpts as $opt): ?>
                                        <?php
                                            $optId = (int)$opt['id'];
                                            $optText = $opt['option_text'];
                                            switch ($optText) {
                                                case 'Excellent':
                                                case 'Very Satisfied':
                                                    $emoji = '<i class="fa-solid fa-face-grin-stars"></i>';
                                                    break;
                                                case 'Very Good':
                                                case 'Satisfied':
                                                    $emoji = '<i class="fa-solid fa-face-smile"></i>';
                                                    break;
                                                case 'Good':
                                                case 'Neutral':
                                                    $emoji = '<i class="fa-solid fa-face-meh"></i>';
                                                    break;
                                                case 'Fair':
                                                case 'Dissatisfied':
                                                    $emoji = '<i class="fa-solid fa-face-frown-open"></i>';
                                                    break;
                                                case 'Poor':
                                                case 'Very Dissatisfied':
                                                    $emoji = '<i class="fa-solid fa-face-frown"></i>';
                                                    break;
                                                default:
                                                    $emoji = '<i class="fa-solid fa-circle-dot"></i>';
                                                    break;
                                            }
                                        ?>
                                        <label class="rating-card">
                                            <input
                                                type="radio"
                                                name="answers[<?= $qId ?>]"
                                                value="<?= $optId ?>"
                                                data-label="<?= e($optText) ?>"
                                                <?= $isRequired ? 'required' : '' ?>
                                            >
                                            <span class="rating-card-inner">
                                                <span class="rating-emoji" aria-hidden="true"><?= $emoji ?></span>
                                                <span class="rating-text"><?= e($optText) ?></span>
                                                <span class="rating-check" aria-hidden="true">✓</span>
                                            </span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="textarea-group">
                                    <textarea
                                        name="answers[<?= $qId ?>]"
                                        id="textarea-q-<?= $qId ?>"
                                        rows="5"
                                        maxlength="2000"
                                        placeholder="Share your honest thoughts here... (optional)"
                                        aria-labelledby="label-q-<?= $qId ?>"
                                    ></textarea>
                                    <div class="textarea-footer">
                                        <span class="anon-tip">Please don't include names or personal details.</span>
                                        <span class="char-count" data-for="textarea-q-<?= $qId ?>">0 / 2000</span>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <div class="step-nav">
                                <button type="button" class="btn btn-secondary btn-prev">
                                    ← Previous
                                </button>
                                <div class="step-nav-right">
                                    <?php if (!$isRequired): ?>
                                        <button type="button" class="btn btn-ghost btn-skip">Skip</button>
                                    <?php endif; ?>
                                    <button type="button" class="btn btn-primary btn-next">
                                        <?= $index === $totalQuestions - 1 ? 'Review Answers →' : 'Next →' ?>
                                    </button>
                                </div>
                            </div>
                        </section>
                    <?php endforeach; ?>

                    <!-- Final Review Screen -->
                    <section class="card step-card review-card" id="screen-review" data-step="<?= $totalQuestions ?>" hidden>
                        <div class="step-header">
                            <span class="step-number">Final Step</span>
                            <span class="req-badge req-no">Review</span>
                        </div>
                        <h2 class="question-title">Ready to send your feedback?</h2>
                        <p class="muted">Take a quick look at your answers below. You can click any question to edit before submitting anonymously.</p>

                        <div class="review-list" id="review-list"></div>

                        <div class="step-nav">
                            <button type="button" class="btn btn-secondary" id="btn-review-back">
                                ← Edit Last Question
                            </button>
                            <button type="submit" class="btn btn-primary btn-lg" id="btn-submit">
                                Submit Anonymous Feedback <i class="fas fa-paper-plane"></i>
                            </button>
                        </div>
                    </section>
                </div>
            </form>

            <!-- AJAX Completion Screen (shown immediately after submit) -->
            <section class="card completion-card" id="screen-complete-dynamic" hidden aria-live="polite">
                <canvas id="confetti-canvas" class="confetti-canvas" aria-hidden="true"></canvas>
                <div class="completion-content">
                    <div class="success-icon" aria-hidden="true">✓</div>
                    <h1>YOU'RE AWESOME! <i class="fas fa-party-horn"></i></h1>
                    <p class="lead">Thank you for sharing your thoughts!</p>
                    <p>Your feedback will help us make future BDO celebrations even more memorable.</p>
                    <p>Here's to more great moments, stronger connections, and unforgettable experiences together!</p>
                    <p class="highlight-line">See you at the next celebration! <i class="fas fa-party-horn"></i></p>
                    <div class="confirmation-meta">
                        <span class="badge badge-jade"> <i class="fas fa-check"></i> Response Recorded</span>
                        <span class="badge badge-slate"> <i class="fas fa-lock"></i> 100% Anonymous</span>
                    </div>
                </div>
            </section>
        <?php endif; ?>
        <!-- Horizontal photo strip shown only on tablets & phones -->
    <div class="mobile-photo-strip" aria-hidden="true">
        <div class="mobile-photo-card">
            <img src="assets/images/bg-1.jpg" alt="End-of-Year Party moment 1">
        </div>
        <div class="mobile-photo-card">
            <img src="assets/images/bg-2.jpg" alt="End-of-Year Party moment 2">
        </div>
        <div class="mobile-photo-card">
            <img src="assets/images/bg-3.jpg" alt="End-of-Year Party moment 3">
        </div>
        <div class="mobile-photo-card">
            <img src="assets/images/bg-4.jpg" alt="End-of-Year Party moment 4">
        </div>
    </div>
    </main>

    <footer class="site-footer">
        <p>&copy; 2026 BDO East Africa (Rwanda) Ltd </p>
    </footer>

    <script src="assets/js/survey.js" defer></script>
</body>
</html>