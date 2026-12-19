(function () {
    'use strict';

    const state = window.TSD_INITIAL_STATE || { last_id: 0, hype_train_record: 0, panels: {} };
    const alarmTimers = {};
    const seenEventIds = new Set();
    const SCROLLABLE_PANELS = new Set(['channelpoints', 'follow', 'sub', 'bits']);
    let eventSource = null;

    // Bereits geladene Event-IDs merken, damit nichts doppelt auslösen kann
    if (state.panels) {
        Object.keys(state.panels).forEach(function (type) {
            const items = state.panels[type] && state.panels[type].items;
            if (Array.isArray(items)) {
                items.forEach(function (it) {
                    if (it && it.id) seenEventIds.add(Number(it.id));
                });
            }
        });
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

    function buildItemLi(item, highlightDuringAlert, isTempTest) {
        const li = document.createElement('li');
        li.className = 'event-item' + (highlightDuringAlert ? ' is-alert-highlight' : '');
        if (isTempTest) {
            li.setAttribute('data-temp-test', '1');
        }
        const detail = formatDetail(item);
        li.innerHTML =
            '<div class="event-main">' +
                '<strong class="event-user">' + escapeHtml(item.username) + '</strong>' +
                (detail ? '<span class="event-detail">' + escapeHtml(detail) + '</span>' : '') +
            '</div>' +
            '<span class="event-time">' + escapeHtml(item.time || '') + '</span>';
        return li;
    }

    function ensureEmptyPlaceholder(listEl) {
        if (!listEl) return;
        const hasRealItems = listEl.querySelector('.event-item');
        const hasEmpty = listEl.querySelector('.panel-empty');
        if (!hasRealItems && !hasEmpty) {
            const emptyLi = document.createElement('li');
            emptyLi.className = 'panel-empty';
            emptyLi.textContent = 'Noch keine Einträge in diesem Stream';
            listEl.appendChild(emptyLi);
        }
    }

    function clearPanelAlarm(panelType) {
        const card = document.querySelector('[data-panel="' + panelType + '"]');
        if (alarmTimers[panelType]) {
            clearTimeout(alarmTimers[panelType]);
            delete alarmTimers[panelType];
        }
        if (!card) return;
        card.classList.remove('alarm-active');
        card.querySelectorAll('.event-item.is-alert-highlight').forEach(function (el) {
            el.classList.remove('is-alert-highlight');
        });
    }

    // Visueller Alert & helle Blink-Markierung des neusten Eintrags: exakt 5 Sekunden
    function trigger5SecondAlarm(panelType, onComplete) {
        const card = document.querySelector('[data-panel="' + panelType + '"]');
        if (!card) {
            if (typeof onComplete === 'function') onComplete();
            return;
        }
        card.classList.add('alarm-active');
        if (alarmTimers[panelType]) {
            clearTimeout(alarmTimers[panelType]);
        }
        alarmTimers[panelType] = setTimeout(function () {
            clearPanelAlarm(panelType);
            if (typeof onComplete === 'function') {
                onComplete();
            }
        }, 5000);

        if (window.TSD_APP) {
            window.TSD_APP.playAlertChime();
        }
    }

    // Sequentieller Testalarm: Testet alle 7 Panels genau 1x nacheinander
    const TEST_SEQUENCE = [
        { event_type: 'channelpoints', username: 'KaffeeTrinker',   amount: 500, detail: 'Trinkpause! (Test)' },
        { event_type: 'follow',        username: 'NeuerFollower99', amount: 1,   detail: 'Test-Follow' },
        { event_type: 'sub',           username: 'TreuerViewer',    amount: 1,   detail: 'Tier 1 Abo (Test)' },
        { event_type: 'bits',          username: 'PixelCheerer',    amount: 500, detail: 'Test-Cheers' },
        { event_type: 'hypetrain',     username: 'Hype Train',      amount: 3,   detail: 'Test Hype Train' },
        { event_type: 'raid',          username: 'TestRaiderTV',    amount: 45,  detail: 'Test-Raid' },
        { event_type: 'shoutout',      username: 'StreamerFreund',  amount: 30,  detail: 'Test-Shoutout' },
    ];

    let testRunning = false;
    let testStepTimer = null;
    let activeTestButton = null;

    function cleanupTempTestItems() {
        document.querySelectorAll('.event-item[data-temp-test="1"]').forEach(function (el) {
            const listEl = el.parentElement;
            el.remove();
            ensureEmptyPlaceholder(listEl);
        });
    }

    function stopSequentialTest(showCanceledToast) {
        testRunning = false;
        if (testStepTimer) {
            clearTimeout(testStepTimer);
            testStepTimer = null;
        }
        TEST_SEQUENCE.forEach(function (item) {
            clearPanelAlarm(item.event_type);
        });
        cleanupTempTestItems();
        if (activeTestButton) {
            activeTestButton.textContent = 'Testalarm';
            activeTestButton.classList.remove('btn-accent');
            activeTestButton.classList.add('btn-secondary');
        }
        if (showCanceledToast && window.TSD_APP) {
            window.TSD_APP.showToast('Testalarm gestoppt.', 'success');
        }
    }

    function toggleSequentialTest(btnEl) {
        activeTestButton = btnEl || document.getElementById('testAlarmBtn');
        if (testRunning) {
            stopSequentialTest(true);
            return;
        }

        testRunning = true;
        if (activeTestButton) {
            activeTestButton.classList.remove('btn-secondary');
            activeTestButton.classList.add('btn-accent');
        }

        function runStep(index) {
            if (!testRunning) return;

            if (index >= TEST_SEQUENCE.length) {
                stopSequentialTest(false);
                if (window.TSD_APP) {
                    window.TSD_APP.showToast('Testalarm für alle 7 Panels abgeschlossen.', 'success');
                }
                return;
            }

            const sample = TEST_SEQUENCE[index];
            const now = new Date();
            const hh = String(now.getHours()).padStart(2, '0');
            const mm = String(now.getMinutes()).padStart(2, '0');

            if (activeTestButton) {
                activeTestButton.textContent = 'Test (' + (index + 1) + '/7) – Stopp';
            }

            const listEl = document.querySelector('[data-list="' + sample.event_type + '"]');
            let tempLi = null;
            if (listEl) {
                const empty = listEl.querySelector('.panel-empty');
                if (empty) empty.remove();
                tempLi = buildItemLi(
                    Object.assign({ time: hh + ':' + mm }, sample),
                    true,
                    true
                );
                listEl.prepend(tempLi);
            }

            trigger5SecondAlarm(sample.event_type, function () {
                if (tempLi && tempLi.parentElement) {
                    const parent = tempLi.parentElement;
                    tempLi.remove();
                    ensureEmptyPlaceholder(parent);
                }
                if (testRunning) {
                    testStepTimer = setTimeout(function () {
                        runStep(index + 1);
                    }, 300);
                }
            });
        }

        runStep(0);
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
                ensureEmptyPlaceholder(listEl);
            } else {
                p.items.slice(0, maxVisible).forEach(function (item) {
                    if (item && item.id) seenEventIds.add(Number(item.id));
                    listEl.appendChild(buildItemLi(item, false, false));
                });
            }
        });
    }

    function handleIncomingEvent(ev) {
        const type = ev.event_type;
        if (!type) return;

        const evId = Number(ev.id || 0);
        if (evId > 0) {
            if (seenEventIds.has(evId)) {
                return;
            }
            seenEventIds.add(evId);
            state.last_id = Math.max(state.last_id, evId);
        }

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

            listEl.prepend(buildItemLi(ev, true, false));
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
            eventSource = null;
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

        // Sauberer Zyklus-Reconnect mit stets aktueller state.last_id
        eventSource.addEventListener('reconnect', function (msg) {
            try {
                const info = JSON.parse(msg.data);
                if (info && info.last_id) {
                    state.last_id = Math.max(state.last_id, Number(info.last_id));
                }
            } catch (e) {}
            if (eventSource) {
                eventSource.close();
                eventSource = null;
            }
            setTimeout(connectSse, 250);
        });

        eventSource.onerror = function () {
            if (eventSource) {
                eventSource.close();
                eventSource = null;
            }
            setTimeout(connectSse, 3000);
        };
    }

    window.TSD_DASHBOARD = {
        applySnapshot: applySnapshot,
        toggleSequentialTest: toggleSequentialTest,
    };

    connectSse();

    // Falls Testalarm von der Einstellungsseite gestartet wurde (?testalarm=1)
    try {
        const params = new URLSearchParams(window.location.search);
        if (params.get('testalarm') === '1') {
            params.delete('testalarm');
            const cleanUrl = window.location.pathname + (params.toString() ? '?' + params.toString() : '');
            window.history.replaceState({}, '', cleanUrl);
            setTimeout(function () {
                toggleSequentialTest(document.getElementById('testAlarmBtn'));
            }, 350);
        }
    } catch (e) {}
})();
