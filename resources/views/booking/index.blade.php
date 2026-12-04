<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('booking.meta.title') }}</title>
    <meta name="description" content="{{ __('booking.meta.description') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400..700;1,9..40,400..600&family=Fraunces:ital,opsz,wght@0,9..144,500..700;1,9..144,500&family=IBM+Plex+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/booking.css') }}?v=4">
</head>
<body>
    <div class="folio-app">
        {{-- ================================================================
             LEFT GREEN CONSOLE (Brand + Simple Booking Form + Test Buttons)
             ================================================================ --}}
        <aside class="enamel-spine" aria-label="{{ __('booking.aria.booking_form') }}">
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

                <button type="button" id="btnResetDemo" class="btn-reset" title="{{ __('booking.header.reset_title') }}">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" aria-hidden="true">
                        <path d="M3 12a9 9 0 1 0 3-6.7L3 8"/>
                        <path d="M3 3v5h5"/>
                    </svg>
                    <span>{{ __('booking.header.reset') }}</span>
                </button>
            </div>

            {{-- Selected Slot Highlight --}}
            <div class="selected-banner">
                <div class="selected-banner__top">
                    <span id="targetChairBadge" class="chair-badge">CHAIR 01</span>
                    <span id="targetStatusBadge" class="status-badge status-badge--available">{{ __('booking.legend.available') }}</span>
                </div>
                <div class="selected-banner__main">
                    <strong id="targetSummaryMain">Andi &middot; 14:00</strong>
                    <span id="targetSummaryDate">{{ __('booking.dates.tomorrow') }}</span>
                </div>
            </div>

            {{-- Clean Form with Unmistakable Inputs & Buttons --}}
            <form id="bookingForm" class="spine-form" novalidate>
                <div class="field">
                    <label for="customerNameInput">{{ __('booking.form.customer_name') }}</label>
                    <input
                        type="text"
                        id="customerNameInput"
                        name="customer_name"
                        value="{{ $initialState['default_customer_name'] }}"
                        maxlength="60"
                        autocomplete="off"
                        required
                        placeholder="{{ __('booking.form.customer_placeholder') }}"
                    >
                </div>

                <div class="field-row">
                    <div class="field">
                        <label for="barberSelect">{{ __('booking.form.barber') }}</label>
                        <select id="barberSelect" name="barber_id"></select>
                    </div>
                    <div class="field">
                        <label for="slotSelect">{{ __('booking.form.time') }}</label>
                        <select id="slotSelect" name="time_slot"></select>
                    </div>
                </div>

                <div class="field">
                    <label for="serviceSelect">{{ __('booking.form.service') }}</label>
                    <select id="serviceSelect" name="service_id"></select>
                </div>

                <div class="action-stack">
                    <button type="submit" id="btnSubmitBooking" class="btn btn--primary">
                        <span id="btnSubmitLabel">{{ __('booking.form.book_slot_default') }}</span>
                    </button>

                    <button type="button" id="btnSimulateDouble" class="btn btn--conflict">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" aria-hidden="true">
                            <path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/>
                        </svg>
                        <span id="btnSimulateLabel">{{ __('booking.form.simulate_double_default') }}</span>
                    </button>

                    <button type="button" id="btnTestPastSlot" class="btn btn--ghost">
                        <span>{{ __('booking.form.test_past_slot') }}</span>
                        <code id="pastTargetLabel">10:00</code>
                    </button>
                </div>
            </form>

            <div class="spine-db-note" title="{{ __('booking.header.db_guard_title') }}">
                <span>{{ __('booking.header.db_guard_label') }}</span>
                <code>bookings_barber_date_slot_unique</code>
            </div>
        </aside>

        {{-- ================================================================
             RIGHT PARCHMENT FOLIO (Simple Header + Hairline Schedule + Stamp)
             ================================================================ --}}
        <main class="parchment-folio" aria-label="{{ __('booking.aria.schedule_main') }}">
            {{-- Clean Top Bar --}}
            <header class="folio-top">
                <div class="folio-title-group">
                    <h2 id="folioDateHeading">{{ __('booking.header.schedule_heading') }}</h2>
                    <span class="server-time-pill">
                        {{ __('booking.header.server_label') }} <code id="serverClock">{{ $initialState['server_time'] }} {{ $initialState['timezone_label'] }}</code>
                    </span>
                </div>

                <div class="folio-controls">
                    <div class="seg-group" id="dateSwitcher" role="tablist" aria-label="{{ __('booking.aria.date_switcher') }}">
                        {{-- Populated by JS --}}
                    </div>

                    <div class="seg-group seg-group--compact" role="group" aria-label="{{ __('booking.aria.schedule_view') }}">
                        <button type="button" id="btnViewMatrix" class="seg-btn is-active" data-view="matrix">{{ __('booking.header.view_matrix') }}</button>
                        <button type="button" id="btnViewSingle" class="seg-btn" data-view="single">{{ __('booking.header.view_single') }}</button>
                    </div>

                    <nav class="seg-group seg-group--compact lang-switcher" aria-label="{{ __('booking.aria.language_switcher') }}">
                        <a href="{{ route('locale.switch', ['locale' => 'id']) }}" class="seg-btn {{ app()->getLocale() === 'id' ? 'is-active' : '' }}" hreflang="id" aria-current="{{ app()->getLocale() === 'id' ? 'true' : 'false' }}">ID</a>
                        <a href="{{ route('locale.switch', ['locale' => 'en']) }}" class="seg-btn {{ app()->getLocale() === 'en' ? 'is-active' : '' }}" hreflang="en" aria-current="{{ app()->getLocale() === 'en' ? 'true' : 'false' }}">EN</a>
                    </nav>
                </div>
            </header>

            {{-- Compact 1-Line Quick Tip (Dismissible) --}}
            <div id="quickTip" class="quick-tip">
                <span class="quick-tip__badge">{{ __('booking.tip.badge') }}</span>
                <span class="quick-tip__text">
                    {!! __('booking.tip.body_html') !!}
                    <span id="shiftedDateNote" class="shifted-tag" hidden>{{ __('booking.tip.shifted_note') }}</span>
                </span>
                <button type="button" id="btnCloseTip" class="quick-tip__close" aria-label="{{ __('booking.aria.dismiss_guide') }}">&times;</button>
            </div>

            {{-- Inline Feedback Alert --}}
            <div id="ledgerAlert" class="folio-alert" role="status" aria-live="polite" hidden>
                <span id="ledgerAlertTag" class="folio-alert__tag">STATUS</span>
                <p id="ledgerAlertMsg" class="folio-alert__msg"></p>
                <button type="button" id="btnCloseAlert" class="folio-alert__close" aria-label="{{ __('booking.aria.close') }}">&times;</button>
            </div>

            {{-- Mobile Barber Selector (< 1024px) --}}
            <div class="mobile-barber-bar" id="mobileChairStrip" role="tablist" aria-label="{{ __('booking.aria.select_barber') }}">
                {{-- Populated by JS --}}
            </div>

            {{-- THE HAIRLINE SCHEDULE TABLE (Clean, Scannable, Clear Buttons) --}}
            <section class="schedule-section" aria-label="{{ __('booking.aria.schedule_table') }}">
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
                        <span><i class="swatch swatch--available"></i>{{ __('booking.legend.available') }}</span>
                        <span><i class="swatch swatch--selected"></i>{{ __('booking.legend.selected') }}</span>
                        <span><i class="swatch swatch--booked"></i>{{ __('booking.legend.booked') }}</span>
                        <span><i class="swatch swatch--past"></i>{{ __('booking.legend.past') }}</span>
                    </div>
                    <div id="summaryStrip" class="summary-count"></div>
                </div>
            </section>

            {{-- STEMPEL STATUS HTTP (Clean & Punchy API Inspector) --}}
            <section class="stamp-section" id="apiInspector" aria-label="{{ __('booking.aria.api_inspector') }}">
                <div class="stamp-section__head">
                    <h3>{{ __('booking.inspector.title') }}</h3>
                    <div class="stamp-section__right">
                        <span id="inspectorStatePill" class="http-pill">{{ __('booking.inspector.ready') }}</span>
                        <button type="button" id="btnToggleJson" class="btn-mini-outline" aria-expanded="false" hidden>
                            <span id="jsonToggleLabel">{{ __('booking.inspector.view_json') }}</span>
                        </button>
                    </div>
                </div>

                <div id="inspectorBody" class="stamp-body">
                    <p class="stamp-placeholder">
                        {!! __('booking.inspector.placeholder_html') !!}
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
            <strong id="mobileDockSlot">{{ __('booking.mobile.default_slot') }}</strong>
        </div>
        <div class="mobile-dock__btns">
            <button type="button" id="btnMobileBook" class="btn-dock btn-dock--primary">{{ __('booking.mobile.book') }}</button>
            <button type="button" id="btnMobileRace" class="btn-dock btn-dock--conflict">{{ __('booking.mobile.test_409') }}</button>
        </div>
    </div>

    {{-- Corner System Log / Proof Indicator --}}
    <div class="proof-panel" id="proofPanel">
        <button type="button" id="btnToggleProof" class="proof-btn" aria-expanded="false" aria-controls="proofDrawer">
            <i class="live-dot" aria-hidden="true"></i>
            <span>{{ __('booking.log.button') }}</span>
            <span class="proof-btn__count" id="proofLogCount">0</span>
        </button>

        <div id="proofDrawer" class="proof-drawer" hidden>
            <div class="proof-drawer__head">
                <strong>{{ __('booking.log.title') }}</strong>
                <div class="proof-drawer__btns">
                    <button type="button" id="btnClearLogs" class="proof-mini-btn">{{ __('booking.log.clear') }}</button>
                    <button type="button" id="btnCloseProof" class="proof-mini-btn" aria-label="{{ __('booking.aria.close') }}">&times;</button>
                </div>
            </div>
            <div id="proofLogList" class="proof-log-list" role="log" aria-live="polite"></div>
        </div>
    </div>

    <script>
        window.__I18N__ = @json(__('booking.js'));
        window.__BOOKING_BOOTSTRAP__ = {
            locale: @json(app()->getLocale()),
            state: @json($initialState),
            seedMeta: @json($initialSeedMeta),
            endpoints: @json($endpoints),
        };
    </script>
    <script src="{{ asset('js/booking.js') }}?v=4" defer></script>
</body>
</html>
