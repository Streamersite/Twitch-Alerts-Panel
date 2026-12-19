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
        return res.json().catch(function () {
            return { ok: false, message: 'Ungültige Serverantwort.' };
        });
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

    // Status-Badge Helfer (Verbindet / Online / Offline)
    function updateStatusBadge(mode, label) {
        const badge = document.getElementById('statusBadge');
        const text = document.getElementById('statusText');
        if (!badge || !text) return;
        badge.classList.remove('status-connecting', 'status-online', 'status-offline');
        badge.classList.add('status-' + mode);
        text.textContent = label;
    }

    // Lautstärke initialisieren (0 - 100)
    const volumeSlider = document.getElementById('volumeSlider');
    const soundBtn = document.getElementById('soundToggleBtn');
    const soundIcon = document.getElementById('soundIcon');
    const soundLabel = document.getElementById('soundLabel');

    let currentVolume = volumeSlider ? Number(volumeSlider.value) : 70;
    const savedVol = localStorage.getItem('tsd_volume');
    if (savedVol !== null && !Number.isNaN(Number(savedVol))) {
        currentVolume = Math.max(0, Math.min(100, Number(savedVol)));
        if (volumeSlider) {
            volumeSlider.value = String(currentVolume);
            volumeSlider.title = 'Lautstärke: ' + currentVolume + '%';
        }
    }

    // Einheitlicher Standard-Hinweiston via Web Audio API mit anpassbarer Lautstärke
    let audioCtx = null;
    function playAlertChime() {
        if (soundBtn && soundBtn.dataset.enabled !== '1') return;
        if (currentVolume <= 0) return;

        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return;
            if (!audioCtx) audioCtx = new Ctx();
            if (audioCtx.state === 'suspended') audioCtx.resume();

            const peakGain = Math.max(0.002, (currentVolume / 100) * 0.35);
            const now = audioCtx.currentTime;
            [587.33, 880.0].forEach(function (freq, idx) {
                const osc = audioCtx.createOscillator();
                const gain = audioCtx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(freq, now + idx * 0.14);
                gain.gain.setValueAtTime(0.001, now + idx * 0.14);
                gain.gain.exponentialRampToValueAtTime(peakGain, now + idx * 0.14 + 0.03);
                gain.gain.exponentialRampToValueAtTime(0.001, now + idx * 0.14 + 0.35);
                osc.connect(gain);
                gain.connect(audioCtx.destination);
                osc.start(now + idx * 0.14);
                osc.stop(now + idx * 0.14 + 0.38);
            });
        } catch (e) {}
    }

    if (volumeSlider) {
        volumeSlider.addEventListener('input', function () {
            currentVolume = Math.max(0, Math.min(100, Number(volumeSlider.value)));
            volumeSlider.title = 'Lautstärke: ' + currentVolume + '%';
            localStorage.setItem('tsd_volume', String(currentVolume));
        });
        volumeSlider.addEventListener('change', function () {
            postAction({ action: 'set_volume', volume: currentVolume }).catch(function () {});
            if (currentVolume > 0 && soundBtn && soundBtn.dataset.enabled === '1') {
                playAlertChime();
            }
        });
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
                showToast(res.message || (res.ok ? 'Testalarm ausgelöst.' : 'Testalarm fehlgeschlagen.'), res.ok ? 'success' : 'error');
            } finally {
                testAlarmBtn.disabled = false;
            }
        });
    }

    // Modals öffnen / schließen
    let feedbackCloseTimer = null;

    function openModal(id) {
        const el = document.getElementById(id);
        if (el) el.hidden = false;
    }

    function closeModal(id) {
        const el = document.getElementById(id);
        if (el) el.hidden = true;
        if (id === 'feedbackModal' && feedbackCloseTimer) {
            clearTimeout(feedbackCloseTimer);
            feedbackCloseTimer = null;
        }
    }

    document.addEventListener('click', function (ev) {
        const closeBtn = ev.target.closest('[data-close-modal]');
        if (closeBtn) {
            closeModal(closeBtn.getAttribute('data-close-modal'));
            return;
        }
        if (ev.target.classList && ev.target.classList.contains('modal-backdrop')) {
            closeModal(ev.target.id);
        }
    });

    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape') {
            document.querySelectorAll('.modal-backdrop:not([hidden])').forEach(function (m) {
                closeModal(m.id);
            });
        }
    });

    // Popup: Streambericht erhalten (Download / E-Mail / Abbrechen)
    const openReportModalBtn = document.getElementById('openReportModalBtn');
    const modalReportDownloadBtn = document.getElementById('modalReportDownloadBtn');
    const modalReportEmailBtn = document.getElementById('modalReportEmailBtn');

    if (openReportModalBtn) {
        openReportModalBtn.addEventListener('click', function () {
            openModal('reportModal');
        });
    }

    if (modalReportDownloadBtn) {
        modalReportDownloadBtn.addEventListener('click', function () {
            setTimeout(function () {
                closeModal('reportModal');
            }, 250);
        });
    }

    if (modalReportEmailBtn) {
        modalReportEmailBtn.addEventListener('click', async function () {
            const orig = modalReportEmailBtn.textContent;
            modalReportEmailBtn.disabled = true;
            modalReportEmailBtn.textContent = 'Wird gesendet...';
            try {
                const res = await postAction({ action: 'send_report' });
                showToast(
                    res.message || (res.ok ? 'Streambericht per E-Mail versendet!' : 'Versand fehlgeschlagen.'),
                    res.ok ? 'success' : 'error'
                );
                if (res.ok) {
                    closeModal('reportModal');
                }
            } finally {
                modalReportEmailBtn.disabled = false;
                modalReportEmailBtn.textContent = orig;
            }
        });
    }

    // Popup: Feedback senden
    const openFeedbackModalBtn = document.getElementById('openFeedbackModalBtn');
    const feedbackMessageInput = document.getElementById('feedbackMessage');
    const feedbackFormWrap = document.getElementById('feedbackFormWrap');
    const feedbackSuccessBox = document.getElementById('feedbackSuccessBox');
    const feedbackModalFooter = document.getElementById('feedbackModalFooter');
    const sendFeedbackBtn = document.getElementById('sendFeedbackBtn');

    function resetFeedbackModalState() {
        if (feedbackCloseTimer) {
            clearTimeout(feedbackCloseTimer);
            feedbackCloseTimer = null;
        }
        if (feedbackFormWrap) feedbackFormWrap.hidden = false;
        if (feedbackSuccessBox) feedbackSuccessBox.hidden = true;
        if (feedbackModalFooter) feedbackModalFooter.hidden = false;
        if (sendFeedbackBtn) {
            sendFeedbackBtn.disabled = false;
            sendFeedbackBtn.textContent = 'Senden';
        }
    }

    if (openFeedbackModalBtn) {
        openFeedbackModalBtn.addEventListener('click', function () {
            resetFeedbackModalState();
            openModal('feedbackModal');
            if (feedbackMessageInput) feedbackMessageInput.focus();
        });
    }

    if (sendFeedbackBtn) {
        sendFeedbackBtn.addEventListener('click', async function () {
            const text = feedbackMessageInput ? feedbackMessageInput.value.trim() : '';
            if (text.length < 3) {
                showToast('Bitte gib mindestens 3 Zeichen als Feedback ein.', 'error');
                if (feedbackMessageInput) feedbackMessageInput.focus();
                return;
            }

            sendFeedbackBtn.disabled = true;
            sendFeedbackBtn.textContent = 'Wird gesendet...';
            try {
                const res = await postAction({ action: 'send_feedback', message: text });
                if (res.ok) {
                    if (feedbackMessageInput) feedbackMessageInput.value = '';
                    if (feedbackFormWrap) feedbackFormWrap.hidden = true;
                    if (feedbackModalFooter) feedbackModalFooter.hidden = true;
                    if (feedbackSuccessBox) feedbackSuccessBox.hidden = false;

                    feedbackCloseTimer = setTimeout(function () {
                        closeModal('feedbackModal');
                        resetFeedbackModalState();
                    }, 3000);
                } else {
                    showToast(res.message || 'Feedback konnte nicht gesendet werden.', 'error');
                    sendFeedbackBtn.disabled = false;
                    sendFeedbackBtn.textContent = 'Senden';
                }
            } catch (e) {
                showToast('Verbindungsfehler beim Senden des Feedbacks.', 'error');
                sendFeedbackBtn.disabled = false;
                sendFeedbackBtn.textContent = 'Senden';
            }
        });
    }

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

    window.TSD_APP = {
        apiUrl: apiUrl,
        postAction: postAction,
        showToast: showToast,
        playAlertChime: playAlertChime,
        updateStatusBadge: updateStatusBadge,
        openModal: openModal,
        closeModal: closeModal,
    };
})();
