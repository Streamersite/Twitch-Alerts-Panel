(function () {
    'use strict';

    const navbar = document.querySelector('.navbar');
    const csrfToken = navbar ? (navbar.dataset.csrf || '') : '';
    const baseUrl = navbar ? (navbar.dataset.baseUrl || '') : '';

    function apiUrl(path) {
        return baseUrl + path;
    }

    async function postAction(payload) {
        const res = await fetch(apiUrl('/api/action'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken,
            },
            body: JSON.stringify(Object.assign({ csrf_token: csrfToken }, payload)),
        });
        const data = await res.json().catch(function () {
            return { ok: false, message: 'Ungültige Serverantwort.' };
        });
        return data;
    }

    function showToast(message, type) {
        const container = document.getElementById('toastContainer');
        if (!container) return;
        const el = document.createElement('div');
        el.className = 'toast' + (type ? ' toast-' + type : '');
        el.textContent = message;
        container.appendChild(el);
        setTimeout(function () {
            el.remove();
        }, 4200);
    }

    // Einheitlicher Standard-Hinweiston via Web Audio API (keine externen Sounddateien nötig)
    let audioCtx = null;
    function playAlertChime() {
        const btn = document.getElementById('soundToggleBtn');
        if (btn && btn.dataset.enabled !== '1') return;
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return;
            if (!audioCtx) audioCtx = new Ctx();
            if (audioCtx.state === 'suspended') audioCtx.resume();

            const now = audioCtx.currentTime;
            const freqs = [587.33, 880.0]; // Klarer freundlicher Zweiklang (D5 -> A5)
            freqs.forEach(function (freq, idx) {
                const osc = audioCtx.createOscillator();
                const gain = audioCtx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(freq, now + idx * 0.14);
                gain.gain.setValueAtTime(0.001, now + idx * 0.14);
                gain.gain.exponentialRampToValueAtTime(0.18, now + idx * 0.14 + 0.03);
                gain.gain.exponentialRampToValueAtTime(0.001, now + idx * 0.14 + 0.35);
                osc.connect(gain);
                gain.connect(audioCtx.destination);
                osc.start(now + idx * 0.14);
                osc.stop(now + idx * 0.14 + 0.38);
            });
        } catch (e) {
            // Browser blockiert evtl. Audio vor der ersten Nutzerinteraktion
        }
    }

    // Dark- / Light-Mode Toggle
    const themeBtn = document.getElementById('themeToggleBtn');
    const themeIcon = document.getElementById('themeIcon');
    if (themeBtn) {
        themeBtn.addEventListener('click', function () {
            const current = document.documentElement.getAttribute('data-theme') || 'dark';
            const next = current === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-theme', next);
            localStorage.setItem('tsd_theme', next);
            if (themeIcon) themeIcon.innerHTML = next === 'light' ? '&#9728;' : '&#9790;';
            postAction({ action: 'toggle_theme', theme: next }).catch(function () {});
        });
    }

    // Ton-Toggle
    const soundBtn = document.getElementById('soundToggleBtn');
    const soundIcon = document.getElementById('soundIcon');
    const soundLabel = document.getElementById('soundLabel');
    if (soundBtn) {
        soundBtn.addEventListener('click', function () {
            const nextEnabled = soundBtn.dataset.enabled !== '1';
            soundBtn.dataset.enabled = nextEnabled ? '1' : '0';
            soundBtn.classList.toggle('is-active', nextEnabled);
            soundBtn.classList.toggle('is-muted', !nextEnabled);
            if (soundIcon) soundIcon.innerHTML = nextEnabled ? '&#128266;' : '&#128263;';
            if (soundLabel) soundLabel.textContent = nextEnabled ? 'Ton An' : 'Ton Aus';
            postAction({ action: 'toggle_sound', enabled: nextEnabled }).catch(function () {});
            if (nextEnabled) playAlertChime();
        });
    }

    // Testalarm-Button
    const testAlarmBtn = document.getElementById('testAlarmBtn');
    if (testAlarmBtn) {
        testAlarmBtn.addEventListener('click', async function () {
            testAlarmBtn.disabled = true;
            try {
                const res = await postAction({ action: 'test_alarm' });
                if (res.ok) {
                    showToast(res.message || 'Testalarm ausgelöst.', 'success');
                } else {
                    showToast(res.message || 'Testalarm fehlgeschlagen.', 'error');
                }
            } finally {
                testAlarmBtn.disabled = false;
            }
        });
    }

    // Streambericht senden (wenn Modus = email)
    const reportBtn = document.getElementById('reportBtn');
    if (reportBtn && reportBtn.dataset.mode === 'email') {
        reportBtn.addEventListener('click', async function () {
            const originalText = reportBtn.textContent;
            reportBtn.disabled = true;
            reportBtn.textContent = 'Wird gesendet...';
            try {
                const res = await postAction({ action: 'send_report' });
                showToast(res.message || (res.ok ? 'Streambericht versendet!' : 'Versand fehlgeschlagen.'), res.ok ? 'success' : 'error');
            } finally {
                reportBtn.disabled = false;
                reportBtn.textContent = originalText;
            }
        });
    }

    // Modals öffnen / schließen
    function openModal(id) {
        const el = document.getElementById(id);
        if (el) el.hidden = false;
    }

    function closeModal(id) {
        const el = document.getElementById(id);
        if (el) el.hidden = true;
    }

    document.addEventListener('click', function (ev) {
        const closeBtn = ev.target.closest('[data-close-modal]');
        if (closeBtn) {
            closeModal(closeBtn.getAttribute('data-close-modal'));
            return;
        }
        if (ev.target.classList && ev.target.classList.contains('modal-backdrop')) {
            ev.target.hidden = true;
        }
    });

    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape') {
            document.querySelectorAll('.modal-backdrop:not([hidden])').forEach(function (m) {
                m.hidden = true;
            });
        }
    });

    // Neuer Stream (Reset)
    const resetBtn = document.getElementById('resetStreamBtn');
    const confirmResetBtn = document.getElementById('confirmResetBtn');
    if (resetBtn) {
        resetBtn.addEventListener('click', function () {
            openModal('resetModal');
        });
    }
    if (confirmResetBtn) {
        confirmResetBtn.addEventListener('click', async function () {
            confirmResetBtn.disabled = true;
            try {
                const res = await postAction({ action: 'reset_stream' });
                if (res.ok) {
                    closeModal('resetModal');
                    showToast(res.message || 'Stream zurückgesetzt.', 'success');
                    if (window.TSD_DASHBOARD && typeof window.TSD_DASHBOARD.applySnapshot === 'function' && res.snapshot) {
                        window.TSD_DASHBOARD.applySnapshot(res.snapshot);
                    }
                } else {
                    showToast(res.message || 'Reset fehlgeschlagen.', 'error');
                }
            } finally {
                confirmResetBtn.disabled = false;
            }
        });
    }

    // Export für dashboard.js & settings.js
    window.TSD_APP = {
        apiUrl: apiUrl,
        postAction: postAction,
        showToast: showToast,
        playAlertChime: playAlertChime,
        openModal: openModal,
        closeModal: closeModal,
    };
})();
