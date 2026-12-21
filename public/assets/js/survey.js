(() => {
    'use strict';

    const welcomeScreen = document.getElementById('screen-welcome');
    const form = document.getElementById('survey-form');
    const btnStart = document.getElementById('btn-start');
    const progressFill = document.getElementById('progress-fill');
    const progressTrack = document.getElementById('progress-track');
    const progressLabel = document.getElementById('progress-label');
    const progressPercent = document.getElementById('progress-percent');
    const errorBox = document.getElementById('form-error');
    const completeDynamic = document.getElementById('screen-complete-dynamic');
    const completeStatic = document.getElementById('screen-complete');
    const reviewList = document.getElementById('review-list');
    const btnSubmit = document.getElementById('btn-submit');
    const btnReviewBack = document.getElementById('btn-review-back');

    // Run confetti immediately if already on static completion screen
    if (completeStatic) {
        launchConfetti(document.getElementById('confetti-canvas'));
        return;
    }

    if (!form || !welcomeScreen) {
        return;
    }

    const stepCards = Array.from(form.querySelectorAll('.step-card'));
    const totalQuestions = stepCards.length - 1; // exclude final review card
    const STORAGE_KEY = 'bdo_party_pulse_draft_v1';
    let currentStep = 0;

    function showError(msg) {
        errorBox.textContent = msg;
        errorBox.hidden = false;
        errorBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function clearError() {
        errorBox.textContent = '';
        errorBox.hidden = true;
    }

    function updateProgress() {
        const displayStep = Math.min(currentStep + 1, totalQuestions);
        const pct = currentStep >= totalQuestions
            ? 100
            : Math.round((currentStep / totalQuestions) * 100);

        progressFill.style.width = `${pct}%`;
        progressTrack.setAttribute('aria-valuenow', String(pct));
        progressPercent.textContent = `${pct}%`;
        progressLabel.textContent = currentStep >= totalQuestions
            ? 'Final Review'
            : `Question ${displayStep} of ${totalQuestions}`;
    }

    function showStep(index) {
        clearError();
        currentStep = Math.max(0, Math.min(index, stepCards.length - 1));
        stepCards.forEach((card, i) => {
            card.hidden = i !== currentStep;
        });
        updateProgress();

        if (currentStep === totalQuestions) {
            buildReviewList();
        }
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function validateStep(index) {
        const card = stepCards[index];
        if (!card || index >= totalQuestions) {
            return true;
        }
        const required = card.dataset.required === '1';
        if (!required) {
            return true;
        }
        const type = card.dataset.type;
        if (type === 'single_choice') {
            const checked = card.querySelector('input[type="radio"]:checked');
            if (!checked) {
                showError('Please choose an option to continue.');
                return false;
            }
        } else {
            const textarea = card.querySelector('textarea');
            if (!textarea || textarea.value.trim() === '') {
                showError('Please enter your response to continue.');
                return false;
            }
        }
        return true;
    }

    function saveDraft() {
        try {
            const draft = {};
            const formData = new FormData(form);
            for (const [key, value] of formData.entries()) {
                if (key.startsWith('answers[')) {
                    draft[key] = value;
                }
            }
            sessionStorage.setItem(STORAGE_KEY, JSON.stringify(draft));
        } catch (_) {
            // sessionStorage may be disabled in strict privacy modes
        }
    }

    function restoreDraft() {
        try {
            const raw = sessionStorage.getItem(STORAGE_KEY);
            if (!raw) return;
            const draft = JSON.parse(raw);
            Object.entries(draft).forEach(([name, value]) => {
                const escapedName = CSS.escape(name);
                const radio = form.querySelector(`input[type="radio"][name="${escapedName}"][value="${CSS.escape(String(value))}"]`);
                if (radio) {
                    radio.checked = true;
                    return;
                }
                const textarea = form.querySelector(`textarea[name="${escapedName}"]`);
                if (textarea) {
                    textarea.value = String(value);
                    updateCharCount(textarea);
                }
            });
        } catch (_) {
            // ignore corrupted draft
        }
    }

    function updateCharCount(textarea) {
        const counter = form.querySelector(`.char-count[data-for="${textarea.id}"]`);
        if (counter) {
            counter.textContent = `${textarea.value.length} / 2000`;
        }
    }

    function buildReviewList() {
        reviewList.innerHTML = '';
        for (let i = 0; i < totalQuestions; i++) {
            const card = stepCards[i];
            const qTitle = card.querySelector('.question-title')?.textContent?.trim() || '';
            const type = card.dataset.type;
            let answerDisplay = 'Skipped';
            let isSkipped = true;

            if (type === 'single_choice') {
                const checked = card.querySelector('input[type="radio"]:checked');
                if (checked) {
                    answerDisplay = checked.dataset.label || checked.value;
                    isSkipped = false;
                }
            } else {
                const textarea = card.querySelector('textarea');
                if (textarea && textarea.value.trim() !== '') {
                    answerDisplay = textarea.value.trim();
                    isSkipped = false;
                }
            }

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'review-item';
            btn.innerHTML = `
                <div class="review-q">Q${i + 1}. ${escapeHtml(qTitle)}</div>
                <div class="review-a ${isSkipped ? 'skipped' : ''}">${escapeHtml(answerDisplay)}</div>
            `;
            btn.addEventListener('click', () => showStep(i));
            reviewList.appendChild(btn);
        }
    }

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

    // Event bindings
    btnStart?.addEventListener('click', () => {
        welcomeScreen.hidden = true;
        form.hidden = false;
        restoreDraft();
        showStep(0);
    });

    form.addEventListener('change', (e) => {
        if (e.target.matches('input[type="radio"]')) {
            clearError();
            saveDraft();
        }
    });

    form.addEventListener('input', (e) => {
        if (e.target.matches('textarea')) {
            updateCharCount(e.target);
            saveDraft();
        }
    });

    form.querySelectorAll('.btn-next').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (validateStep(currentStep)) {
                saveDraft();
                showStep(currentStep + 1);
            }
        });
    });

    form.querySelectorAll('.btn-skip').forEach((btn) => {
        btn.addEventListener('click', () => {
            clearError();
            showStep(currentStep + 1);
        });
    });

    form.querySelectorAll('.btn-prev').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (currentStep === 0) {
                form.hidden = true;
                welcomeScreen.hidden = false;
            } else {
                showStep(currentStep - 1);
            }
        });
    });

    btnReviewBack?.addEventListener('click', () => showStep(totalQuestions - 1));

    // Submit via fetch to preserve smooth experience and prevent double submit
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        clearError();

        for (let i = 0; i < totalQuestions; i++) {
            if (!validateStep(i)) {
                showStep(i);
                return;
            }
        }

        btnSubmit.disabled = true;
        btnSubmit.textContent = 'Submitting...';

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: { 'Accept': 'application/json' },
            });
            const data = await response.json();

            if (!response.ok || !data.ok) {
                showError(data.message || 'Could not submit your feedback. Please try again.');
                btnSubmit.disabled = false;
                btnSubmit.textContent = 'Submit Anonymous Feedback 🎉';
                return;
            }

            try { sessionStorage.removeItem(STORAGE_KEY); } catch (_) {}
            form.hidden = true;
            completeDynamic.hidden = false;
            launchConfetti(document.getElementById('confetti-canvas'));
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } catch (_) {
            showError('Network error while submitting. Please check your connection and try again.');
            btnSubmit.disabled = false;
            btnSubmit.textContent = 'Submit Anonymous Feedback 🎉';
        }
    });

    // Lightweight BDO-branded confetti animation (respects reduced motion)
    function launchConfetti(canvas) {
        if (!canvas || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }
        const ctx = canvas.getContext('2d');
        const colors = ['#E81A3B', '#98002E', '#008FD2', '#D76900', '#009966', '#FFD166'];
        const dpr = window.devicePixelRatio || 1;
        const rect = canvas.getBoundingClientRect();
        canvas.width = rect.width * dpr;
        canvas.height = rect.height * dpr;
        ctx.scale(dpr, dpr);

        const pieces = Array.from({ length: 85 }, () => ({
            x: Math.random() * rect.width,
            y: -20 - Math.random() * 140,
            w: 6 + Math.random() * 6,
            h: 4 + Math.random() * 5,
            vx: -1.5 + Math.random() * 3,
            vy: 2 + Math.random() * 3.5,
            angle: Math.random() * 360,
            spin: -4 + Math.random() * 8,
            color: colors[Math.floor(Math.random() * colors.length)],
        }));

        let frames = 0;
        const maxFrames = 180;
        function draw() {
            ctx.clearRect(0, 0, rect.width, rect.height);
            pieces.forEach((p) => {
                p.x += p.vx;
                p.y += p.vy;
                p.angle += p.spin;
                ctx.save();
                ctx.translate(p.x, p.y);
                ctx.rotate((p.angle * Math.PI) / 180);
                ctx.fillStyle = p.color;
                ctx.fillRect(-p.w / 2, -p.h / 2, p.w, p.h);
                ctx.restore();
            });
            frames++;
            if (frames < maxFrames) {
                requestAnimationFrame(draw);
            } else {
                ctx.clearRect(0, 0, rect.width, rect.height);
            }
        }
        requestAnimationFrame(draw);
    }
})();