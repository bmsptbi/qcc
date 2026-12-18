@extends('layouts.app')

@section('title', 'Matriks Penilaian Juri vs Circle')

@section('content')
@php
    $isJudgeUnlocked = (bool) session('admin_unlocked_judges', false);
@endphp
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6 pb-12 space-y-6">

    <!-- Header & Filters -->
    <div class="bg-white rounded-3xl p-5 sm:p-6 border border-slate-200/90 shadow-xs space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 border-b border-slate-100 pb-4">
            <div>
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 text-[11px] font-extrabold uppercase tracking-wider mb-2">
                    <span class="w-2 h-2 rounded-full bg-indigo-600"></span>
                    <span>Analisa Konsistensi Dewan Juri ({{ $activeYear === 'all' ? 'Semua Tahun' : 'Tahun ' . $activeYear }})</span>
                </div>
                <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight">
                    Matriks Penilaian Juri vs Circle QCC
                </h1>
                <p class="text-xs sm:text-sm text-slate-500 mt-0.5">
                    Perbandingan skor <strong>Nilai Tertimbang</strong> dan <strong>Nilai Adjustment</strong> (batas deviasi {{ rtrim(rtrim(number_format($maxDeviationSetting, 2), '0'), '.') }}%) dengan baris daftar juri dan kolom circle peserta.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2 print:hidden">
                @if(Auth::check() && Auth::user()->isAdmin())
                    <button type="button" onclick="handleToggleJudgeNames()" id="btn_toggle_judge_names"
                        class="px-3.5 py-2 rounded-xl {{ $isJudgeUnlocked ? 'bg-amber-100 hover:bg-amber-200 text-amber-900 border-amber-300' : 'bg-white hover:bg-slate-100 text-slate-700 border-slate-200' }} border font-bold text-xs transition inline-flex items-center gap-1.5 shadow-2xs">
                        <svg class="w-4 h-4 {{ $isJudgeUnlocked ? 'text-amber-700' : 'text-slate-600' }}" id="icon_toggle_judge_names" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            @if($isJudgeUnlocked)
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                            @else
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                            @endif
                        </svg>
                        <span id="text_toggle_judge_names">{{ $isJudgeUnlocked ? 'Sembunyikan Nama Juri' : 'Buka Nama Juri' }}</span>
                    </button>
                @endif

                <button type="button" onclick="window.print()"
                    class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 font-bold text-xs transition inline-flex items-center gap-1.5 shadow-2xs">
                    <svg class="w-4 h-4 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                    </svg>
                    <span>Cetak PDF</span>
                </button>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 print:hidden">
            <!-- Dropdown Tahap Penilaian -->
            <div>
                <label for="jm_stage_select" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                    Tahap Penilaian
                </label>
                <select id="jm_stage_select" onchange="onStageOrModeChange()"
                    class="no-search w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-white text-xs sm:text-sm font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    @foreach($stageOptions as $stOpt)
                        <option value="{{ $stOpt->id }}" {{ (string) $selectedStageKey === (string) $stOpt->id ? 'selected' : '' }}>
                            {{ $stOpt->name }} (Bobot {{ number_format($stOpt->weight_percentage, 0) }}%)
                        </option>
                    @endforeach
                    <option value="all" {{ $selectedStageKey === 'all' ? 'selected' : '' }}>
                        Akumulasi Semua Tahap (Kontribusi Bobot)
                    </option>
                </select>
            </div>

            <!-- Dropdown Jenis Nilai: Tertimbang vs Adjustment -->
            <div>
                <label for="jm_mode_select" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                    Jenis Nilai Tabel &amp; Grafik
                </label>
                <select id="jm_mode_select" onchange="onStageOrModeChange()"
                    class="no-search w-full px-3 py-2 rounded-xl border border-indigo-200 bg-indigo-50/70 hover:bg-indigo-50 text-xs sm:text-sm font-extrabold text-indigo-900 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="raw" {{ $valueMode === 'raw' ? 'selected' : '' }}>Nilai Tertimbang (Skor Asli Juri)</option>
                    <option value="adjusted" {{ $valueMode === 'adjusted' ? 'selected' : '' }}>Nilai Adjustment (Kalibrasi Deviasi)</option>
                </select>
            </div>

            <!-- Filter Kategori Circle & Urutan -->
            <form method="GET" action="{{ route('qcc.judge-matrix') }}" id="jm_server_filter_form" class="contents">
                <input type="hidden" name="year" value="{{ $activeYear }}">
                <input type="hidden" name="stage_id" id="jm_hidden_stage_id" value="{{ $selectedStageKey }}">
                <input type="hidden" name="mode" id="jm_hidden_mode" value="{{ $valueMode }}">

                <div>
                    <label for="jm_category_select" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                        Kategori Circle
                    </label>
                    <select id="jm_category_select" name="category_id" onchange="this.form.submit()"
                        class="no-search w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-white text-xs sm:text-sm font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="">Semua Kategori Circle</option>
                        @foreach($circleCategories as $cc)
                            <option value="{{ $cc->id }}" {{ (int) $selectedCategoryId === (int) $cc->id ? 'selected' : '' }}>
                                {{ $cc->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="jm_sort_select" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                        Urutan Kolom Circle
                    </label>
                    <select id="jm_sort_select" name="sort" onchange="this.form.submit()"
                        class="no-search w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-white text-xs sm:text-sm font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="code" {{ $sort === 'code' ? 'selected' : '' }}>Kode Circle (A - Z)</option>
                        <option value="score_desc" {{ $sort === 'score_desc' ? 'selected' : '' }}>Nilai Akhir Tertinggi</option>
                    </select>
                </div>
            </form>
        </div>
    </div>

    <!-- Empty State -->
    <div id="jm_empty_state" class="hidden bg-white rounded-3xl p-10 border border-dashed border-slate-300 text-center space-y-2">
        <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto text-2xl">
            📊
        </div>
        <h2 class="text-base font-bold text-slate-800">Belum Ada Penilaian pada Tahap Ini</h2>
        <p class="text-xs text-slate-500 max-w-md mx-auto">
            Belum ditemukan skor juri untuk kombinasi periode, kategori circle, dan tahap penilaian yang dipilih.
        </p>
    </div>

    <!-- Line Chart Visualization -->
    <div id="jm_chart_card" class="bg-white rounded-3xl p-5 sm:p-6 border border-slate-200/90 shadow-xs space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-3.5">
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-base sm:text-lg font-extrabold text-slate-900 tracking-tight">
                        Visualisasi Line Chart Linearitas Juri
                    </h2>
                    <span id="jm_chart_stage_badge" class="px-2.5 py-0.5 rounded-lg bg-blue-100 text-blue-800 text-[11px] font-bold"></span>
                    <span id="jm_chart_mode_badge" class="px-2.5 py-0.5 rounded-lg bg-indigo-100 text-indigo-800 text-[11px] font-bold"></span>
                </div>
                <p class="text-xs text-slate-500 mt-0.5">
                    Setiap garis mewakili satu juri melintasi seluruh circle yang dinilai. Klik legenda nama juri untuk menampilkan/menyembunyikan garis.
                </p>
            </div>

            <div class="flex items-center gap-2 flex-shrink-0 print:hidden">
                <label class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer select-none text-xs font-semibold text-slate-700 hover:bg-slate-100 transition">
                    <input type="checkbox" id="jm_full_scale_toggle" onchange="renderJudgeMatrixChart()" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                    <span>Skala Penuh (0 - 100)</span>
                </label>
            </div>
        </div>

        <div id="jm_judge_pills" class="flex flex-wrap items-center gap-2 text-xs"></div>

        <div class="relative w-full h-[340px] sm:h-[400px] bg-slate-50/50 rounded-2xl border border-slate-200/80 p-3 sm:p-4">
            <canvas id="judgeMatrixLineChart"></canvas>
        </div>
    </div>

    <!-- Matrix Table: Rows = Judges, Columns = Circles -->
    <div id="jm_table_card" class="bg-white rounded-3xl p-5 sm:p-6 border border-slate-200/90 shadow-xs space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-3">
            <div>
                <h2 class="text-base sm:text-lg font-extrabold text-slate-900 tracking-tight">
                    Tabel Matriks Penilaian (Baris: Juri &times; Kolom: Circle QCC)
                </h2>
                <p class="text-xs text-slate-500 mt-0.5" id="jm_table_subtitle"></p>
            </div>

            <div class="flex items-center gap-3 text-[11px] font-semibold text-slate-500">
                <span class="inline-flex items-center gap-1.5">
                    <span class="w-3 h-3 rounded bg-amber-200 border border-amber-400 inline-block"></span>
                    <span>Dikalibrasi (Adjustment)</span>
                </span>
                <span id="jm_table_counts_badge" class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 font-bold"></span>
            </div>
        </div>

        <div class="overflow-x-auto print:overflow-visible border border-slate-200 rounded-2xl">
            <table class="w-full text-left text-xs border-collapse" id="jm_matrix_table">
                <thead id="jm_table_head"></thead>
                <tbody id="jm_table_body" class="divide-y divide-slate-100"></tbody>
                <tfoot id="jm_table_foot"></tfoot>
            </table>
        </div>
    </div>

    <!-- Ranked Circles Table: Rows = Judges, Values = Circle Name (Score) sorted DESC left-to-right -->
    <div id="jm_ranked_card" class="bg-white rounded-3xl p-5 sm:p-6 border border-slate-200/90 shadow-xs space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-3">
            <div>
                <h2 class="text-base sm:text-lg font-extrabold text-slate-900 tracking-tight">
                    Urutan Nilai Circle per Juri (Terbesar ke Terkecil)
                </h2>
                <p class="text-xs text-slate-500 mt-0.5" id="jm_ranked_subtitle"></p>
            </div>

            <span id="jm_ranked_counts_badge" class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 font-bold text-[11px] self-start sm:self-auto"></span>
        </div>

        <div class="overflow-x-auto print:overflow-visible border border-slate-200 rounded-2xl">
            <table class="w-full text-left text-xs border-collapse" id="jm_ranked_table">
                <thead id="jm_ranked_head"></thead>
                <tbody id="jm_ranked_body" class="divide-y divide-slate-100"></tbody>
            </table>
        </div>
    </div>

</div>

@if(Auth::check() && Auth::user()->isAdmin())
<!-- Modal Verifikasi Password Admin untuk Menampilkan Nama Juri -->
<div id="adminAuthModal" class="fixed inset-0 z-50 bg-slate-900/75 backdrop-blur-xs flex items-center justify-center p-4 hidden print:hidden">
    <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-100 space-y-4">
        <div class="flex items-start justify-between border-b border-slate-100 pb-3">
            <div class="flex items-center gap-2.5">
                <div class="w-10 h-10 rounded-2xl bg-amber-100 text-amber-700 flex items-center justify-center flex-shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                    </svg>
                </div>
                <div>
                    <h3 class="text-base font-extrabold text-slate-900 leading-tight">Verifikasi Administrator</h3>
                    <p class="text-[11px] text-slate-500 mt-0.5">Masukkan password Administrator untuk membuka identitas juri.</p>
                </div>
            </div>
            <button type="button" onclick="closeAdminAuthModal()" class="text-slate-400 hover:text-slate-600 font-bold text-xl leading-none">&times;</button>
        </div>

        <form onsubmit="submitAdminPasswordVerification(event)" class="space-y-4">
            <div>
                <label for="admin_verify_password" class="block text-xs font-bold text-slate-700 uppercase mb-1.5">
                    Password Administrator:
                </label>
                <input type="password" id="admin_verify_password" required autocomplete="current-password"
                    placeholder="Masukkan password akun Admin..."
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-amber-500 focus:border-amber-500">
                <p id="admin_verify_error" class="text-xs text-rose-600 font-bold mt-1.5 hidden"></p>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                <button type="button" onclick="closeAdminAuthModal()" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs transition">
                    Batal
                </button>
                <button type="submit" id="admin_verify_submit_btn" class="px-5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs shadow-sm transition inline-flex items-center gap-1.5">
                    <span id="admin_verify_btn_text">Buka Nama Juri</span>
                </button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
    const judgeMatrixPayloads = @json($stagePayloads);
    let currentStageKey = @json((string) $selectedStageKey);
    let currentValueMode = @json($valueMode);
    let isJudgeNamesRevealed = @json($isJudgeUnlocked);
    let jmLineChartInstance = null;

    const judgePalette = [
        '#2563eb', '#16a34a', '#f59e0b', '#dc2626',
        '#9333ea', '#0891b2', '#db2777', '#4f46e5',
        '#0d9488', '#ea580c', '#65a30d', '#0284c7',
    ];

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function getJudgeDisplayName(judge) {
        return isJudgeNamesRevealed ? judge.real_name : judge.anon_name;
    }

    function onStageOrModeChange() {
        const stageSelect = document.getElementById('jm_stage_select');
        const modeSelect = document.getElementById('jm_mode_select');
        if (stageSelect) currentStageKey = stageSelect.value;
        if (modeSelect) currentValueMode = modeSelect.value;

        const hiddenStage = document.getElementById('jm_hidden_stage_id');
        const hiddenMode = document.getElementById('jm_hidden_mode');
        if (hiddenStage) hiddenStage.value = currentStageKey;
        if (hiddenMode) hiddenMode.value = currentValueMode;

        try {
            const url = new URL(window.location.href);
            url.searchParams.set('stage_id', currentStageKey);
            url.searchParams.set('mode', currentValueMode);
            window.history.replaceState({}, '', url.toString());
        } catch (e) {}

        renderJudgeMatrixView();
    }

    function renderJudgeMatrixView() {
        const payload = judgeMatrixPayloads[currentStageKey];
        const emptyState = document.getElementById('jm_empty_state');
        const chartCard = document.getElementById('jm_chart_card');
        const tableCard = document.getElementById('jm_table_card');
        const rankedCard = document.getElementById('jm_ranked_card');

        if (!payload || !payload.circles || payload.circles.length === 0 || !payload.judges || payload.judges.length === 0) {
            if (emptyState) emptyState.classList.remove('hidden');
            if (chartCard) chartCard.classList.add('hidden');
            if (tableCard) tableCard.classList.add('hidden');
            if (rankedCard) rankedCard.classList.add('hidden');
            return;
        }

        if (emptyState) emptyState.classList.add('hidden');
        if (chartCard) chartCard.classList.remove('hidden');
        if (tableCard) tableCard.classList.remove('hidden');
        if (rankedCard) rankedCard.classList.remove('hidden');

        renderJudgeMatrixTable(payload);
        renderJudgeRankedTable(payload);
        renderJudgeMatrixChart(payload);
    }

    function renderJudgeMatrixTable(payload) {
        const thead = document.getElementById('jm_table_head');
        const tbody = document.getElementById('jm_table_body');
        const tfoot = document.getElementById('jm_table_foot');
        const subtitle = document.getElementById('jm_table_subtitle');
        const countsBadge = document.getElementById('jm_table_counts_badge');

        const isAdjustedMode = currentValueMode === 'adjusted';
        const modeTitle = isAdjustedMode ? 'Nilai Adjustment (Kalibrasi Deviasi)' : 'Nilai Tertimbang (Skor Asli Juri)';

        if (subtitle) {
            subtitle.textContent = `Menampilkan ${modeTitle} untuk ${payload.label}.`;
        }
        if (countsBadge) {
            countsBadge.textContent = `${payload.judges.length} Juri × ${payload.circles.length} Circle`;
        }

        // Build THEAD (Columns = Circles)
        let headHtml = '<tr class="bg-slate-100 border-b border-slate-200 text-slate-700 text-[11px] font-bold uppercase tracking-wider">';
        headHtml += '<th class="p-3 sticky left-0 print:static bg-slate-100 z-20 border-r border-slate-200 min-w-[180px] shadow-[2px_0_6px_-2px_rgba(15,23,42,0.08)] print:shadow-none">Dewan Juri</th>';

        payload.circles.forEach(c => {
            const adjPill = (isAdjustedMode && c.is_adjusted)
                ? `<span class="mt-0.5 inline-block px-1.5 py-0.2 rounded bg-emerald-100 text-emerald-800 border border-emerald-300 text-[9px] font-extrabold">${escapeHtml(c.adjustment_name || 'Adjusted')}</span>`
                : '';

            headHtml += `
                <th class="p-2.5 text-center border-r border-slate-200 min-w-[120px] align-top">
                    <a href="${escapeHtml(c.url)}" class="group block hover:text-blue-700 transition" title="${escapeHtml(c.name)} (${escapeHtml(c.department)})">
                        <span class="block text-[10px] font-mono text-blue-700 font-extrabold">${escapeHtml(c.code)}</span>
                        <span class="block text-xs font-extrabold text-slate-900 group-hover:text-blue-700 line-clamp-1">${escapeHtml(c.name)}</span>
                    </a>
                    ${adjPill}
                </th>
            `;
        });

        headHtml += '<th class="p-3 text-center bg-blue-100/70 text-blue-900 min-w-[100px]">Rata-rata Juri</th>';
        headHtml += '</tr>';
        thead.innerHTML = headHtml;

        // Build TBODY (Rows = Judges)
        let bodyHtml = '';
        payload.judges.forEach((judge, idx) => {
            const color = judgePalette[idx % judgePalette.length];
            const displayName = getJudgeDisplayName(judge);
            const judgeRowValues = [];

            bodyHtml += `<tr class="hover:bg-slate-50/80 transition even:bg-slate-50/30">`;
            bodyHtml += `
                <td class="p-3 sticky left-0 print:static bg-white border-r border-slate-200 z-10 font-bold text-slate-900 whitespace-nowrap shadow-[2px_0_6px_-2px_rgba(15,23,42,0.08)] print:shadow-none">
                    <div class="flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full flex-shrink-0" style="background-color: ${color}"></span>
                        <span>${escapeHtml(displayName)}</span>
                    </div>
                </td>
            `;

            payload.circles.forEach(c => {
                const cell = payload.cells?.[judge.id]?.[c.id] ?? null;
                if (!cell || cell[currentValueMode] === null || cell[currentValueMode] === undefined) {
                    bodyHtml += '<td class="p-3 text-center text-slate-300 border-r border-slate-100">-</td>';
                    return;
                }

                const val = Number(cell[currentValueMode]);
                judgeRowValues.push(val);

                if (isAdjustedMode && cell.was_adjusted) {
                    const rawVal = Number(cell.raw);
                    bodyHtml += `
                        <td class="p-2.5 text-center border-r border-slate-100 bg-amber-50/70" title="Nilai awal ${rawVal.toFixed(2)} dikalibrasi menjadi ${val.toFixed(2)}">
                            <span class="px-2 py-0.5 rounded bg-amber-200/90 border border-amber-400 text-amber-950 font-mono font-black text-xs inline-block">
                                ${val.toFixed(2)}
                            </span>
                            <span class="block text-[9px] text-slate-400 font-semibold line-through mt-0.5">
                                ${rawVal.toFixed(2)}
                            </span>
                        </td>
                    `;
                } else if (!isAdjustedMode && cell.was_adjusted) {
                    const adjVal = Number(cell.adjusted);
                    bodyHtml += `
                        <td class="p-3 text-center border-r border-slate-100 font-mono font-bold text-slate-800" title="Nilai adjustment tahap ini: ${adjVal.toFixed(2)}">
                            <span>${val.toFixed(2)}</span>
                            <span class="inline-block w-1.5 h-1.5 rounded-full bg-amber-500 ml-0.5 align-top" title="Terdapat penyesuaian di mode Adjustment"></span>
                        </td>
                    `;
                } else {
                    bodyHtml += `
                        <td class="p-3 text-center border-r border-slate-100 font-mono font-bold text-slate-800">
                            ${val.toFixed(2)}
                        </td>
                    `;
                }
            });

            const judgeMean = judgeRowValues.length > 0
                ? (judgeRowValues.reduce((a, b) => a + b, 0) / judgeRowValues.length).toFixed(2)
                : '-';

            bodyHtml += `
                <td class="p-3 text-center font-mono font-black text-blue-900 bg-blue-50/50">
                    ${judgeMean}
                </td>
            `;
            bodyHtml += '</tr>';
        });
        tbody.innerHTML = bodyHtml;

        // Build TFOOT (Circle Summary Average Row)
        const circleAvgValues = [];
        let footHtml = '<tr class="bg-amber-50/80 border-t-2 border-slate-200 font-bold text-slate-900">';
        footHtml += `<td class="p-3 sticky left-0 print:static bg-amber-50/95 z-10 border-r border-slate-200 font-black text-xs">${isAdjustedMode ? 'Rata-rata Circle (Final/Adj)' : 'Rata-rata Circle (Tertimbang)'}</td>`;

        payload.circles.forEach(c => {
            const avgVal = isAdjustedMode ? c.adjusted_avg : c.raw_avg;
            if (avgVal !== null && avgVal !== undefined) {
                circleAvgValues.push(Number(avgVal));
            }
            footHtml += `
                <td class="p-3 text-center font-mono font-black text-sm border-r border-slate-200/80 ${isAdjustedMode && c.is_adjusted ? 'text-emerald-900 bg-emerald-100/60' : 'text-blue-900'}">
                    ${avgVal !== null && avgVal !== undefined ? Number(avgVal).toFixed(2) : '-'}
                </td>
            `;
        });

        const overallAvg = circleAvgValues.length > 0
            ? (circleAvgValues.reduce((a, b) => a + b, 0) / circleAvgValues.length).toFixed(2)
            : '-';
        footHtml += `<td class="p-3 text-center font-mono font-black text-sm bg-blue-100/80 text-blue-950">${overallAvg}</td>`;
        footHtml += '</tr>';
        tfoot.innerHTML = footHtml;
    }

    function renderJudgeRankedTable(payload) {
        const thead = document.getElementById('jm_ranked_head');
        const tbody = document.getElementById('jm_ranked_body');
        const subtitle = document.getElementById('jm_ranked_subtitle');
        const countsBadge = document.getElementById('jm_ranked_counts_badge');
        const rankedCard = document.getElementById('jm_ranked_card');
        if (!thead || !tbody) return;

        const isAdjustedMode = currentValueMode === 'adjusted';
        const modeTitle = isAdjustedMode ? 'Nilai Adjustment (Kalibrasi Deviasi)' : 'Nilai Tertimbang (Skor Asli Juri)';

        const judgeRows = [];
        let maxCols = 0;

        payload.judges.forEach((judge, idx) => {
            const assessed = [];
            payload.circles.forEach(c => {
                const cell = payload.cells?.[judge.id]?.[c.id] ?? null;
                if (!cell || cell[currentValueMode] === null || cell[currentValueMode] === undefined) {
                    return;
                }
                assessed.push({
                    circle: c,
                    val: Number(cell[currentValueMode]),
                    raw: cell.raw !== null && cell.raw !== undefined ? Number(cell.raw) : null,
                    wasAdjusted: Boolean(cell.was_adjusted),
                });
            });

            assessed.sort((a, b) => {
                if (Math.abs(b.val - a.val) > 0.0001) {
                    return b.val - a.val;
                }
                return String(a.circle.code || '').localeCompare(String(b.circle.code || ''));
            });

            if (assessed.length > maxCols) {
                maxCols = assessed.length;
            }

            judgeRows.push({
                judge,
                color: judgePalette[idx % judgePalette.length],
                items: assessed,
            });
        });

        if (maxCols === 0) {
            if (rankedCard) rankedCard.classList.add('hidden');
            return;
        }

        if (subtitle) {
            subtitle.textContent = `Daftar circle yang dinilai tiap juri (${modeTitle}, ${payload.label}) terurut nilai tertinggi dari kiri ke kanan.`;
        }
        if (countsBadge) {
            countsBadge.textContent = `Maks. ${maxCols} Circle / Juri`;
        }

        let headHtml = '<tr class="bg-slate-100 border-b border-slate-200 text-slate-700 text-[11px] font-bold uppercase tracking-wider">';
        headHtml += '<th class="p-3 sticky left-0 print:static bg-slate-100 z-20 border-r border-slate-200 min-w-[180px] shadow-[2px_0_6px_-2px_rgba(15,23,42,0.08)] print:shadow-none">Dewan Juri</th>';
        for (let k = 1; k <= maxCols; k++) {
            headHtml += `<th class="p-2.5 text-center border-r border-slate-200 min-w-[165px] whitespace-nowrap">${k === 1 ? '#1 (Tertinggi)' : '#' + k}</th>`;
        }
        headHtml += '</tr>';
        thead.innerHTML = headHtml;

        let bodyHtml = '';
        judgeRows.forEach(row => {
            const displayName = getJudgeDisplayName(row.judge);
            bodyHtml += '<tr class="hover:bg-slate-50/80 transition even:bg-slate-50/30">';
            bodyHtml += `
                <td class="p-3 sticky left-0 print:static bg-white border-r border-slate-200 z-10 font-bold text-slate-900 whitespace-nowrap shadow-[2px_0_6px_-2px_rgba(15,23,42,0.08)] print:shadow-none">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full flex-shrink-0" style="background-color: ${row.color}"></span>
                            <span>${escapeHtml(displayName)}</span>
                        </div>
                        <span class="text-[10px] font-semibold text-slate-400">${row.items.length}</span>
                    </div>
                </td>
            `;

            for (let k = 0; k < maxCols; k++) {
                const item = row.items[k];
                if (!item) {
                    bodyHtml += '<td class="p-2.5 text-center text-slate-300 border-r border-slate-100">-</td>';
                    continue;
                }

                const scoreStr = item.val.toFixed(2);
                const cellHighlight = (isAdjustedMode && item.wasAdjusted)
                    ? 'bg-amber-50/80'
                    : '';
                const badgeClass = (isAdjustedMode && item.wasAdjusted)
                    ? 'text-amber-950 bg-amber-200/80 px-1.5 py-0.5 rounded border border-amber-400'
                    : 'text-blue-700';
                const tooltip = (isAdjustedMode && item.wasAdjusted && item.raw !== null)
                    ? `${item.circle.code} - ${item.circle.name} (Nilai awal ${item.raw.toFixed(2)} dikalibrasi ke ${scoreStr})`
                    : `${item.circle.code} - ${item.circle.name} (${scoreStr})`;

                bodyHtml += `
                    <td class="p-2.5 text-center border-r border-slate-100 whitespace-nowrap ${cellHighlight}">
                        <a href="${escapeHtml(item.circle.url)}" title="${escapeHtml(tooltip)}"
                           class="inline-flex items-center gap-1 hover:underline text-slate-900 font-semibold">
                            <span>${escapeHtml(item.circle.name)}</span>
                            <span class="font-mono font-black ${badgeClass}">(${scoreStr})</span>
                        </a>
                    </td>
                `;
            }

            bodyHtml += '</tr>';
        });

        tbody.innerHTML = bodyHtml;
    }

    function renderJudgeMatrixChart(payloadOverride = null) {
        const payload = payloadOverride || judgeMatrixPayloads[currentStageKey];
        const canvas = document.getElementById('judgeMatrixLineChart');
        const pillsWrap = document.getElementById('jm_judge_pills');
        const stageBadge = document.getElementById('jm_chart_stage_badge');
        const modeBadge = document.getElementById('jm_chart_mode_badge');
        const fullScaleCheckbox = document.getElementById('jm_full_scale_toggle');

        if (!payload || !canvas || typeof Chart === 'undefined') return;

        const isAdjustedMode = currentValueMode === 'adjusted';
        if (stageBadge) stageBadge.textContent = payload.label;
        if (modeBadge) modeBadge.textContent = isAdjustedMode ? 'Mode: Nilai Adjustment' : 'Mode: Nilai Tertimbang';

        const useFullScale = fullScaleCheckbox ? fullScaleCheckbox.checked : false;
        const allNumericValues = [];
        if (pillsWrap) pillsWrap.innerHTML = '';

        const labels = payload.circles.map(c => c.code);
        const datasets = payload.judges.map((judge, idx) => {
            const color = judgePalette[idx % judgePalette.length];
            const displayName = getJudgeDisplayName(judge);
            const dataSeries = [];
            const validScores = [];

            payload.circles.forEach(c => {
                const cell = payload.cells?.[judge.id]?.[c.id] ?? null;
                const val = (cell && cell[currentValueMode] !== null && cell[currentValueMode] !== undefined)
                    ? Number(cell[currentValueMode])
                    : null;
                dataSeries.push(val);
                if (val !== null) {
                    validScores.push(val);
                    allNumericValues.push(val);
                }
            });

            if (pillsWrap) {
                const avgText = validScores.length > 0
                    ? ` (Avg ${(validScores.reduce((a, b) => a + b, 0) / validScores.length).toFixed(2)} · ${validScores.length} circle)`
                    : '';
                const pill = document.createElement('span');
                pill.className = 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl bg-slate-50 border border-slate-200 text-[11px] font-bold text-slate-700';
                pill.innerHTML = `<span class="w-2.5 h-2.5 rounded-full flex-shrink-0" style="background-color: ${color}"></span><span></span>`;
                pill.querySelector('span:last-child').textContent = displayName + avgText;
                pillsWrap.appendChild(pill);
            }

            return {
                label: displayName,
                data: dataSeries,
                borderColor: color,
                backgroundColor: color + '22',
                borderWidth: 2.5,
                pointRadius: 4,
                pointHoverRadius: 6,
                pointBackgroundColor: '#ffffff',
                pointBorderColor: color,
                pointBorderWidth: 2,
                tension: 0.2,
                spanGaps: true,
            };
        });

        // Reference dashed line: Circle Average
        const circleAvgSeries = payload.circles.map(c => {
            const v = isAdjustedMode ? c.adjusted_avg : c.raw_avg;
            if (v !== null && v !== undefined) {
                allNumericValues.push(Number(v));
                return Number(v);
            }
            return null;
        });

        datasets.push({
            label: isAdjustedMode ? 'Rata-rata Circle (Adjusted)' : 'Rata-rata Circle (Tertimbang)',
            data: circleAvgSeries,
            borderColor: '#0f172a',
            backgroundColor: '#0f172a22',
            borderWidth: 2,
            borderDash: [6, 4],
            pointRadius: 3,
            pointHoverRadius: 5,
            pointBackgroundColor: '#0f172a',
            tension: 0.2,
            spanGaps: true,
        });

        let yMin = 0;
        let yMax = 100;
        if (!useFullScale && allNumericValues.length > 0) {
            const minVal = Math.min(...allNumericValues);
            const maxVal = Math.max(...allNumericValues);
            yMin = Math.max(0, Math.floor((minVal - 5) / 5) * 5);
            yMax = Math.min(100, Math.ceil((maxVal + 5) / 5) * 5);
            if (yMax - yMin < 10) {
                yMin = Math.max(0, yMax - 10);
            }
        }

        if (jmLineChartInstance) {
            jmLineChartInstance.destroy();
        }

        jmLineChartInstance = new Chart(canvas.getContext('2d'), {
            type: 'line',
            data: {
                labels: labels,
                datasets: datasets,
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    mode: 'index',
                    intersect: false,
                },
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            usePointStyle: true,
                            padding: 16,
                            font: {
                                family: '"Plus Jakarta Sans", Inter, sans-serif',
                                size: 11,
                                weight: '700',
                            },
                        },
                    },
                    tooltip: {
                        backgroundColor: '#0f172a',
                        padding: 10,
                        cornerRadius: 10,
                        titleFont: {
                            family: '"Plus Jakarta Sans", Inter, sans-serif',
                            size: 12,
                            weight: '700',
                        },
                        bodyFont: {
                            family: '"Plus Jakarta Sans", Inter, sans-serif',
                            size: 11,
                        },
                        callbacks: {
                            title: function(items) {
                                if (!items.length) return '';
                                const circle = payload.circles[items[0].dataIndex];
                                return circle ? `${circle.code} - ${circle.name} (${circle.department})` : items[0].label;
                            },
                            label: function(ctx) {
                                const val = ctx.parsed.y;
                                return val !== null ? ` ${ctx.dataset.label}: ${Number(val).toFixed(2)}` : ` ${ctx.dataset.label}: -`;
                            },
                        },
                    },
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: {
                            font: {
                                family: '"Plus Jakarta Sans", Inter, sans-serif',
                                size: 11,
                                weight: '600',
                            },
                            color: '#475569',
                        },
                    },
                    y: {
                        min: yMin,
                        max: yMax,
                        grid: { color: '#e2e8f0' },
                        ticks: {
                            font: {
                                family: '"Plus Jakarta Sans", Inter, sans-serif',
                                size: 11,
                                weight: '600',
                            },
                            color: '#475569',
                        },
                    },
                },
            },
        });
    }

    function handleToggleJudgeNames() {
        if (isJudgeNamesRevealed) {
            setJudgeNamesState(false);
            fetch('{{ route('qcc.circles.hide-judges') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json',
                },
            });
            return;
        }
        openAdminAuthModal();
    }

    function openAdminAuthModal() {
        const modal = document.getElementById('adminAuthModal');
        const pwdInput = document.getElementById('admin_verify_password');
        const errBox = document.getElementById('admin_verify_error');
        if (pwdInput) pwdInput.value = '';
        if (errBox) {
            errBox.innerText = '';
            errBox.classList.add('hidden');
        }
        if (modal) modal.classList.remove('hidden');
        if (pwdInput) setTimeout(() => pwdInput.focus(), 100);
    }

    function closeAdminAuthModal() {
        const modal = document.getElementById('adminAuthModal');
        if (modal) modal.classList.add('hidden');
    }

    async function submitAdminPasswordVerification(e) {
        e.preventDefault();
        const pwdInput = document.getElementById('admin_verify_password');
        const errBox = document.getElementById('admin_verify_error');
        const btnSubmit = document.getElementById('admin_verify_submit_btn');
        const btnText = document.getElementById('admin_verify_btn_text');

        if (!pwdInput || !pwdInput.value.trim()) {
            if (errBox) {
                errBox.innerText = 'Password wajib diisi.';
                errBox.classList.remove('hidden');
            }
            return;
        }

        if (btnSubmit) btnSubmit.disabled = true;
        if (btnText) btnText.innerText = 'Memverifikasi...';
        if (errBox) errBox.classList.add('hidden');

        try {
            const response = await fetch('{{ route('qcc.circles.verify-admin-password') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ password: pwdInput.value }),
            });
            const data = await response.json();

            if (response.ok && data.success) {
                closeAdminAuthModal();
                setJudgeNamesState(true);
            } else {
                if (errBox) {
                    errBox.innerText = data.message || 'Password Administrator tidak cocok.';
                    errBox.classList.remove('hidden');
                }
                pwdInput.select();
            }
        } catch (err) {
            if (errBox) {
                errBox.innerText = 'Terjadi kesalahan saat verifikasi. Silakan coba lagi.';
                errBox.classList.remove('hidden');
            }
        } finally {
            if (btnSubmit) btnSubmit.disabled = false;
            if (btnText) btnText.innerText = 'Buka Nama Juri';
        }
    }

    function setJudgeNamesState(revealed) {
        isJudgeNamesRevealed = revealed;
        const toggleBtn = document.getElementById('btn_toggle_judge_names');
        const toggleIcon = document.getElementById('icon_toggle_judge_names');
        const toggleText = document.getElementById('text_toggle_judge_names');

        if (toggleBtn && toggleIcon && toggleText) {
            if (revealed) {
                toggleBtn.className = 'px-3.5 py-2 rounded-xl bg-amber-100 hover:bg-amber-200 text-amber-900 border border-amber-300 font-bold text-xs transition inline-flex items-center gap-1.5 shadow-2xs';
                toggleIcon.className = 'w-4 h-4 text-amber-700';
                toggleIcon.innerHTML = `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />`;
                toggleText.textContent = 'Sembunyikan Nama Juri';
            } else {
                toggleBtn.className = 'px-3.5 py-2 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 font-bold text-xs transition inline-flex items-center gap-1.5 shadow-2xs';
                toggleIcon.className = 'w-4 h-4 text-slate-600';
                toggleIcon.innerHTML = `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>`;
                toggleText.textContent = 'Buka Nama Juri';
            }
        }

        renderJudgeMatrixView();
    }

    document.addEventListener('DOMContentLoaded', function() {
        renderJudgeMatrixView();
    });
</script>
@endpush
