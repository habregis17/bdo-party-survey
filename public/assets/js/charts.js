(() => {
    'use strict';

    const raw = document.getElementById('chart-data');
    if (!raw || typeof Chart === 'undefined') {
        return;
    }

    const data = JSON.parse(raw.textContent);
    const BDO_SCALE = ['#009966', '#008FD2', '#5B6E7F', '#D76900', '#E81A3B'];

    function makeBar(canvasId, dataset, colors) {
        const el = document.getElementById(canvasId);
        if (!el) return;
        new Chart(el, {
            type: 'bar',
            data: {
                labels: dataset.labels,
                datasets: [{
                    label: 'Responses',
                    data: dataset.data,
                    backgroundColor: colors,
                    borderRadius: 6,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, ticks: { precision: 0 } }
                }
            }
        });
    }

    makeBar('chart-q1', data.q1, BDO_SCALE);
    makeBar('chart-q3', data.q3, BDO_SCALE);
    makeBar('chart-q6', data.q6, BDO_SCALE);

    const sentEl = document.getElementById('chart-sentiment');
    if (sentEl) {
        new Chart(sentEl, {
            type: 'doughnut',
            data: {
                labels: data.sentiment.labels,
                datasets: [{
                    data: data.sentiment.data,
                    backgroundColor: ['#009966', '#5B6E7F', '#E81A3B'],
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom' } }
            }
        });
    }

    const trendEl = document.getElementById('chart-trend');
    if (trendEl) {
        new Chart(trendEl, {
            type: 'line',
            data: {
                labels: data.trend.labels,
                datasets: [{
                    label: 'Anonymous Submissions',
                    data: data.trend.data,
                    borderColor: '#E81A3B',
                    backgroundColor: 'rgba(232, 26, 59, 0.12)',
                    fill: true,
                    tension: 0.3,
                    pointRadius: 4,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, ticks: { precision: 0 } }
                }
            }
        });
    }
})();