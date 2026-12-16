(function () {
    'use strict';

    // Status-Badge auf der Einstellungsseite sauber auf Online setzen
    const statusBadge = document.getElementById('statusBadge');
    const statusText = document.getElementById('statusText');
    if (statusBadge && statusText) {
        statusBadge.classList.remove('status-connecting', 'status-offline');
        statusBadge.classList.add('status-online');
        statusText.textContent = 'Online';
    }

    // Hilfe-Modal für Twitch Developer Schlüssel
    const helpBtn = document.getElementById('openTwitchHelpBtn');
    if (helpBtn && window.TSD_APP) {
        helpBtn.addEventListener('click', function () {
            window.TSD_APP.openModal('twitchHelpModal');
        });
    }

    // Kopieren-Buttons
    document.querySelectorAll('[data-copy]').forEach(function (btn) {
        btn.addEventListener('click', async function () {
            const target = document.querySelector(btn.getAttribute('data-copy'));
            if (!target) return;
            try {
                await navigator.clipboard.writeText(target.textContent.trim());
                if (window.TSD_APP) window.TSD_APP.showToast('In die Zwischenablage kopiert.', 'success');
            } catch (e) {
                if (window.TSD_APP) window.TSD_APP.showToast('Kopieren nicht möglich – bitte manuell markieren.', 'error');
            }
        });
    });

    // Toggle zwischen PDF-Download und E-Mail-Versand
    const modeRadios = document.querySelectorAll('input[name="report_mode"]');
    const emailConfigWrap = document.getElementById('emailConfigWrap');
    const sendTestEmailBtn = document.getElementById('sendTestEmailBtn');

    function syncEmailModeUi() {
        const selected = document.querySelector('input[name="report_mode"]:checked');
        const isEmail = selected && selected.value === 'email';
        if (emailConfigWrap) emailConfigWrap.hidden = !isEmail;
        if (sendTestEmailBtn) sendTestEmailBtn.hidden = !isEmail;
        document.querySelectorAll('.mode-option').forEach(function (lbl) {
            const inp = lbl.querySelector('input[type="radio"]');
            lbl.classList.toggle('selected', Boolean(inp && inp.checked));
        });
    }

    modeRadios.forEach(function (radio) {
        radio.addEventListener('change', syncEmailModeUi);
    });
    syncEmailModeUi();

    // Toggle zwischen SMTP und Server-Standard (PHP mail())
    const mailMethodSelect = document.getElementById('mail_method');
    const smtpFieldsWrap = document.getElementById('smtpFieldsWrap');
    if (mailMethodSelect && smtpFieldsWrap) {
        const syncMailMethod = function () {
            smtpFieldsWrap.hidden = mailMethodSelect.value !== 'smtp';
        };
        mailMethodSelect.addEventListener('change', syncMailMethod);
        syncMailMethod();
    }

    // Test-E-Mail senden
    if (sendTestEmailBtn && window.TSD_APP) {
        sendTestEmailBtn.addEventListener('click', async function () {
            const orig = sendTestEmailBtn.textContent;
            sendTestEmailBtn.disabled = true;
            sendTestEmailBtn.textContent = 'Sende Test-E-Mail...';
            try {
                const res = await window.TSD_APP.postAction({ action: 'test_email' });
                window.TSD_APP.showToast(res.message || 'Fertig.', res.ok ? 'success' : 'error');
            } finally {
                sendTestEmailBtn.disabled = false;
                sendTestEmailBtn.textContent = orig;
            }
        });
    }

    // EventSub-Webhooks manuell prüfen / registrieren
    const regBtn = document.getElementById('registerEventSubBtn');
    if (regBtn && window.TSD_APP) {
        regBtn.addEventListener('click', async function () {
            const orig = regBtn.textContent;
            regBtn.disabled = true;
            regBtn.textContent = 'Prüfe EventSub...';
            try {
                const res = await window.TSD_APP.postAction({ action: 'register_eventsub' });
                window.TSD_APP.showToast(res.message || 'Abgeschlossen.', res.ok ? 'success' : 'error');
            } finally {
                regBtn.disabled = false;
                regBtn.textContent = orig;
            }
        });
    }
})();
