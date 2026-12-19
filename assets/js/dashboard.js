(function () {
    'use strict';

    const state = window.TSD_INITIAL_STATE || { last_id: 0, hype_train_record: 0, panels: {} };
    const alarmTimers = {};
    const SCROLLABLE_PANELS = new Set(['channelpoints', 'follow', 'sub', 'bits']);
    let eventSource = null;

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

    function buildItemLi(item, highlightDuringAlert) {
        const li = document.createElement('li');
        li.className = 'event-item' + (highlightDuringAlert ? ' is-alert-highlight' : '');
        const detail = formatDetail(item);
        li.innerHTML =
            '<div class="event-main">' +
                '<strong class="event-user">' + escapeHtml(item.username) + '</strong>' +
                (detail ? '<span class="event-detail">' + escapeHtml(detail) + '</span>' : '') +
            '</div>' +
            '<span class="event-time">' + escapeHtml(item.time || '') + '</span>';
        return li;
    }

    // Visueller Alert & helle Blink-Markierung des neusten Eintrags: exakt 5 Sekunden
    function trigger5SecondAlarm(panelType) {
        const card = document.querySelector('[data-panel="' + panelType + '"]');
        if (!card) return;
        card.classList.add('alarm-active');
        if (alarmTimers[panelType]) {
            clearTimeout(alarmTimers[panelType]);
        }
        alarmTimers[panelType] = setTimeout(function () {
            card.classList.remove('alarm-active');
            card.querySelectorAll('.event-item.is-alert-highlight').forEach(function (el) {
                el.classList.remove('is-alert-highlight');
            });
            delete alarmTimers[panelType];
        }, 5000);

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
            const maxVisible = SCROLLABLE_PANELS.has(type) ? 50 : 5;
            if (!p.items || p.items.length === 0) {
                const emptyLi = document.createElement('li');
                emptyLi.className = 'panel-empty';
                emptyLi.textContent = 'Noch keine Einträge in diesem Stream';
                listEl.appendChild(emptyLi);
            } else {
                p.items.slice(0, maxVisible).forEach(function (item) {
                    listEl.appendChild(buildItemLi(item, false));
                });
            }
        });
    }

    function handleIncomingEvent(ev) {
        const type = ev.event_type;
        if (!type) return;
        state.last_id = Math.max(state.last_id, Number(ev.id || 0));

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

            listEl.querySelectorAll('.event-item.is-alert-highlight').forEach(function (oldEl) {
                oldEl.classList.remove('is-alert-highlight');
            });

            listEl.prepend(buildItemLi(ev, true));
            const maxVisible = SCROLLABLE_PANELS.has(type) ? 50 : 5;
            while (listEl.children.length > maxVisible) {
                listEl.lastElementChild.remove();
            }
        }

        trigger5SecondAlarm(type);
    }

    function connectSse() {
        if (!window.EventSource || !window.TSD_APP) {
            return;
        }
        if (eventSource) {
            eventSource.close();
        }

        const url = window.TSD_APP.apiUrl('/api/sse?last_id=' + encodeURIComponent(state.last_id));
        eventSource = new EventSource(url);

        eventSource.addEventListener('status', function (msg) {
            try {
                const st = JSON.parse(msg.data);
                if (st && st.mode && st.label) {
                    window.TSD_APP.updateStatusBadge(st.mode, st.label);
                }
            } catch (e) {}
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
                setTimeout(connectSse, 3000);
            }
        };
    }

    window.TSD_DASHBOARD = {
        applySnapshot: applySnapshot,
    };

    connectSse();
})();
