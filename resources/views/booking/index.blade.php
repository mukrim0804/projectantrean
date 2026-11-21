<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Karta &amp; Co. Barbershop — Booking Antrean Anti-Double-Booking</title>
    <meta name="description" content="Demo Sistem Booking Antrean Barbershop berbasis Laravel 13 dengan Zero-Auth Sandbox, Composite Unique Index (barber_id, booking_date, time_slot), dan Simulasi Double Booking HTTP 409 Conflict.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400..700;1,9..40,400..600&family=Fraunces:ital,opsz,wght@0,9..144,500..700;1,9..144,500&family=IBM+Plex+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/booking.css') }}?v=3">
</head>
<body>
    <div class="folio-app">
        {{-- ================================================================
             LEFT GREEN CONSOLE (Brand + Simple Booking Form + Test Buttons)
             ================================================================ --}}
        <aside class="enamel-spine" aria-label="Form Booking">
            <div class="spine-header">
                <div class="brand-row">
                    <div class="brand-mark" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="square">
                            <path d="M6 4l12 16M18 4L6 20"/>
                            <circle cx="6.5" cy="18.5" r="2"/>
                            <circle cx="17.5" cy="18.5" r="2"/>
                        </svg>
                    </div>
                    <div class="brand-text">
                        <h1>Karta &amp; Co. Barbershop</h1>
                        <span class="sandbox-chip">
                            <i class="live-dot" aria-hidden="true"></i>
                            <code id="sandboxTokenCode">{{ $initialState['sandbox_token'] }}</code>
                        </span>
                    </div>
                </div>

                <button type="button" id="btnResetDemo" class="btn-reset" title="Kembalikan jadwal ke data awal">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" aria-hidden="true">
                        <path d="M3 12a9 9 0 1 0 3-6.7L3 8"/>
                        <path d="M3 3v5h5"/>
                    </svg>
                    <span>Reset</span>
                </button>
            </div>

            {{-- Selected Slot Highlight --}}
            <div class="selected-banner">
                <div class="selected-banner__top">
                    <span id="targetChairBadge" class="chair-badge">CHAIR 01</span>
                    <span id="targetStatusBadge" class="status-badge status-badge--available">Tersedia</span>
                </div>
                <div class="selected-banner__main">
                    <strong id="targetSummaryMain">Andi &middot; 14:00</strong>
                    <span id="targetSummaryDate">Besok</span>
                </div>
            </div>

            {{-- Clean Form with Unmistakable Inputs & Buttons --}}
            <form id="bookingForm" class="spine-form" novalidate>
                <div class="field">
                    <label for="customerNameInput">Nama Pelanggan</label>
                    <input
                        type="text"
                        id="customerNameInput"
                        name="customer_name"
                        value="{{ $initialState['default_customer_name'] }}"
                        maxlength="60"
                        autocomplete="off"
                        required
                        placeholder="Nama pelanggan..."
                    >
                </div>

                <div class="field-row">
                    <div class="field">
                        <label for="barberSelect">Kapster</label>
                        <select id="barberSelect" name="barber_id"></select>
                    </div>
                    <div class="field">
                        <label for="slotSelect">Jam</label>
                        <select id="slotSelect" name="time_slot"></select>
                    </div>
                </div>

                <div class="field">
                    <label for="serviceSelect">Layanan</label>
                    <select id="serviceSelect" name="service_id"></select>
                </div>

                <div class="action-stack">
                    <button type="submit" id="btnSubmitBooking" class="btn btn--primary">
                        <span id="btnSubmitLabel">Booking Jam 14:00</span>
                    </button>

                    <button type="button" id="btnSimulateDouble" class="btn btn--conflict">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" aria-hidden="true">
                            <path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/>
                        </svg>
                        <span id="btnSimulateLabel">Uji Double Booking (2 Req)</span>
                    </button>

                    <button type="button" id="btnTestPastSlot" class="btn btn--ghost">
                        <span>Uji Jam Lewat (422)</span>
                        <code id="pastTargetLabel">10:00</code>
                    </button>
                </div>
            </form>

            <div class="spine-db-note" title="Composite Unique Index aktif di database">
                <span>DB Guard:</span>
                <code>bookings_barber_date_slot_unique</code>
            </div>
        </aside>

        {{-- ================================================================
             RIGHT PARCHMENT FOLIO (Simple Header + Hairline Schedule + Stamp)
             ================================================================ --}}
        <main class="parchment-folio" aria-label="Jadwal Barbershop">
            {{-- Clean Top Bar --}}
            <header class="folio-top">
                <div class="folio-title-group">
                    <h2 id="folioDateHeading">Jadwal Operasional</h2>
                    <span class="server-time-pill">
                        Server <code id="serverClock">{{ $initialState['server_time'] }} {{ $initialState['timezone_label'] }}</code>
                    </span>
                </div>

                <div class="folio-controls">
                    <div class="seg-group" id="dateSwitcher" role="tablist" aria-label="Pilih tanggal">
                        {{-- Populated by JS --}}
                    </div>

                    <div class="seg-group seg-group--compact" role="group" aria-label="Tampilan jadwal">
                        <button type="button" id="btnViewMatrix" class="seg-btn is-active" data-view="matrix">3 Kursi</button>
                        <button type="button" id="btnViewSingle" class="seg-btn" data-view="single">1 Kursi</button>
                    </div>
                </div>
            </header>

            {{-- Compact 1-Line Quick Tip (Dismissible) --}}
            <div id="quickTip" class="quick-tip">
                <span class="quick-tip__badge">UJI 40 DETIK</span>
                <span class="quick-tip__text">
                    Pilih <strong>Andi 14:00</strong> &rarr; klik <strong>Booking</strong> &rarr; klik <strong>Uji Double Booking</strong> untuk melihat <code>409 Conflict</code>.
                    <span id="shiftedDateNote" class="shifted-tag" hidden>(Otomatis di tab Besok agar 14:00 tersedia)</span>
                </span>
                <button type="button" id="btnCloseTip" class="quick-tip__close" aria-label="Tutup panduan">&times;</button>
            </div>

            {{-- Inline Feedback Alert --}}
            <div id="ledgerAlert" class="folio-alert" role="status" aria-live="polite" hidden>
                <span id="ledgerAlertTag" class="folio-alert__tag">STATUS</span>
                <p id="ledgerAlertMsg" class="folio-alert__msg"></p>
                <button type="button" id="btnCloseAlert" class="folio-alert__close" aria-label="Tutup">&times;</button>
            </div>

            {{-- Mobile Barber Selector (< 1024px) --}}
            <div class="mobile-barber-bar" id="mobileChairStrip" role="tablist" aria-label="Pilih kapster">
                {{-- Populated by JS --}}
            </div>

            {{-- THE HAIRLINE SCHEDULE TABLE (Clean, Scannable, Clear Buttons) --}}
            <section class="schedule-section" aria-label="Tabel Jadwal 10:00 sampai 17:00">
                {{-- Desktop 3-Chair Matrix --}}
                <div id="allChairsMatrixWrap" class="matrix-wrap">
                    <table class="station-table" id="allChairsMatrix">
                        {{-- Populated by JS --}}
                    </table>
                </div>

                {{-- Single-Chair Focused Rows (Default on Mobile) --}}
                <div id="singleChairWrap" class="single-ledger-wrap" hidden>
                    <div class="single-ledger-head">
                        <strong id="singleChairName">Andi Pratama</strong>
                        <span id="singleChairCode" class="chair-tag-light">CHAIR 01</span>
                    </div>
                    <div id="singleChairRows" class="ruled-rows">
                        {{-- Populated by JS --}}
                    </div>
                </div>

                <div class="schedule-footer">
                    <div class="legend-row">
                        <span><i class="swatch swatch--available"></i>Tersedia</span>
                        <span><i class="swatch swatch--selected"></i>Dipilih</span>
                        <span><i class="swatch swatch--booked"></i>Terisi</span>
                        <span><i class="swatch swatch--past"></i>Lewat</span>
                    </div>
                    <div id="summaryStrip" class="summary-count"></div>
                </div>
            </section>

            {{-- STEMPEL STATUS HTTP (Clean & Punchy API Inspector) --}}
            <section class="stamp-section" id="apiInspector" aria-label="Respon HTTP Server">
                <div class="stamp-section__head">
                    <h3>Respon Server (HTTP)</h3>
                    <div class="stamp-section__right">
                        <span id="inspectorStatePill" class="http-pill">SIAP</span>
                        <button type="button" id="btnToggleJson" class="btn-mini-outline" aria-expanded="false" hidden>
                            <span id="jsonToggleLabel">Lihat JSON</span>
                        </button>
                    </div>
                </div>

                <div id="inspectorBody" class="stamp-body">
                    <p class="stamp-placeholder">
                        Klik <strong>Booking</strong> untuk melihat stempel <code>201 CREATED</code>, atau klik <strong>Uji Double Booking</strong> untuk melihat penolakan database <code>409 CONFLICT</code>.
                    </p>
                </div>

                <pre id="inspectorRawJson" class="raw-json" hidden></pre>
            </section>
        </main>
    </div>

    {{-- Mobile Sticky Bottom Bar (< 1024px) --}}
    <div class="mobile-dock" id="mobileDock">
        <div class="mobile-dock__info">
            <span id="mobileDockChair">Andi</span>
            <strong id="mobileDockSlot">14:00 &middot; Tersedia</strong>
        </div>
        <div class="mobile-dock__btns">
            <button type="button" id="btnMobileBook" class="btn-dock btn-dock--primary">Booking</button>
            <button type="button" id="btnMobileRace" class="btn-dock btn-dock--conflict">Uji 409</button>
        </div>
    </div>

    {{-- Corner System Log / Proof Indicator --}}
    <div class="proof-panel" id="proofPanel">
        <button type="button" id="btnToggleProof" class="proof-btn" aria-expanded="false" aria-controls="proofDrawer">
            <i class="live-dot" aria-hidden="true"></i>
            <span>System Log</span>
            <span class="proof-btn__count" id="proofLogCount">0</span>
        </button>

        <div id="proofDrawer" class="proof-drawer" hidden>
            <div class="proof-drawer__head">
                <strong>System Log (Backend)</strong>
                <div class="proof-drawer__btns">
                    <button type="button" id="btnClearLogs" class="proof-mini-btn">Hapus</button>
                    <button type="button" id="btnCloseProof" class="proof-mini-btn" aria-label="Tutup">&times;</button>
                </div>
            </div>
            <div id="proofLogList" class="proof-log-list" role="log" aria-live="polite"></div>
        </div>
    </div>

    <script>
        window.__BOOKING_BOOTSTRAP__ = {
            state: @json($initialState),
            seedMeta: @json($initialSeedMeta),
            endpoints: @json($endpoints),
        };
    </script>
    <script src="{{ asset('js/booking.js') }}?v=3" defer></script>
</body>
</html>
