(function () {
    'use strict';

    const state = window.TSD_INITIAL_STATE || { last_id: 0, hype_train_record: 0, panels: {} };
    const alarmTimers = {};
    let eventSource = null;

    const statusBadge = document.getElementById('statusBadge');
    const statusText = document.getElementById('statusText');

    function setStatus(mode, label) {
        if (!statusBadge || !statusText) return;
        statusBadge.classList.remove('status-connecting', 'status-online', 'status-offline');
        statusBadge.classList.add('status-' + mode);
        statusText.textContent = label;
    }

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str == null ? '' : String(str);
        return div.innerHTML;
    }

    function formatHeadline(type, p) {
        if (type === 'raid') return p.count + ' (' + p.total + ' Viewer)';
        if (type === 'bits') return Number(p.total || 0).toLocaleString('de-DE');
        if (type === 'sub') return String(p.total || 0);
        if (type === 'hypetrain') return 'Stufe ' + Number(p.max_level || 0);
        return String(p.count || 0);
    }

    function formatDetail(item) {
        const t = item.event_type;
        const amt = Number(item.amount || 0);
        const det = item.detail ? String(item.detail) : '';
        if (t === 'raid') return amt + ' Viewer';
        if (t === 'bits') return amt + ' Bits' + (det ? ' · ' + det : '');
        if (t === 'hypetrain') return 'Stufe ' + amt + (det ? ' · ' + det : '');
        if (t === 'channelpoints') return (det || 'Prämie') + ' (' + amt + ' Pkt.)';
        return det;
    }

    function buildItemLi(item) {
        const li = document.createElement('li');
        li.className = 'event-item' + (item.is_test ? ' is-test' : '');
        const detail = formatDetail(item);
        li.innerHTML =
            '<div class="event-main">' +
                '<strong class="event-user">' + escapeHtml(item.username) + '</strong>' +
                (detail ? '<span class="event-detail">' + escapeHtml(detail) + '</span>' : '') +
            '</div>' +
            '<span class="event-time">' + escapeHtml(item.time || '') + '</span>';
        return li;
    }

    function trigger15SecondAlarm(panelType) {
        const card = document.querySelector('[data-panel="' + panelType + '"]');
        if (!card) return;
        card.classList.add('alarm-active');
        if (alarmTimers[panelType]) {
            clearTimeout(alarmTimers[panelType]);
        }
        alarmTimers[panelType] = setTimeout(function () {
            card.classList.remove('alarm-active');
            delete alarmTimers[panelType];
        }, 15000); // Feste 15 Sekunden

        if (window.TSD_APP) {
            window.TSD_APP.playAlertChime();
        }
    }

    function applySnapshot(snap) {
        state.last_id = Number(snap.last_id || 0);
        state.hype_train_record = Number(snap.hype_train_record || 0);
        state.panels = snap.panels || {};

        const recEl = document.getElementById('hypeTrainRecordValue');
        if (recEl) recEl.textContent = 'Stufe ' + state.hype_train_record;

        Object.keys(state.panels).forEach(function (type) {
            const p = state.panels[type];
            const counterEl = document.querySelector('[data-counter="' + type + '"]');
            if (counterEl) counterEl.textContent = formatHeadline(type, p);

            const listEl = document.querySelector('[data-list="' + type + '"]');
            if (!listEl) return;
            listEl.innerHTML = '';
            if (!p.items || p.items.length === 0) {
                const emptyLi = document.createElement('li');
                emptyLi.className = 'panel-empty';
                emptyLi.textContent = 'Noch keine Einträge in diesem Stream';
                listEl.appendChild(emptyLi);
            } else {
                p.items.forEach(function (item) {
                    listEl.appendChild(buildItemLi(item));
                });
            }
        });
    }

    function handleIncomingEvent(ev) {
        const type = ev.event_type;
        if (!type) return;
        state.last_id = Math.max(state.last_id, Number(ev.id || 0));

        // Echte Events zählen in die Tageszähler; Testalarme lösen nur den 15s-Alarm + Eintrag aus
        if (!ev.is_test && state.panels[type]) {
            const p = state.panels[type];
            const amt = Number(ev.amount || 0);
            p.count = Number(p.count || 0) + 1;
            p.total = Number(p.total || 0) + amt;
            if (type === 'hypetrain' && amt > Number(p.max_level || 0)) {
                p.max_level = amt;
            }
            const counterEl = document.querySelector('[data-counter="' + type + '"]');
            if (counterEl) counterEl.textContent = formatHeadline(type, p);
        }

        if (typeof ev.hype_train_record !== 'undefined') {
            const rec = Number(ev.hype_train_record);
            if (rec > state.hype_train_record) {
                state.hype_train_record = rec;
                const recEl = document.getElementById('hypeTrainRecordValue');
                if (recEl) recEl.textContent = 'Stufe ' + rec;
            }
        }

        const listEl = document.querySelector('[data-list="' + type + '"]');
        if (listEl) {
            const empty = listEl.querySelector('.panel-empty');
            if (empty) empty.remove();
            listEl.prepend(buildItemLi(ev));
            while (listEl.children.length > 25) {
                listEl.lastElementChild.remove();
            }
        }

        trigger15SecondAlarm(type);
    }

    function connectSse() {
        if (!window.EventSource || !window.TSD_APP) {
            setStatus('offline', 'Offline');
            return;
        }
        if (eventSource) {
            eventSource.close();
        }

        setStatus('connecting', 'Verbindet');
        const url = window.TSD_APP.apiUrl('/api/sse?last_id=' + encodeURIComponent(state.last_id));
        eventSource = new EventSource(url);

        eventSource.addEventListener('connected', function () {
            setStatus('online', 'Online');
        });

        eventSource.addEventListener('stream_event', function (msg) {
            try {
                const ev = JSON.parse(msg.data);
                handleIncomingEvent(ev);
            } catch (e) {}
        });

        eventSource.addEventListener('reset', function (msg) {
            try {
                const snap = JSON.parse(msg.data);
                applySnapshot(snap);
            } catch (e) {}
        });

        eventSource.onerror = function () {
            if (eventSource && eventSource.readyState === EventSource.CLOSED) {
                setStatus('offline', 'Offline');
                setTimeout(connectSse, 3000);
            } else {
                setStatus('connecting', 'Verbindet');
            }
        };
    }

    window.TSD_DASHBOARD = {
        applySnapshot: applySnapshot,
    };

    connectSse();
})();
