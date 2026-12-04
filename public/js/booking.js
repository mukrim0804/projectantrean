(() => {
    'use strict';

    const bootstrap = window.__BOOKING_BOOTSTRAP__;
    if (!bootstrap || !bootstrap.state) {
        return;
    }

    const i18n = window.__I18N__ || {};

    function t(key, params = {}) {
        let template = Object.prototype.hasOwnProperty.call(i18n, key) ? String(i18n[key]) : key;
        for (const [paramKey, paramVal] of Object.entries(params)) {
            template = template.replaceAll(`:${paramKey}`, String(paramVal ?? ''));
        }
        return template;
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const endpoints = bootstrap.endpoints;

    const appState = {
        schedule: bootstrap.state,
        selectedBarberId: null,
        selectedSlot: '14:00',
        selectedServiceId: null,
        viewMode: window.innerWidth < 1024 ? 'single' : 'matrix',
        busy: false,
        logs: [],
        alertTimer: null,
    };

    const dom = {
        sandboxTokenCode: document.getElementById('sandboxTokenCode'),
        btnResetDemo: document.getElementById('btnResetDemo'),
        mobileChairStrip: document.getElementById('mobileChairStrip'),
        bookingForm: document.getElementById('bookingForm'),
        targetChairBadge: document.getElementById('targetChairBadge'),
        targetStatusBadge: document.getElementById('targetStatusBadge'),
        targetSummaryMain: document.getElementById('targetSummaryMain'),
        targetSummaryDate: document.getElementById('targetSummaryDate'),
        customerNameInput: document.getElementById('customerNameInput'),
        barberSelect: document.getElementById('barberSelect'),
        slotSelect: document.getElementById('slotSelect'),
        serviceSelect: document.getElementById('serviceSelect'),
        btnSubmitBooking: document.getElementById('btnSubmitBooking'),
        btnSubmitLabel: document.getElementById('btnSubmitLabel'),
        btnSimulateDouble: document.getElementById('btnSimulateDouble'),
        btnSimulateLabel: document.getElementById('btnSimulateLabel'),
        btnTestPastSlot: document.getElementById('btnTestPastSlot'),
        pastTargetLabel: document.getElementById('pastTargetLabel'),
        serverClock: document.getElementById('serverClock'),
        folioDateHeading: document.getElementById('folioDateHeading'),
        dateSwitcher: document.getElementById('dateSwitcher'),
        btnViewMatrix: document.getElementById('btnViewMatrix'),
        btnViewSingle: document.getElementById('btnViewSingle'),
        quickTip: document.getElementById('quickTip'),
        btnCloseTip: document.getElementById('btnCloseTip'),
        shiftedDateNote: document.getElementById('shiftedDateNote'),
        ledgerAlert: document.getElementById('ledgerAlert'),
        ledgerAlertTag: document.getElementById('ledgerAlertTag'),
        ledgerAlertMsg: document.getElementById('ledgerAlertMsg'),
        btnCloseAlert: document.getElementById('btnCloseAlert'),
        summaryStrip: document.getElementById('summaryStrip'),
        allChairsMatrixWrap: document.getElementById('allChairsMatrixWrap'),
        allChairsMatrix: document.getElementById('allChairsMatrix'),
        singleChairWrap: document.getElementById('singleChairWrap'),
        singleChairCode: document.getElementById('singleChairCode'),
        singleChairName: document.getElementById('singleChairName'),
        singleChairRows: document.getElementById('singleChairRows'),
        apiInspector: document.getElementById('apiInspector'),
        inspectorStatePill: document.getElementById('inspectorStatePill'),
        inspectorBody: document.getElementById('inspectorBody'),
        btnToggleJson: document.getElementById('btnToggleJson'),
        jsonToggleLabel: document.getElementById('jsonToggleLabel'),
        inspectorRawJson: document.getElementById('inspectorRawJson'),
        mobileDockChair: document.getElementById('mobileDockChair'),
        mobileDockSlot: document.getElementById('mobileDockSlot'),
        btnMobileBook: document.getElementById('btnMobileBook'),
        btnMobileRace: document.getElementById('btnMobileRace'),
        btnToggleProof: document.getElementById('btnToggleProof'),
        proofDrawer: document.getElementById('proofDrawer'),
        proofLogCount: document.getElementById('proofLogCount'),
        proofLogList: document.getElementById('proofLogList'),
        btnClearLogs: document.getElementById('btnClearLogs'),
        btnCloseProof: document.getElementById('btnCloseProof'),
    };

    /* ======================================================================
       Helpers
       ====================================================================== */
    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatRupiah(amount) {
        return 'Rp ' + Number(amount || 0).toLocaleString('id-ID');
    }

    function nowClock() {
        return new Date().toLocaleTimeString(t('clock_locale') || 'id-ID', {
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: false,
        });
    }

    function getActiveBarber() {
        const barbers = appState.schedule.barbers || [];
        return barbers.find((b) => b.id === appState.selectedBarberId) || barbers[0] || null;
    }

    function getActiveService() {
        const services = appState.schedule.services || [];
        return services.find((s) => s.id === appState.selectedServiceId) || services[0] || null;
    }

    function getActiveDateMeta() {
        const dates = appState.schedule.dates || [];
        return dates.find((d) => d.date === appState.schedule.active_date) || dates[0] || {
            date: appState.schedule.active_date,
            short_label: appState.schedule.active_date,
            full_label: appState.schedule.active_date,
        };
    }

    function getSelectedSlotObj() {
        const barber = getActiveBarber();
        if (!barber) return null;
        return barber.slots.find((s) => s.time_slot === appState.selectedSlot) || barber.slots[0] || null;
    }

    function ensureValidSelection(preservePreferredSlot = true) {
        const barbers = appState.schedule.barbers || [];
        const services = appState.schedule.services || [];

        if (!barbers.some((b) => b.id === appState.selectedBarberId)) {
            appState.selectedBarberId = barbers[0]?.id ?? null;
        }
        if (!services.some((s) => s.id === appState.selectedServiceId)) {
            appState.selectedServiceId = services[0]?.id ?? null;
        }

        const barber = getActiveBarber();
        if (!barber) return;

        const hasCurrent = barber.slots.some((s) => s.time_slot === appState.selectedSlot);
        if (!preservePreferredSlot || !hasCurrent) {
            const slot14 = barber.slots.find((s) => s.time_slot === '14:00' && s.status === 'available');
            const firstAvail = barber.slots.find((s) => s.status === 'available');
            appState.selectedSlot = slot14?.time_slot || firstAvail?.time_slot || '14:00';
        }
    }

    function stripStateForJson(data) {
        if (!data || typeof data !== 'object') return data;
        const clone = { ...data };
        if (clone.data && typeof clone.data === 'object') {
            const dataClone = { ...clone.data };
            delete dataClone.state;
            clone.data = dataClone;
        }
        return clone;
    }

    async function requestJson(url, options = {}) {
        const method = options.method || 'GET';
        const headers = {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        };
        if (method !== 'GET') {
            headers['Content-Type'] = 'application/json';
            headers['X-CSRF-TOKEN'] = csrfToken;
        }

        const res = await fetch(url, {
            method,
            headers,
            credentials: 'same-origin',
            body: options.body ? JSON.stringify(options.body) : undefined,
        });

        let data = {};
        try {
            data = await res.json();
        } catch {
            data = { success: false, message: t('http_error', { status: res.status }) };
        }

        return { ok: res.ok, status: res.status, data };
    }

    /* ======================================================================
       Alerts & Logs
       ====================================================================== */
    function showAlert(tone, tag, message) {
        if (appState.alertTimer) clearTimeout(appState.alertTimer);
        dom.ledgerAlert.dataset.tone = tone;
        dom.ledgerAlertTag.textContent = tag;
        dom.ledgerAlertMsg.textContent = message;
        dom.ledgerAlert.hidden = false;
        appState.alertTimer = setTimeout(() => {
            dom.ledgerAlert.hidden = true;
        }, 6500);
    }

    function appendLogs(entries) {
        if (!Array.isArray(entries) || entries.length === 0) return;
        const stamp = nowClock();
        for (const entry of entries) {
            appState.logs.unshift({
                time: stamp,
                step: entry.step || 'BACKEND',
                status: entry.status || 'info',
                detail: entry.detail || '',
            });
        }
        appState.logs = appState.logs.slice(0, 50);
        renderProofLogs();
    }

    function renderProofLogs() {
        dom.proofLogCount.textContent = String(appState.logs.length);
        if (appState.logs.length === 0) {
            dom.proofLogList.innerHTML = `<div class="proof-entry proof-entry--info"><div class="proof-entry__detail">${escapeHtml(t('no_logs'))}</div></div>`;
            return;
        }

        dom.proofLogList.innerHTML = appState.logs.map((item) => {
            const cls = item.status === 'error'
                ? 'proof-entry proof-entry--error'
                : (item.status === 'info' ? 'proof-entry proof-entry--info' : 'proof-entry');
            return `
                <div class="${cls}">
                    <div class="proof-entry__head">
                        <span>${escapeHtml(item.step)}</span>
                        <span class="proof-entry__time">${escapeHtml(item.time)}</span>
                    </div>
                    <div class="proof-entry__detail">${escapeHtml(item.detail)}</div>
                </div>
            `;
        }).join('');
    }

    function setProofOpen(open) {
        dom.proofDrawer.hidden = !open;
        dom.btnToggleProof.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    /* ======================================================================
       Renderers
       ====================================================================== */
    function renderAll(flashInfo = null) {
        const s = appState.schedule;
        const dateMeta = getActiveDateMeta();

        dom.sandboxTokenCode.textContent = s.sandbox_token;
        dom.serverClock.textContent = `${s.server_time} ${s.timezone_label}`;
        dom.folioDateHeading.textContent = dateMeta.full_label;
        dom.shiftedDateNote.hidden = !(s.shifted_to_tomorrow && s.active_date === s.default_demo_date);
        dom.pastTargetLabel.textContent = s.past_test_target?.time_slot || '10:00';

        renderDateSwitcher();
        renderMobileChairStrip();
        renderSchedule(flashInfo);
        renderForm();
        renderMobileDock();
    }

    function renderDateSwitcher() {
        const dates = appState.schedule.dates || [];
        dom.dateSwitcher.innerHTML = dates.map((d) => {
            const isActive = d.date === appState.schedule.active_date;
            return `
                <button type="button" class="seg-btn ${isActive ? 'is-active' : ''}" data-date="${escapeHtml(d.date)}" role="tab" aria-selected="${isActive ? 'true' : 'false'}">
                    ${escapeHtml(d.short_label)}
                </button>
            `;
        }).join('');
    }

    function renderMobileChairStrip() {
        const barbers = appState.schedule.barbers || [];
        dom.mobileChairStrip.innerHTML = barbers.map((b) => {
            const isActive = b.id === appState.selectedBarberId;
            return `
                <button type="button" class="mobile-barber-btn ${isActive ? 'is-active' : ''}" data-barber-id="${b.id}" role="tab" aria-selected="${isActive ? 'true' : 'false'}">
                    ${escapeHtml(b.short_name)} (${b.booked_count}/${b.total_slots})
                </button>
            `;
        }).join('');
    }

    function renderSchedule(flashInfo = null) {
        const sum = appState.schedule.summary;
        dom.summaryStrip.textContent = t('summary_booked', {
            booked: sum.booked_slots,
            total: sum.total_slots,
        });

        dom.btnViewMatrix.classList.toggle('is-active', appState.viewMode === 'matrix');
        dom.btnViewSingle.classList.toggle('is-active', appState.viewMode === 'single');

        if (appState.viewMode === 'matrix') {
            dom.allChairsMatrixWrap.hidden = false;
            dom.singleChairWrap.hidden = true;
            renderMatrixTable(flashInfo);
        } else {
            dom.allChairsMatrixWrap.hidden = true;
            dom.singleChairWrap.hidden = false;
            renderSingleChairRows(flashInfo);
        }
    }

    function renderSlotContent(barber, slot, flashInfo) {
        const isSelected = barber.id === appState.selectedBarberId && slot.time_slot === appState.selectedSlot;

        if (slot.status === 'booked' && slot.booking) {
            let cls = 'slot-booked-cell';
            if (isSelected) cls += ' is-selected';
            if (flashInfo && flashInfo.barberId === barber.id && flashInfo.timeSlot === slot.time_slot) {
                cls += flashInfo.type === 'conflict' ? ' is-flash-conflict' : ' is-flash-booked';
            }
            return `
                <div class="${cls}" data-select-barber="${barber.id}" data-select-slot="${slot.time_slot}">
                    <div class="booked-info">
                        <span class="booked-name">${escapeHtml(slot.booking.customer_name)}</span>
                        <span class="booked-tag">${escapeHtml(t('status_booked'))}</span>
                    </div>
                    <div class="booked-actions">
                        <button type="button" class="chip-btn" data-action="race-slot" data-barber-id="${barber.id}" data-slot="${slot.time_slot}">${escapeHtml(t('slot_test_409'))}</button>
                        <button type="button" class="chip-btn chip-btn--cancel" data-action="cancel-booking" data-booking-id="${slot.booking.id}" title="${escapeHtml(t('slot_cancel_title'))}">&times;</button>
                    </div>
                </div>
            `;
        }

        if (slot.status === 'past') {
            return `
                <span class="slot-past-label" data-select-barber="${barber.id}" data-select-slot="${slot.time_slot}">${escapeHtml(t('status_past'))}</span>
            `;
        }

        return `
            <button type="button" class="slot-btn ${isSelected ? 'is-selected' : ''}" data-select-barber="${barber.id}" data-select-slot="${slot.time_slot}">
                <span>${escapeHtml(isSelected ? t('slot_selected') : t('slot_select'))}</span>
            </button>
        `;
    }

    function renderMatrixTable(flashInfo) {
        const barbers = appState.schedule.barbers || [];
        const slots = appState.schedule.operational_slots || [];

        const headCols = barbers.map((b) => `
            <th>
                <span class="th-chair">${escapeHtml(b.chair_code)}</span>
                <span class="th-name">${escapeHtml(b.short_name)}</span>
            </th>
        `).join('');

        const bodyRows = slots.map((timeSlot) => {
            const cells = barbers.map((b) => {
                const slot = b.slots.find((item) => item.time_slot === timeSlot);
                if (!slot) return '<td></td>';
                return `<td>${renderSlotContent(b, slot, flashInfo)}</td>`;
            }).join('');

            return `
                <tr>
                    <td class="time-gutter ${timeSlot === '14:00' ? 'time-gutter--target' : ''}">${escapeHtml(timeSlot)}</td>
                    ${cells}
                </tr>
            `;
        }).join('');

        dom.allChairsMatrix.innerHTML = `
            <thead>
                <tr>
                    <th class="col-time">${escapeHtml(t('table_time_header'))}</th>
                    ${headCols}
                </tr>
            </thead>
            <tbody>${bodyRows}</tbody>
        `;
    }

    function renderSingleChairRows(flashInfo) {
        const barber = getActiveBarber();
        if (!barber) return;

        dom.singleChairName.textContent = barber.name;
        dom.singleChairCode.textContent = barber.chair_code;

        dom.singleChairRows.innerHTML = barber.slots.map((slot) => `
            <div class="ruled-row">
                <span class="ruled-row__time">${escapeHtml(slot.time_slot)}</span>
                <div>${renderSlotContent(barber, slot, flashInfo)}</div>
            </div>
        `).join('');
    }

    function renderForm() {
        const barbers = appState.schedule.barbers || [];
        const services = appState.schedule.services || [];
        const barber = getActiveBarber();
        const slotObj = getSelectedSlotObj();
        const dateMeta = getActiveDateMeta();

        if (!barber || !slotObj) return;

        dom.barberSelect.innerHTML = barbers.map((b) => `
            <option value="${b.id}" ${b.id === barber.id ? 'selected' : ''}>${escapeHtml(b.short_name)} (${escapeHtml(b.chair_code)})</option>
        `).join('');

        dom.slotSelect.innerHTML = barber.slots.map((s) => {
            const label = s.status === 'booked'
                ? `${s.time_slot} · ${t('status_booked')}`
                : (s.status === 'past' ? `${s.time_slot} · ${t('status_past')}` : s.time_slot);
            return `<option value="${s.time_slot}" ${s.time_slot === slotObj.time_slot ? 'selected' : ''}>${escapeHtml(label)}</option>`;
        }).join('');

        dom.serviceSelect.innerHTML = services.map((srv) => `
            <option value="${srv.id}" ${srv.id === appState.selectedServiceId ? 'selected' : ''}>
                ${escapeHtml(srv.name)} · ${formatRupiah(srv.price)} (${srv.duration_mins}m)
            </option>
        `).join('');

        dom.targetChairBadge.textContent = barber.chair_code;
        dom.targetSummaryMain.textContent = `${barber.short_name} · ${slotObj.time_slot}`;
        dom.targetSummaryDate.textContent = dateMeta.short_label;

        dom.targetStatusBadge.className = `status-badge status-badge--${slotObj.status}`;
        dom.targetStatusBadge.textContent = slotObj.status === 'booked'
            ? t('status_booked_by', { name: slotObj.booking?.customer_name || '-' })
            : (slotObj.status === 'past' ? t('status_past') : t('status_available'));

        const isAvailable = slotObj.status === 'available';
        dom.btnSubmitBooking.disabled = appState.busy || !isAvailable;
        dom.btnSubmitLabel.textContent = isAvailable
            ? t('book_slot_btn', { slot: slotObj.time_slot })
            : (slotObj.status === 'booked'
                ? t('slot_booked_btn', { slot: slotObj.time_slot })
                : t('slot_past_btn', { slot: slotObj.time_slot }));

        dom.btnSimulateLabel.textContent = t('simulate_double_btn', { slot: slotObj.time_slot });
        dom.btnSimulateDouble.disabled = appState.busy;
        dom.btnTestPastSlot.disabled = appState.busy;
    }

    function renderMobileDock() {
        const barber = getActiveBarber();
        const slotObj = getSelectedSlotObj();
        if (!barber || !slotObj) return;

        const statusWord = slotObj.status === 'booked'
            ? t('status_booked')
            : (slotObj.status === 'past' ? t('status_past') : t('status_available'));
        dom.mobileDockChair.textContent = barber.short_name;
        dom.mobileDockSlot.textContent = `${slotObj.time_slot} · ${statusWord}`;
        dom.btnMobileBook.disabled = appState.busy || slotObj.status !== 'available';
        dom.btnMobileRace.disabled = appState.busy;
    }

    /* ======================================================================
       Stempel Status HTTP
       ====================================================================== */
    function renderInspectorStamps(items, rawPayload) {
        const isDual = items.length > 1;
        dom.inspectorStatePill.textContent = isDual ? t('parallel_reqs_pill') : `HTTP ${items[0]?.status ?? 200}`;

        const cards = items.map((item) => {
            const status = item.status;
            const d = item.data || {};
            const stampClass = status === 201
                ? 'ink-stamp--201'
                : (status === 409 ? 'ink-stamp--409' : (status === 200 ? 'ink-stamp--200' : 'ink-stamp--422'));
            const stampText = status === 201
                ? '201 CREATED'
                : (status === 409 ? '409 CONFLICT' : (status === 422 ? '422 REJECTED' : (status === 429 ? '429 LIMITED' : `${status} OK`)));

            const tags = [];
            if (d.meta?.duration_ms !== undefined) tags.push(`${d.meta.duration_ms} ms`);
            if (d.sqlstate) tags.push(`SQLSTATE ${d.sqlstate}`);
            if (d.constraint_name) tags.push(d.constraint_name);
            if (d.data?.booking?.booking_code) tags.push(d.data.booking.booking_code);

            return `
                <article class="stamp-card">
                    <div class="stamp-left">
                        <span class="stamp-req">${escapeHtml(item.label || 'SERVER')}</span>
                        <div class="ink-stamp ${stampClass}">${escapeHtml(stampText)}</div>
                    </div>
                    <div class="stamp-right">
                        <p>${escapeHtml(d.message || '-')}</p>
                        <div class="stamp-tags">
                            ${tags.map((tagItem) => `<span>${escapeHtml(tagItem)}</span>`).join('')}
                        </div>
                    </div>
                </article>
            `;
        }).join('');

        dom.inspectorBody.innerHTML = `<div class="stamp-columns ${isDual ? 'stamp-columns--dual' : ''}">${cards}</div>`;
        dom.inspectorRawJson.textContent = JSON.stringify(rawPayload, null, 2);
        dom.btnToggleJson.hidden = false;
    }

    /* ======================================================================
       Actions
       ====================================================================== */
    function setBusy(busy) {
        appState.busy = busy;
        dom.btnResetDemo.disabled = busy;
        renderForm();
        renderMobileDock();
    }

    async function switchDate(dateStr) {
        if (appState.busy || dateStr === appState.schedule.active_date) return;
        setBusy(true);
        try {
            const { ok, status, data } = await requestJson(`${endpoints.state}?date=${encodeURIComponent(dateStr)}`);
            if (ok && data?.data?.state) {
                appState.schedule = data.data.state;
                ensureValidSelection(true);
                renderAll();
                appendLogs(data.meta?.trace || []);
            } else if (status === 429) {
                showAlert('warning', 'HTTP 429', data.message || t('alert_too_many'));
            }
        } catch {
            showAlert('conflict', 'ERROR', t('alert_load_failed'));
        } finally {
            setBusy(false);
        }
    }

    async function submitSingleBooking() {
        if (appState.busy) return;
        const barber = getActiveBarber();
        const service = getActiveService();
        const slotObj = getSelectedSlotObj();
        const customerName = dom.customerNameInput.value.trim() || appState.schedule.default_customer_name || 'Guest HR';
        if (!barber || !service || !slotObj) return;
        dom.customerNameInput.value = customerName;

        setBusy(true);
        try {
            const payload = {
                barber_id: barber.id,
                service_id: service.id,
                customer_name: customerName,
                booking_date: appState.schedule.active_date,
                time_slot: slotObj.time_slot,
            };

            const { status, data } = await requestJson(endpoints.store, {
                method: 'POST',
                body: payload,
            });

            if (data?.data?.state) appState.schedule = data.data.state;

            renderInspectorStamps(
                [{ label: t('label_booking'), status, data }],
                { request: payload, http_status: status, response: stripStateForJson(data) }
            );
            appendLogs(data.meta?.trace || []);

            if (status === 201 && data.success) {
                renderAll({ barberId: barber.id, timeSlot: slotObj.time_slot, type: 'booked' });
                showAlert('success', '201 CREATED', t('alert_booking_locked', {
                    barber: barber.short_name,
                    slot: slotObj.time_slot,
                    customer: customerName,
                }));
            } else if (status === 409) {
                renderAll({ barberId: barber.id, timeSlot: slotObj.time_slot, type: 'conflict' });
                showAlert('conflict', '409 CONFLICT', data.message || t('alert_slot_taken'));
            } else {
                renderAll();
                showAlert('warning', `HTTP ${status}`, data.message || t('alert_rejected'));
            }
        } catch {
            showAlert('conflict', 'ERROR', t('alert_server_unreachable'));
        } finally {
            setBusy(false);
        }
    }

    async function simulateDoubleBooking(overrideBarberId = null, overrideSlot = null) {
        if (appState.busy) return;
        if (overrideBarberId !== null) appState.selectedBarberId = overrideBarberId;
        if (overrideSlot !== null) appState.selectedSlot = overrideSlot;

        const barber = getActiveBarber();
        const service = getActiveService();
        const slotObj = getSelectedSlotObj();
        if (!barber || !service || !slotObj) return;

        const baseName = dom.customerNameInput.value.trim() || 'Guest HR';

        const payloadA = {
            barber_id: barber.id,
            service_id: service.id,
            customer_name: `${baseName} (#1)`,
            booking_date: appState.schedule.active_date,
            time_slot: slotObj.time_slot,
            request_tag: 'REQ-1',
        };

        const payloadB = {
            barber_id: barber.id,
            service_id: service.id,
            customer_name: t('parallel_customer_b'),
            booking_date: appState.schedule.active_date,
            time_slot: slotObj.time_slot,
            request_tag: 'REQ-2',
        };

        setBusy(true);
        appendLogs([
            {
                step: '2 PARALLEL REQUESTS',
                status: 'info',
                detail: t('parallel_log_detail', {
                    barber: barber.short_name,
                    date: appState.schedule.active_date,
                    slot: slotObj.time_slot,
                }),
            },
        ]);

        try {
            const [resA, resB] = await Promise.all([
                requestJson(endpoints.store, { method: 'POST', body: payloadA }),
                requestJson(endpoints.store, { method: 'POST', body: payloadB }),
            ]);

            const latestState = resB.data?.data?.state || resA.data?.data?.state;
            if (latestState) appState.schedule = latestState;

            appendLogs([...(resA.data?.meta?.trace || []), ...(resB.data?.meta?.trace || [])]);

            renderInspectorStamps(
                [
                    { label: t('label_request_1'), status: resA.status, data: resA.data },
                    { label: t('label_request_2'), status: resB.status, data: resB.data },
                ],
                {
                    request_1: { http_status: resA.status, response: stripStateForJson(resA.data) },
                    request_2: { http_status: resB.status, response: stripStateForJson(resB.data) },
                }
            );

            renderAll({ barberId: barber.id, timeSlot: slotObj.time_slot, type: 'conflict' });

            const statuses = [resA.status, resB.status];
            if (statuses.includes(201) && statuses.includes(409)) {
                showAlert('conflict', '201 vs 409', t('alert_race_201_409'));
            } else if (statuses.every((c) => c === 409)) {
                showAlert('conflict', '409 CONFLICT', t('alert_race_409_both', {
                    barber: barber.short_name,
                    slot: slotObj.time_slot,
                }));
            } else {
                showAlert('warning', `HTTP ${resA.status} / ${resB.status}`, resA.data?.message || t('alert_check_response'));
            }

            dom.apiInspector.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        } catch {
            showAlert('conflict', 'ERROR', t('alert_simulation_failed'));
        } finally {
            setBusy(false);
        }
    }

    async function testPastTimeSlot() {
        if (appState.busy) return;
        const barber = getActiveBarber();
        const service = getActiveService();
        const pastTarget = appState.schedule.past_test_target;
        if (!barber || !service || !pastTarget) return;

        setBusy(true);
        try {
            const payload = {
                barber_id: barber.id,
                service_id: service.id,
                customer_name: dom.customerNameInput.value.trim() || 'Guest HR',
                booking_date: pastTarget.booking_date,
                time_slot: pastTarget.time_slot,
                request_tag: 'PAST-TEST',
            };

            const { status, data } = await requestJson(endpoints.store, {
                method: 'POST',
                body: payload,
            });

            renderInspectorStamps(
                [{ label: t('label_past_test'), status, data }],
                { request: payload, http_status: status, response: stripStateForJson(data) }
            );
            appendLogs(data.meta?.trace || []);
            showAlert('warning', `HTTP ${status}`, data.message || t('alert_past_rejected'));
            dom.apiInspector.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        } catch {
            showAlert('conflict', 'ERROR', t('alert_past_failed'));
        } finally {
            setBusy(false);
        }
    }

    async function cancelBookingById(bookingId) {
        if (appState.busy) return;
        setBusy(true);
        try {
            const { status, data } = await requestJson(`${endpoints.cancelBase}/${bookingId}`, {
                method: 'DELETE',
                body: { date: appState.schedule.active_date },
            });

            if (data?.data?.state) appState.schedule = data.data.state;
            renderAll();
            appendLogs(data.meta?.trace || []);
            renderInspectorStamps(
                [{ label: t('label_cancel'), status, data }],
                { http_status: status, response: stripStateForJson(data) }
            );
            showAlert('success', t('alert_cancel_tag'), data.message || t('alert_cancel_fallback'));
        } catch {
            showAlert('conflict', 'ERROR', t('alert_cancel_failed'));
        } finally {
            setBusy(false);
        }
    }

    async function resetDemo() {
        if (appState.busy) return;
        setBusy(true);
        try {
            const { ok, status, data } = await requestJson(endpoints.reset, {
                method: 'POST',
                body: {},
            });

            if (ok && data?.data?.state) {
                appState.schedule = data.data.state;
                appState.selectedBarberId = appState.schedule.barbers[0]?.id ?? null;
                appState.selectedServiceId = appState.schedule.services[0]?.id ?? null;
                appState.selectedSlot = '14:00';
                dom.customerNameInput.value = appState.schedule.default_customer_name || 'Guest HR';

                renderAll();
                appendLogs(data.meta?.trace || []);
                renderInspectorStamps(
                    [{ label: t('label_reset'), status, data }],
                    { http_status: status, response: stripStateForJson(data) }
                );
                showAlert('success', t('alert_reset_tag'), t('alert_reset_msg'));
            } else if (status === 429) {
                appendLogs(data.meta?.trace || []);
                showAlert('warning', 'COOLDOWN 429', data.message || t('alert_wait_seconds'));
            }
        } catch {
            showAlert('conflict', 'ERROR', t('alert_reset_failed'));
        } finally {
            setBusy(false);
        }
    }

    /* ======================================================================
       Event Wiring
       ====================================================================== */
    dom.btnResetDemo.addEventListener('click', resetDemo);
    dom.btnCloseTip.addEventListener('click', () => { dom.quickTip.hidden = true; });
    dom.btnCloseAlert.addEventListener('click', () => { dom.ledgerAlert.hidden = true; });

    dom.dateSwitcher.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-date]');
        if (btn) switchDate(btn.dataset.date);
    });

    dom.btnViewMatrix.addEventListener('click', () => {
        appState.viewMode = 'matrix';
        renderSchedule();
    });

    dom.btnViewSingle.addEventListener('click', () => {
        appState.viewMode = 'single';
        renderSchedule();
    });

    dom.mobileChairStrip.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-barber-id]');
        if (!btn) return;
        appState.selectedBarberId = Number(btn.dataset.barberId);
        renderAll();
    });

    function handleScheduleClick(e) {
        const cancelBtn = e.target.closest('[data-action="cancel-booking"]');
        if (cancelBtn) {
            e.stopPropagation();
            cancelBookingById(Number(cancelBtn.dataset.bookingId));
            return;
        }

        const raceBtn = e.target.closest('[data-action="race-slot"]');
        if (raceBtn) {
            e.stopPropagation();
            simulateDoubleBooking(Number(raceBtn.dataset.barberId), raceBtn.dataset.slot);
            return;
        }

        const slotEl = e.target.closest('[data-select-slot]');
        if (!slotEl) return;
        appState.selectedBarberId = Number(slotEl.dataset.selectBarber);
        appState.selectedSlot = slotEl.dataset.selectSlot;
        renderAll();
    }

    dom.allChairsMatrix.addEventListener('click', handleScheduleClick);
    dom.singleChairRows.addEventListener('click', handleScheduleClick);

    dom.barberSelect.addEventListener('change', () => {
        appState.selectedBarberId = Number(dom.barberSelect.value);
        renderAll();
    });

    dom.slotSelect.addEventListener('change', () => {
        appState.selectedSlot = dom.slotSelect.value;
        renderAll();
    });

    dom.serviceSelect.addEventListener('change', () => {
        appState.selectedServiceId = Number(dom.serviceSelect.value);
        renderForm();
    });

    dom.bookingForm.addEventListener('submit', (e) => {
        e.preventDefault();
        submitSingleBooking();
    });

    dom.btnSimulateDouble.addEventListener('click', () => simulateDoubleBooking());
    dom.btnTestPastSlot.addEventListener('click', testPastTimeSlot);
    dom.btnMobileBook.addEventListener('click', submitSingleBooking);
    dom.btnMobileRace.addEventListener('click', () => simulateDoubleBooking());

    dom.btnToggleJson.addEventListener('click', () => {
        const willOpen = dom.inspectorRawJson.hidden;
        dom.inspectorRawJson.hidden = !willOpen;
        dom.jsonToggleLabel.textContent = willOpen ? t('hide_json') : t('view_json');
        dom.btnToggleJson.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    });

    dom.btnToggleProof.addEventListener('click', () => setProofOpen(dom.proofDrawer.hidden));
    dom.btnCloseProof.addEventListener('click', () => setProofOpen(false));
    dom.btnClearLogs.addEventListener('click', () => {
        appState.logs = [];
        renderProofLogs();
    });

    /* ======================================================================
       Boot
       ====================================================================== */
    ensureValidSelection(false);
    renderAll();

    if (bootstrap.seedMeta?.trace?.length) {
        appendLogs(bootstrap.seedMeta.trace);
    } else {
        appendLogs([
            {
                step: 'SANDBOX READY',
                status: 'ok',
                detail: t('boot_sandbox_ready', { token: appState.schedule.sandbox_token }),
            },
        ]);
    }
})();
