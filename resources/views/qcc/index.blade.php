@extends('layouts.app')

@section('title', 'Dashboard Circle QCC')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">

    <!-- Hero / Event Banner -->
    <div class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-blue-900 via-indigo-900 to-slate-900 text-white p-6 sm:p-8 shadow-xl shadow-indigo-950/20 mb-8 border border-white/10">
        <div class="absolute -right-10 -bottom-10 w-72 h-72 bg-blue-500/10 rounded-full blur-3xl pointer-events-none"></div>
        <div class="absolute right-20 -top-10 w-48 h-48 bg-indigo-500/20 rounded-full blur-2xl pointer-events-none"></div>
        
        <div class="relative z-10">
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-blue-500/20 border border-blue-400/30 text-blue-200 text-xs font-semibold uppercase tracking-wider mb-3">
                <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                {{ $activePeriod->name ?? 'Konvensi QCC' }}
            </div>
            
            <h1 class="text-2xl sm:text-4xl font-extrabold tracking-tight mb-2">
                Evaluasi & Penilaian Circle Mutu
            </h1>
            <p class="text-blue-100/90 text-sm sm:text-base max-w-2xl leading-relaxed mb-6 font-normal">
                {{ $activePeriod->theme ?? 'Mendorong inovasi dan operational excellence melalui pemecahan masalah 8 Langkah PDCA.' }}
            </p>

            <!-- Quick Action Buttons for Judge / Participant -->
            <div class="flex flex-wrap items-center gap-3">
                <a href="#daftar-circle" class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-semibold text-sm transition shadow-lg shadow-blue-600/30 inline-flex items-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
                    </svg>
                    Daftar Circle Dinilai
                </a>

                @auth
                <a href="{{ route('qcc.leaderboard') }}" class="px-5 py-2.5 rounded-xl bg-white/10 hover:bg-white/20 text-white font-semibold text-sm transition border border-white/15 backdrop-blur-sm inline-flex items-center gap-2">
                    <svg class="w-4 h-4 text-amber-400" fill="currentColor" viewBox="0 0 20 20">
                        <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                    </svg>
                    Lihat Leaderboard Live
                </a>
                @endauth
            </div>
        </div>
    </div>

    <!-- Quick Stat Cards (Total + Berdasarkan Status Circle) -->
    @php
        $currentStatus = request('status');
    @endphp
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3 sm:gap-4 mb-6">
        <!-- 0. Total (Default) -->
        <a href="{{ route('qcc.index', request()->except(['status', 'page'])) }}" 
            class="bg-white rounded-2xl p-4 sm:p-5 border transition-all duration-200 hover:shadow-md block group col-span-2 sm:col-span-1 {{ empty($currentStatus) ? 'border-slate-800 ring-2 ring-slate-800 bg-slate-50/70 shadow-sm' : 'border-slate-200/80 shadow-xs' }}"
            title="Klik untuk menampilkan semua circle (Total)">
            <div class="flex items-center justify-between mb-1">
                <span class="text-xs font-bold text-slate-800 uppercase tracking-wider group-hover:text-slate-900 transition">Total</span>
                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full {{ empty($currentStatus) ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700' }}">Semua</span>
            </div>
            <div class="flex items-baseline justify-between mt-2">
                <span class="text-2xl sm:text-3xl font-black text-slate-900">{{ $stats['total'] }}</span>
                <span class="text-[11px] text-slate-500 font-medium">Circle</span>
            </div>
        </a>

        <!-- 1. Submitted -->
        <a href="{{ route('qcc.index', array_merge(request()->except(['status', 'page']), $currentStatus === 'submitted' ? [] : ['status' => 'submitted'])) }}" 
            class="bg-white rounded-2xl p-4 sm:p-5 border transition-all duration-200 hover:shadow-md block group {{ $currentStatus === 'submitted' ? 'border-amber-500 ring-2 ring-amber-400 bg-amber-50/40 shadow-sm' : 'border-slate-200/80 shadow-xs' }}"
            title="Klik untuk filter circle status Submitted">
            <div class="flex items-center justify-between mb-1">
                <span class="text-xs font-bold text-amber-600 uppercase tracking-wider group-hover:text-amber-700 transition">Submitted</span>
                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-50 text-amber-700">Terdaftar</span>
            </div>
            <div class="flex items-baseline justify-between mt-2">
                <span class="text-2xl sm:text-3xl font-black text-amber-600">{{ $stats['submitted'] }}</span>
                <span class="text-[11px] text-amber-600/70 font-medium">Circle</span>
            </div>
        </a>

        <!-- 2. Verified -->
        <a href="{{ route('qcc.index', array_merge(request()->except(['status', 'page']), $currentStatus === 'verified' ? [] : ['status' => 'verified'])) }}" 
            class="bg-white rounded-2xl p-4 sm:p-5 border transition-all duration-200 hover:shadow-md block group {{ $currentStatus === 'verified' ? 'border-sky-500 ring-2 ring-sky-400 bg-sky-50/40 shadow-sm' : 'border-slate-200/80 shadow-xs' }}"
            title="Klik untuk filter circle status Verified">
            <div class="flex items-center justify-between mb-1">
                <span class="text-xs font-bold text-sky-600 uppercase tracking-wider group-hover:text-sky-700 transition">Verified</span>
                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-sky-50 text-sky-700">Terverifikasi</span>
            </div>
            <div class="flex items-baseline justify-between mt-2">
                <span class="text-2xl sm:text-3xl font-black text-sky-600">{{ $stats['verified'] }}</span>
                <span class="text-[11px] text-sky-600/70 font-medium">Circle</span>
            </div>
        </a>

        <!-- 3. Evaluating -->
        <a href="{{ route('qcc.index', array_merge(request()->except(['status', 'page']), $currentStatus === 'evaluating' ? [] : ['status' => 'evaluating'])) }}" 
            class="bg-white rounded-2xl p-4 sm:p-5 border transition-all duration-200 hover:shadow-md block group {{ $currentStatus === 'evaluating' ? 'border-blue-500 ring-2 ring-blue-400 bg-blue-50/40 shadow-sm' : 'border-slate-200/80 shadow-xs' }}"
            title="Klik untuk filter circle status Evaluating">
            <div class="flex items-center justify-between mb-1">
                <span class="text-xs font-bold text-blue-600 uppercase tracking-wider group-hover:text-blue-700 transition">Evaluating</span>
                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-blue-50 text-blue-700">Dinilai Juri</span>
            </div>
            <div class="flex items-baseline justify-between mt-2">
                <span class="text-2xl sm:text-3xl font-black text-blue-600">{{ $stats['evaluating'] }}</span>
                <span class="text-[11px] text-blue-600/70 font-medium">Circle</span>
            </div>
        </a>

        <!-- 4. Evaluated -->
        <a href="{{ route('qcc.index', array_merge(request()->except(['status', 'page']), $currentStatus === 'evaluated' ? [] : ['status' => 'evaluated'])) }}" 
            class="bg-white rounded-2xl p-4 sm:p-5 border transition-all duration-200 hover:shadow-md block group {{ $currentStatus === 'evaluated' ? 'border-emerald-500 ring-2 ring-emerald-400 bg-emerald-50/40 shadow-sm' : 'border-slate-200/80 shadow-xs' }}"
            title="Klik untuk filter circle status Evaluated">
            <div class="flex items-center justify-between mb-1">
                <span class="text-xs font-bold text-emerald-600 uppercase tracking-wider group-hover:text-emerald-700 transition">Evaluated</span>
                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700">Selesai</span>
            </div>
            <div class="flex items-baseline justify-between mt-2">
                <span class="text-2xl sm:text-3xl font-black text-emerald-600">{{ $stats['evaluated'] }}</span>
                <span class="text-[11px] text-emerald-600/70 font-medium">Circle</span>
            </div>
        </a>
    </div>

    <!-- Toggle Visualisasi Grafik (Default Tampil) -->
    <div class="flex items-center justify-center -mt-3 mb-3">
        <button type="button" onclick="toggleCharts()" id="toggleChartsBtn" title="Sembunyikan / Tampilkan Grafik"
            class="h-6 w-11 rounded-full bg-white hover:bg-slate-50 text-slate-400 hover:text-slate-700 border border-slate-200/90 shadow-2xs hover:shadow-xs transition-all duration-200 inline-flex items-center justify-center group active:scale-95 cursor-pointer">
            <svg class="w-3.5 h-3.5 text-slate-400 group-hover:text-blue-600 transition-transform duration-300" id="chartChevronIcon" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="transform: rotate(180deg);">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/>
            </svg>
        </button>
    </div>

    <!-- Visualisasi Grafik Container (Default Tampil) -->
    <div id="chartsContainer" class="mb-6 transition-all duration-300">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 sm:gap-5">
            <!-- 1. Donut Chart by Status -->
            <div class="lg:col-span-5 bg-white rounded-3xl p-5 sm:p-6 border border-slate-200/90 shadow-xs flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                        <div class="flex items-center gap-2.5">
                            <div class="w-8 h-8 rounded-xl bg-gradient-to-tr from-amber-500 to-rose-500 text-white flex items-center justify-center font-bold text-sm shadow-xs shadow-amber-500/20">
                                🍩
                            </div>
                            <div>
                                <h3 class="text-sm sm:text-base font-extrabold text-slate-900 tracking-tight">Status Circle Mutu</h3>
                                <p class="text-[11px] text-slate-400 font-medium">Distribusi status {{ $activeYear !== 'all' ? 'Tahun '.$activeYear : 'Semua Periode' }}</p>
                            </div>
                        </div>
                        <span class="text-xs font-black text-slate-800 bg-slate-100 px-2.5 py-1 rounded-full">
                            Total: {{ $stats['total'] }}
                        </span>
                    </div>

                    <!-- Donut Canvas with Center Counter -->
                    <div class="relative my-4 flex items-center justify-center" style="height: 220px;">
                        <canvas id="statusDonutChart"></canvas>
                        <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none">
                            <span class="text-3xl font-black text-slate-900 leading-none">{{ $stats['total'] }}</span>
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mt-1">Circle</span>
                        </div>
                    </div>
                </div>

                <!-- Donut Legend Grid -->
                <div class="grid grid-cols-2 gap-2 pt-3 border-t border-slate-100">
                    <div class="p-2.5 rounded-xl bg-amber-50/60 border border-amber-200/60 flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-amber-500 flex-shrink-0"></span>
                            <span class="text-xs font-bold text-slate-700">Submitted</span>
                        </div>
                        <span class="text-xs font-black text-amber-700">{{ $stats['submitted'] }} <span class="text-[10px] font-semibold text-slate-400">({{ $stats['total'] > 0 ? round(($stats['submitted'] / $stats['total']) * 100) : 0 }}%)</span></span>
                    </div>
                    <div class="p-2.5 rounded-xl bg-sky-50/60 border border-sky-200/60 flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-sky-500 flex-shrink-0"></span>
                            <span class="text-xs font-bold text-slate-700">Verified</span>
                        </div>
                        <span class="text-xs font-black text-sky-700">{{ $stats['verified'] }} <span class="text-[10px] font-semibold text-slate-400">({{ $stats['total'] > 0 ? round(($stats['verified'] / $stats['total']) * 100) : 0 }}%)</span></span>
                    </div>
                    <div class="p-2.5 rounded-xl bg-blue-50/60 border border-blue-200/60 flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-blue-600 flex-shrink-0"></span>
                            <span class="text-xs font-bold text-slate-700">Evaluating</span>
                        </div>
                        <span class="text-xs font-black text-blue-700">{{ $stats['evaluating'] }} <span class="text-[10px] font-semibold text-slate-400">({{ $stats['total'] > 0 ? round(($stats['evaluating'] / $stats['total']) * 100) : 0 }}%)</span></span>
                    </div>
                    <div class="p-2.5 rounded-xl bg-emerald-50/60 border border-emerald-200/60 flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-emerald-600 flex-shrink-0"></span>
                            <span class="text-xs font-bold text-slate-700">Evaluated</span>
                        </div>
                        <span class="text-xs font-black text-emerald-700">{{ $stats['evaluated'] }} <span class="text-[10px] font-semibold text-slate-400">({{ $stats['total'] > 0 ? round(($stats['evaluated'] / $stats['total']) * 100) : 0 }}%)</span></span>
                    </div>
                </div>
            </div>

            <!-- 2. Bar Chart by Department -->
            <div class="lg:col-span-7 bg-white rounded-3xl p-5 sm:p-6 border border-slate-200/90 shadow-xs flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                        <div class="flex items-center gap-2.5">
                            <div class="w-8 h-8 rounded-xl bg-gradient-to-tr from-blue-600 to-indigo-600 text-white flex items-center justify-center font-bold text-sm shadow-xs shadow-blue-500/20">
                                📊
                            </div>
                            <div>
                                <h3 class="text-sm sm:text-base font-extrabold text-slate-900 tracking-tight">Circle per Departemen</h3>
                                <p class="text-[11px] text-slate-400 font-medium">Partisipasi circle inovasi pada masing-masing departemen</p>
                            </div>
                        </div>
                        <span class="text-xs font-black text-blue-700 bg-blue-50 px-2.5 py-1 rounded-full border border-blue-200/50">
                            {{ $departmentStats->count() }} Departemen
                        </span>
                    </div>

                    @if($departmentStats->isEmpty())
                        <div class="h-60 flex flex-col items-center justify-center text-slate-400">
                            <svg class="w-10 h-10 mb-2 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                            </svg>
                            <span class="text-xs font-semibold">Tidak ada circle yang terdaftar pada periode ini</span>
                        </div>
                    @else
                        <!-- Bar Chart Canvas -->
                        <div class="relative my-4" style="height: 250px;">
                            <canvas id="deptBarChart"></canvas>
                        </div>
                    @endif
                </div>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-400 font-medium">
                    <span>💡 Arahkan kursor pada batang grafik untuk melihat detail departemen.</span>
                    <button type="button" onclick="toggleCharts()" class="text-blue-600 hover:text-blue-800 font-bold inline-flex items-center gap-1 cursor-pointer">
                        <span>Tutup Grafik</span>
                        <span>▲</span>
                    </button>
                </div>
            </div>
        </div>

        @if(! empty($stageProgressSummary))
        <!-- 3. Dashboard Progres Tahapan Penilaian (Bertahap & Batas Lolos) -->
        <div class="mt-4 sm:mt-5 bg-white rounded-3xl p-5 sm:p-6 border border-slate-200/90 shadow-xs space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-slate-100">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-gradient-to-tr from-indigo-600 to-emerald-500 text-white flex items-center justify-center font-bold text-sm shadow-xs shadow-indigo-500/20">
                        🎯
                    </div>
                    <div>
                        <h3 class="text-sm sm:text-base font-extrabold text-slate-900 tracking-tight">
                            Dashboard Tahapan Penilaian &amp; Kelulusan
                        </h3>
                        <p class="text-[11px] text-slate-400 font-medium">
                            Monitoring kelolosan bertahap antar tahapan penilaian ({{ $activeYear !== 'all' ? 'Tahun ' . $activeYear : 'Periode Aktif' }})
                        </p>
                    </div>
                </div>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold self-start sm:self-auto {{ $sequentialStageEnabled ? 'bg-indigo-50 text-indigo-700 border border-indigo-200' : 'bg-slate-100 text-slate-600 border border-slate-200' }}">
                    <span>{{ $sequentialStageEnabled ? '🔒 Penilaian Bertahap Aktif' : 'Penilaian Paralel / Bebas' }}</span>
                </span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-{{ min(3, max(1, count($stageProgressSummary))) }} gap-3.5 sm:gap-4">
                @foreach($stageProgressSummary as $stg)
                    @php
                        $totalInScope = max(1, (int) ($stats['total'] ?? 0));
                        $passedPct = round(($stg['passed_count'] / $totalInScope) * 100, 1);
                        $failedPct = round(($stg['failed_count'] / $totalInScope) * 100, 1);
                        $readyPct = round(($stg['ready_count'] / $totalInScope) * 100, 1);
                        $isThisStageFiltered = (int) ($filterStageId ?? 0) === (int) $stg['id'];
                    @endphp
                    <div class="rounded-2xl border {{ $isThisStageFiltered ? 'border-blue-400 ring-2 ring-blue-100 bg-blue-50/20' : 'border-slate-200/80 bg-slate-50/60' }} p-4 space-y-3 flex flex-col justify-between">
                        <div class="space-y-2.5">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5">
                                        <span class="w-5 h-5 rounded-md bg-slate-900 text-white text-[11px] font-black flex items-center justify-center flex-shrink-0">
                                            {{ $stg['order'] }}
                                        </span>
                                        <h4 class="text-xs sm:text-sm font-extrabold text-slate-900 truncate" title="{{ $stg['name'] }}">
                                            {{ $stg['name'] }}
                                        </h4>
                                    </div>
                                    <div class="flex items-center gap-1.5 mt-1 flex-wrap">
                                        <span class="px-1.5 py-0.5 rounded bg-white border border-slate-200 text-[10px] font-bold text-slate-600">
                                            Bobot {{ number_format($stg['weight'], 0) }}%
                                        </span>
                                        @php
                                            $hasPassingRule = $stg['has_passing_rule'] ?? ($stg['min_passing_score'] !== null);
                                            $ruleBadgeText = ($stg['passing_type'] ?? 'score') === 'top_n' && ! empty($stg['passing_top_n'])
                                                ? 'Top ' . $stg['passing_top_n'] . ' Tertinggi'
                                                : ($stg['min_passing_score'] !== null ? 'Lolos ≥ ' . rtrim(rtrim(number_format($stg['min_passing_score'], 2), '0'), '.') : 'Tanpa Batas Min.');
                                        @endphp
                                        <span class="px-1.5 py-0.5 rounded {{ $hasPassingRule ? 'bg-indigo-50 border border-indigo-200 text-indigo-700' : 'bg-slate-100 border border-slate-200 text-slate-500' }} text-[10px] font-bold">
                                            {{ $ruleBadgeText }}
                                        </span>
                                    </div>
                                </div>
                                @auth
                                    <div class="text-right flex-shrink-0">
                                        <span class="text-[9px] font-bold uppercase text-slate-400 block">Rata-rata</span>
                                        <span class="text-sm font-black text-blue-700">
                                            {{ $stg['avg_score'] !== null ? number_format($stg['avg_score'], 2) : '-' }}
                                        </span>
                                    </div>
                                @endauth
                            </div>

                            <!-- Segmented Stage Funnel Bar -->
                            <div class="w-full h-2 rounded-full bg-slate-200 overflow-hidden flex">
                                @if($stg['passed_count'] > 0)
                                    <div class="bg-emerald-500 h-full" style="width: {{ $passedPct }}%" title="Lolos: {{ $stg['passed_count'] }}"></div>
                                @endif
                                @if($stg['failed_count'] > 0)
                                    <div class="bg-rose-500 h-full" style="width: {{ $failedPct }}%" title="Tidak Lolos: {{ $stg['failed_count'] }}"></div>
                                @endif
                                @if($stg['ready_count'] > 0)
                                    <div class="bg-sky-500 h-full" style="width: {{ $readyPct }}%" title="Siap Dinilai: {{ $stg['ready_count'] }}"></div>
                                @endif
                            </div>
                        </div>

                        <!-- Clickable Stage Status Filter Counters -->
                        <div class="grid grid-cols-2 gap-1.5 text-[11px]">
                            <a href="{{ route('qcc.index', array_merge(request()->except(['stage_id', 'stage_status', 'page']), ($isThisStageFiltered && $filterStageStatus === 'passed') ? [] : ['stage_id' => $stg['id'], 'stage_status' => 'passed'])) }}#daftar-circle"
                                class="px-2.5 py-1.5 rounded-xl border transition flex items-center justify-between {{ ($isThisStageFiltered && $filterStageStatus === 'passed') ? 'bg-emerald-600 text-white border-emerald-600 font-bold' : 'bg-white hover:bg-emerald-50 text-slate-700 border-slate-200/90' }}">
                                <span class="flex items-center gap-1.5 font-semibold">
                                    <span class="w-2 h-2 rounded-full {{ ($isThisStageFiltered && $filterStageStatus === 'passed') ? 'bg-white' : 'bg-emerald-500' }}"></span>
                                    <span>Lolos</span>
                                </span>
                                <span class="font-black">{{ $stg['passed_count'] }}</span>
                            </a>

                            @if($hasPassingRule)
                                <a href="{{ route('qcc.index', array_merge(request()->except(['stage_id', 'stage_status', 'page']), ($isThisStageFiltered && $filterStageStatus === 'failed') ? [] : ['stage_id' => $stg['id'], 'stage_status' => 'failed'])) }}#daftar-circle"
                                    class="px-2.5 py-1.5 rounded-xl border transition flex items-center justify-between {{ ($isThisStageFiltered && $filterStageStatus === 'failed') ? 'bg-rose-600 text-white border-rose-600 font-bold' : 'bg-white hover:bg-rose-50 text-slate-700 border-slate-200/90' }}">
                                    <span class="flex items-center gap-1.5 font-semibold">
                                        <span class="w-2 h-2 rounded-full {{ ($isThisStageFiltered && $filterStageStatus === 'failed') ? 'bg-white' : 'bg-rose-500' }}"></span>
                                        <span>Tdk Lolos</span>
                                    </span>
                                    <span class="font-black">{{ $stg['failed_count'] }}</span>
                                </a>
                            @endif

                            <a href="{{ route('qcc.index', array_merge(request()->except(['stage_id', 'stage_status', 'page']), ($isThisStageFiltered && $filterStageStatus === 'ready') ? [] : ['stage_id' => $stg['id'], 'stage_status' => 'ready'])) }}#daftar-circle"
                                class="px-2.5 py-1.5 rounded-xl border transition flex items-center justify-between {{ ($isThisStageFiltered && $filterStageStatus === 'ready') ? 'bg-sky-600 text-white border-sky-600 font-bold' : 'bg-white hover:bg-sky-50 text-slate-700 border-slate-200/90' }}">
                                <span class="flex items-center gap-1.5 font-semibold">
                                    <span class="w-2 h-2 rounded-full {{ ($isThisStageFiltered && $filterStageStatus === 'ready') ? 'bg-white' : 'bg-sky-500' }}"></span>
                                    <span>Siap Nilai</span>
                                </span>
                                <span class="font-black">{{ $stg['ready_count'] }}</span>
                            </a>

                            <a href="{{ route('qcc.index', array_merge(request()->except(['stage_id', 'stage_status', 'page']), ($isThisStageFiltered && $filterStageStatus === 'locked') ? [] : ['stage_id' => $stg['id'], 'stage_status' => 'locked'])) }}#daftar-circle"
                                class="px-2.5 py-1.5 rounded-xl border transition flex items-center justify-between {{ ($isThisStageFiltered && $filterStageStatus === 'locked') ? 'bg-slate-700 text-white border-slate-700 font-bold' : 'bg-white hover:bg-slate-100 text-slate-600 border-slate-200/90' }} {{ ! $hasPassingRule ? 'col-span-2' : '' }}">
                                <span class="flex items-center gap-1.5 font-semibold">
                                    <span class="w-2 h-2 rounded-full {{ ($isThisStageFiltered && $filterStageStatus === 'locked') ? 'bg-white' : 'bg-slate-400' }}"></span>
                                    <span>Terkunci</span>
                                </span>
                                <span class="font-black">{{ $stg['locked_count'] }}</span>
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
        @endif
    </div>

    <!-- Filter & Search Bar -->
    <div id="daftar-circle" class="bg-white rounded-2xl p-4 sm:p-5 border border-slate-200/80 shadow-xs mb-6">
        <form method="GET" action="{{ route('qcc.index') }}" class="flex flex-col md:flex-row gap-3 items-stretch md:items-center justify-between">
            <!-- Search Input -->
            <div class="relative flex-1">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama circle, kode (QCC-xxx), atau judul tema..."
                    class="w-full pl-10 pr-4 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500">
                <svg class="w-4 h-4 text-slate-400 absolute left-3.5 top-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
            </div>

            <div class="flex items-center gap-2 overflow-x-auto pb-1 md:pb-0">
                <!-- Sorting & Stage Filter State Preservation -->
                @if(request()->filled('sort'))
                    <input type="hidden" name="sort" value="{{ request('sort') }}">
                    <input type="hidden" name="direction" value="{{ request('direction', 'asc') }}">
                @endif
                @if(! empty($filterStageId) && ! empty($filterStageStatus))
                    <input type="hidden" name="stage_id" value="{{ $filterStageId }}">
                    <input type="hidden" name="stage_status" value="{{ $filterStageStatus }}">
                @endif

                <!-- Year Period Filter -->
                <div class="relative inline-block flex-shrink-0">
                    <select name="year" onchange="this.form.submit()" 
                        class="no-search appearance-none pl-3.5 pr-8 py-2 rounded-xl border border-blue-200 text-xs sm:text-sm font-bold text-blue-900 bg-blue-50/70 hover:bg-blue-100/70 focus:outline-none focus:ring-2 focus:ring-blue-500/20 cursor-pointer transition shadow-2xs" 
                        data-no-search="true"
                        style="-webkit-appearance: none; -moz-appearance: none; appearance: none; background-image: none;">
                        @foreach($availableYears as $yr)
                            <option value="{{ $yr }}" {{ (string)$activeYear === (string)$yr ? 'selected' : '' }}>
                                Tahun {{ $yr }}
                            </option>
                        @endforeach
                        <option value="all" {{ (string)$activeYear === 'all' ? 'selected' : '' }}>Semua Tahun</option>
                    </select>
                    <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-2.5 text-blue-800">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                    </div>
                </div>

                <!-- Department Filter -->
                <div class="relative inline-block flex-shrink-0">
                    <select name="department" onchange="this.form.submit()" 
                        class="no-search appearance-none pl-3.5 pr-8 py-2 rounded-xl border border-slate-200 text-xs sm:text-sm font-semibold text-slate-700 bg-white hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-blue-500/20 cursor-pointer transition shadow-2xs" 
                        data-no-search="true"
                        style="-webkit-appearance: none; -moz-appearance: none; appearance: none; background-image: none;">
                        <option value="">Semua Departemen</option>
                        @foreach($departments as $dept)
                            <option value="{{ $dept->id }}" {{ request('department') == $dept->id ? 'selected' : '' }}>
                                {{ $dept->name }}
                            </option>
                        @endforeach
                    </select>
                    <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-2.5 text-slate-500">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                    </div>
                </div>

                <!-- Status Filter -->
                <div class="relative inline-block flex-shrink-0">
                    <select name="status" onchange="this.form.submit()" 
                        class="no-search appearance-none pl-3.5 pr-8 py-2 rounded-xl border border-slate-200 text-xs sm:text-sm font-semibold text-slate-700 bg-white hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-blue-500/20 cursor-pointer transition shadow-2xs" 
                        data-no-search="true"
                        style="-webkit-appearance: none; -moz-appearance: none; appearance: none; background-image: none;">
                        <option value="">Semua Status ({{ $stats['total'] }})</option>
                        <option value="submitted" {{ request('status') == 'submitted' ? 'selected' : '' }}>Submitted ({{ $stats['submitted'] }})</option>
                        <option value="verified" {{ request('status') == 'verified' ? 'selected' : '' }}>Verified ({{ $stats['verified'] }})</option>
                        <option value="evaluating" {{ request('status') == 'evaluating' ? 'selected' : '' }}>Evaluating ({{ $stats['evaluating'] }})</option>
                        <option value="evaluated" {{ request('status') == 'evaluated' ? 'selected' : '' }}>Evaluated ({{ $stats['evaluated'] }})</option>
                    </select>
                    <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-2.5 text-slate-500">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                    </div>
                </div>

                @if(request()->anyFilled(['search', 'category', 'department', 'status', 'stage_id', 'stage_status']))
                    <a href="{{ route('qcc.index', request()->only(['sort', 'direction'])) }}" class="px-3 py-2 rounded-xl text-xs font-semibold text-rose-600 bg-rose-50 hover:bg-rose-100 transition whitespace-nowrap">
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Circles List (Compact Table View) -->
    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-xs overflow-hidden mb-6">
        <div class="px-4 py-3 sm:px-5 border-b border-slate-100 flex items-center justify-between gap-3 bg-slate-50/60 flex-wrap">
            <div class="flex items-center gap-2">
                <span class="w-2.5 h-2.5 rounded-full bg-blue-600"></span>
                <h3 class="text-xs sm:text-sm font-extrabold text-slate-800 uppercase tracking-wider">
                    Daftar Circle Inovasi
                </h3>
                <span class="text-[11px] font-bold px-2 py-0.5 rounded-md bg-slate-200/70 text-slate-700">
                    {{ $circles->count() }} @if($circles->count() !== $stats['total']) dari {{ $stats['total'] }} @endif Circle
                </span>
            </div>
            @if(request()->filled('status') || (! empty($filterStageId) && ! empty($filterStageStatus)))
                <div class="flex items-center gap-2 flex-wrap">
                    @if(request()->filled('status'))
                        <span class="text-xs text-slate-500 font-medium">
                            Status: <strong class="text-slate-800 uppercase">{{ request('status') }}</strong>
                        </span>
                    @endif
                    @if(! empty($filterStageId) && ! empty($filterStageStatus))
                        @php
                            $filteredStageName = $stageProgressSummary[$filterStageId]['name'] ?? 'Tahap';
                            $stageStatusLabel = match ($filterStageStatus) {
                                'passed' => 'Lolos',
                                'failed' => 'Tidak Lolos',
                                'ready' => 'Siap Dinilai',
                                'locked' => 'Terkunci',
                                default => $filterStageStatus,
                            };
                        @endphp
                        <span class="text-xs text-indigo-700 bg-indigo-50 border border-indigo-200 px-2 py-0.5 rounded-md font-bold">
                            {{ $filteredStageName }}: {{ $stageStatusLabel }}
                        </span>
                    @endif
                    <a href="{{ route('qcc.index', request()->except(['status', 'stage_id', 'stage_status', 'page'])) }}" class="text-[11px] font-bold text-rose-600 hover:text-rose-800 hover:underline">
                        Hapus Filter
                    </a>
                </div>
            @endif
        </div>

        @php
            $currentSort = request('sort', 'status');
            $currentDir = strtolower(request('direction', 'asc'));

            $getSortUrl = function($col) use ($currentSort, $currentDir) {
                $nextDir = ($currentSort === $col && $currentDir === 'asc') ? 'desc' : 'asc';
                return request()->fullUrlWithQuery(['sort' => $col, 'direction' => $nextDir]);
            };
        @endphp

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs sm:text-sm">
                <thead>
                    <tr class="bg-slate-50/90 border-b border-slate-200 text-slate-500 uppercase text-[10px] font-extrabold tracking-wider select-none">
                        <th class="py-3 px-3.5 text-center w-12">No</th>
                        <th class="py-3 px-3.5">
                            <a href="{{ $getSortUrl('code') }}" class="inline-flex items-center gap-1.5 hover:text-blue-600 transition group/sort" title="Klik untuk mengurutkan kode circle">
                                <span>Kode & Circle</span>
                                @if($currentSort === 'code')
                                    <span class="text-blue-600 font-black text-xs">{{ $currentDir === 'desc' ? '▼' : '▲' }}</span>
                                @else
                                    <span class="text-slate-300 group-hover/sort:text-slate-400 text-[10px]">⇅</span>
                                @endif
                            </a>
                        </th>
                        <th class="py-3 px-3.5">
                            <a href="{{ $getSortUrl('theme') }}" class="inline-flex items-center gap-1.5 hover:text-blue-600 transition group/sort" title="Klik untuk mengurutkan tema">
                                <span>Judul Tema Perbaikan</span>
                                @if($currentSort === 'theme')
                                    <span class="text-blue-600 font-black text-xs">{{ $currentDir === 'desc' ? '▼' : '▲' }}</span>
                                @else
                                    <span class="text-slate-300 group-hover/sort:text-slate-400 text-[10px]">⇅</span>
                                @endif
                            </a>
                        </th>
                        <th class="py-3 px-3.5">
                            <a href="{{ $getSortUrl('department') }}" class="inline-flex items-center gap-1.5 hover:text-blue-600 transition group/sort" title="Klik untuk mengurutkan departemen">
                                <span>Departemen & Tim</span>
                                @if($currentSort === 'department')
                                    <span class="text-blue-600 font-black text-xs">{{ $currentDir === 'desc' ? '▼' : '▲' }}</span>
                                @else
                                    <span class="text-slate-300 group-hover/sort:text-slate-400 text-[10px]">⇅</span>
                                @endif
                            </a>
                        </th>
                        <th class="py-3 px-3.5 text-center">
                            <a href="{{ $getSortUrl('status') }}" class="inline-flex items-center justify-center gap-1.5 hover:text-blue-600 transition group/sort" title="Klik untuk mengurutkan status">
                                <span>Status</span>
                                @if($currentSort === 'status')
                                    <span class="text-blue-600 font-black text-xs">{{ $currentDir === 'desc' ? '▼' : '▲' }}</span>
                                @else
                                    <span class="text-slate-300 group-hover/sort:text-slate-400 text-[10px]">⇅</span>
                                @endif
                            </a>
                        </th>
                        <th class="py-3 px-3.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($circles as $circle)
                        <tr class="hover:bg-slate-50/80 transition-colors group">
                            <!-- No -->
                            <td class="py-3 px-3.5 text-center text-xs font-bold text-slate-400">
                                {{ $loop->iteration }}
                            </td>

                            <!-- Kode & Circle -->
                            <td class="py-3 px-3.5 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-black uppercase tracking-wider bg-blue-100 text-blue-800 inline-block mb-1">
                                    {{ $circle->circle_code }}
                                </span>
                                @auth
                                    <a href="{{ route('qcc.circles.show', $circle) }}" class="font-bold text-slate-900 group-hover:text-blue-600 transition block text-sm">
                                        {{ $circle->circle_name }}
                                    </a>
                                @else
                                    <span class="font-bold text-slate-900 block text-sm" title="Login untuk melihat detail circle">
                                        {{ $circle->circle_name }}
                                    </span>
                                @endauth
                                @if($circle->sharepoint_url)
                                    <a href="{{ $circle->sharepoint_url }}" target="_blank" rel="noopener noreferrer" 
                                        class="inline-flex items-center gap-1 text-[11px] font-bold text-blue-600 hover:text-blue-800 hover:underline mt-0.5" title="Buka Folder SharePoint">
                                        <span>📁 SharePoint</span>
                                    </a>
                                @endif
                            </td>

                            <!-- Judul Tema -->
                            <td class="py-3 px-3.5 max-w-xs sm:max-w-sm">
                                <div class="font-medium text-slate-700 line-clamp-2 leading-relaxed" title="{{ $circle->theme_title }}">
                                    "{{ $circle->theme_title }}"
                                </div>
                            </td>

                            <!-- Departemen & Tim -->
                            <td class="py-3 px-3.5 whitespace-nowrap">
                                <span class="font-bold text-slate-800 text-xs block">
                                    {{ $circle->department->name ?? '-' }}
                                </span>
                                <div class="text-[11px] text-slate-500 flex items-center gap-1 mt-0.5">
                                    <svg class="w-3.5 h-3.5 text-slate-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                                    </svg>
                                    <span>{{ $circle->members_count ?? $circle->members->count() }} Anggota</span>
                                </div>
                                @if($circle->facilitator)
                                    <div class="text-[10px] text-slate-400 truncate max-w-[150px]" title="{{ $circle->facilitator->name }}">
                                        Fasilitator: {{ $circle->facilitator->name }}
                                    </div>
                                @endif
                            </td>

                            <!-- Status & Award -->
                            <td class="py-3 px-3.5 text-center whitespace-nowrap">
                                @if($circle->status === 'evaluating')
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-black uppercase tracking-wider bg-blue-100 text-blue-800 border border-blue-200 inline-flex items-center gap-1 shadow-2xs">
                                        <span class="w-1.5 h-1.5 rounded-full bg-blue-600 animate-pulse"></span>
                                        Evaluating
                                    </span>
                                @elseif($circle->status === 'evaluated')
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-black uppercase tracking-wider bg-emerald-100 text-emerald-800 border border-emerald-200 inline-flex items-center gap-1 shadow-2xs">
                                        <svg class="w-3 h-3 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                        Evaluated
                                    </span>
                                @elseif($circle->status === 'verified')
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-black uppercase tracking-wider bg-sky-100 text-sky-800 border border-sky-200">
                                        Verified
                                    </span>
                                @else
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-black uppercase tracking-wider bg-amber-100 text-amber-800 border border-amber-200">
                                        Submitted
                                    </span>
                                @endif

                                @if($circle->award_level && $circle->award_level !== 'Bronze')
                                    <div class="mt-1">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-gradient-to-r from-amber-400 to-amber-600 text-white shadow-2xs">
                                            ★ {{ $circle->award_level }}
                                        </span>
                                    </div>
                                @endif

                                @php
                                    $rowStageStatuses = $circle->getAttribute('stage_statuses') ?? [];
                                @endphp
                                @if(! empty($rowStageStatuses))
                                    <div class="mt-1.5 flex items-center justify-center gap-1 flex-wrap">
                                        @foreach(array_values($rowStageStatuses) as $idx => $st)
                                            @php
                                                $pillClass = match ($st['bucket']) {
                                                    'passed' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                                    'failed' => 'bg-rose-50 text-rose-700 border-rose-200',
                                                    'ready' => 'bg-sky-50 text-sky-700 border-sky-200',
                                                    default => 'bg-slate-100 text-slate-400 border-slate-200',
                                                };
                                                $pillIcon = match ($st['bucket']) {
                                                    'passed' => '✓',
                                                    'failed' => '✕',
                                                    'ready' => '●',
                                                    default => '🔒',
                                                };
                                                $statusText = match ($st['bucket']) {
                                                    'passed' => 'Lolos',
                                                    'failed' => 'Tidak Lolos',
                                                    'ready' => 'Siap Dinilai',
                                                    default => $st['lock_reason'] ?: 'Terkunci',
                                                };
                                                $scoreTip = (Auth::check() && $st['average'] !== null)
                                                    ? ' (Nilai: ' . number_format($st['average'], 2) . ')'
                                                    : '';
                                            @endphp
                                            <span class="px-1.5 py-0.5 rounded text-[9px] font-bold border {{ $pillClass }}"
                                                title="Tahap {{ $idx + 1 }} ({{ $st['stage_name'] }}): {{ $statusText }}{{ $scoreTip }}">
                                                T{{ $idx + 1 }} {{ $pillIcon }}
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>

                            <!-- Aksi -->
                            <td class="py-3 px-3.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    @auth
                                        <a href="{{ route('qcc.circles.show', $circle) }}" 
                                            class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition inline-flex items-center gap-1 shadow-2xs"
                                            title="Buka Detail Risalah">
                                            <span>Detail</span>
                                        </a>
                                    @else
                                        <a href="{{ route('login') }}" 
                                            class="px-2.5 py-1.5 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-400 hover:text-slate-600 border border-slate-200 font-bold text-xs transition inline-flex items-center gap-1 shadow-2xs"
                                            title="Masuk untuk melihat detail circle">
                                            <svg class="w-3 h-3 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                            <span>Detail</span>
                                        </a>
                                    @endauth

                                    @if(Auth::check() && (Auth::user()->role === 'admin' || Auth::user()->hasRole('admin')) && in_array($circle->status, ['verified', 'evaluating', 'evaluated']))
                                        <button type="button" 
                                            onclick="openShareModalForCircle(this)"
                                            data-id="{{ $circle->id }}"
                                            data-name="{{ $circle->circle_name }}"
                                            data-code="{{ $circle->circle_code }}"
                                            data-theme="{{ $circle->theme_title }}"
                                            data-stage-statuses="{{ json_encode($rowStageStatuses) }}"
                                            class="px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 font-bold text-xs transition inline-flex items-center gap-1 shadow-2xs"
                                            title="Buat Link & QR Code Penilaian Juri">
                                            <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/>
                                            </svg>
                                            <span class="hidden md:inline">QR & Link</span>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-12 px-4">
                                <svg class="w-12 h-12 text-slate-300 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                                <h3 class="text-base font-bold text-slate-700">Tidak ada data circle</h3>
                                <p class="text-xs text-slate-500 mt-1">Belum ada circle yang cocok dengan kriteria filter Anda.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

@if(Auth::check() && (Auth::user()->role === 'admin' || Auth::user()->hasRole('admin')))
<!-- Modal Admin: Bagikan Link & QR Code Penilaian -->
<div id="shareModal" onclick="if(event.target === this) closeShareModal()" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 hidden">
    <div class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl border border-slate-100 space-y-4 max-h-[92vh] overflow-y-auto">
        
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <div class="flex items-center gap-2.5">
                <div class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center text-base font-bold shadow-2xs">
                    📱
                </div>
                <div>
                    <h3 class="text-base font-bold text-slate-900">QR Code & Link Penilaian Juri</h3>
                    <p class="text-[11px] text-slate-500">Pilih tahap penilaian dan scan QR untuk langsung mengisi</p>
                </div>
            </div>
            <button type="button" onclick="closeShareModal()" class="text-slate-400 hover:text-slate-600 text-xl font-bold">&times;</button>
        </div>

        <!-- Target Circle Info -->
        <div class="p-3 bg-blue-50/70 border border-blue-100 rounded-2xl">
            <span class="text-[10px] font-bold text-blue-600 uppercase block tracking-wider">Target Circle:</span>
            <div id="share_circle_name" class="font-bold text-sm text-slate-900">Nama Circle</div>
            <div id="share_circle_theme" class="text-xs text-slate-600 italic">"Tema Inovasi"</div>
        </div>

        <!-- Setup Form: Tahap & Juri -->
        <div class="space-y-3 bg-slate-50 p-4 rounded-2xl border border-slate-200/70">
            <!-- 1. Setup Tahap yang Ditampilkan -->
            <div>
                <label class="block text-xs font-bold text-slate-700 uppercase mb-1">
                    Tahap yang Ditampilkan ke Juri:
                </label>
                <select id="share_stage_select" onchange="updateGeneratedShareUrl()" 
                    class="no-search w-full px-3 py-2 rounded-xl border border-slate-200 text-xs sm:text-sm bg-white font-semibold text-slate-800 focus:outline-none focus:border-blue-500">
                    <option value="" selected>-- Pilih Tahap Penilaian (Belum Dipilih) --</option>
                    @if(! ($sequentialStageEnabled ?? true))
                        <option value="all">Semua Tahap Penilaian (Lengkap)</option>
                    @endif
                    @foreach($criteriaStages as $cat)
                        <option value="{{ $cat->id }}" data-base-label="Tahap: {{ $cat->name }} (Bobot: {{ number_format($cat->weight_percentage, 0) }}%)">
                            Tahap: {{ $cat->name }} (Bobot: {{ number_format($cat->weight_percentage, 0) }}%)
                        </option>
                    @endforeach
                </select>
            </div>

            <!-- 2. Setup Juri Penerima (Bisa Multiple Juri) -->
            <div>
                <div class="flex items-center justify-between mb-1">
                    <label class="block text-xs font-bold text-slate-700 uppercase">
                        Ditujukan Khusus Juri (Bisa Pilih >1 Juri):
                    </label>
                    <button type="button" onclick="toggleAllShareJudges()" id="toggle_all_judges_btn" class="text-[10px] font-bold text-blue-600 hover:text-blue-800">
                        Pilih Semua
                    </button>
                </div>
                <div class="max-h-36 overflow-y-auto p-2 bg-white rounded-xl border border-slate-200 divide-y divide-slate-100">
                    @foreach($allJudges as $j)
                        <label class="flex items-center justify-between p-1.5 hover:bg-slate-50 rounded-lg cursor-pointer text-xs">
                            <div class="flex items-center gap-2">
                                <input type="checkbox" value="{{ $j->id }}" class="share-judge-cb rounded border-slate-300 text-blue-600 focus:ring-blue-500" onchange="updateGeneratedShareUrl()">
                                <span class="font-semibold text-slate-800">{{ $j->name }}</span>
                            </div>
                            <span class="text-[10px] text-slate-400 font-mono">{{ $j->nik ?? $j->role }}</span>
                        </label>
                    @endforeach
                </div>
                <p class="text-[10px] text-slate-500 mt-1">
                    💡 <em>Jika dipilih >1 juri atau dikosongkan, juri wajib memilih namanya sendiri saat membuka link / scan QR form penilaian.</em>
                </p>
            </div>
        </div>

        <!-- QR Code Display Box -->
        <div class="flex flex-col items-center justify-center p-4 bg-white rounded-2xl border border-slate-200/90 shadow-2xs">
            <!-- Placeholder saat tahap belum dipilih -->
            <div id="qr_placeholder_box" class="w-full py-8 px-4 flex flex-col items-center justify-center text-center rounded-xl border-2 border-dashed border-slate-200 bg-slate-50/70">
                <div class="w-12 h-12 rounded-2xl bg-slate-100 flex items-center justify-center text-slate-400 mb-2.5">
                    <svg class="w-6 h-6 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/>
                    </svg>
                </div>
                <p class="text-xs font-bold text-slate-700">QR Code Belum Dibuat</p>
                <p class="text-[11px] text-slate-400 mt-1 max-w-xs">Silakan pilih tahap penilaian di atas terlebih dahulu untuk membuat QR Code & link.</p>
            </div>

            <!-- Tampilan QR saat tahap sudah dipilih -->
            <div id="qr_ready_box" class="hidden flex-col items-center justify-center w-full">
                <div class="p-2.5 bg-white rounded-2xl border border-slate-100 shadow-md">
                    <img id="share_qr_image" src="" alt="QR Code Penilaian" class="w-44 h-44 sm:w-48 sm:h-48 rounded-xl object-contain">
                </div>
                <span class="text-[11px] font-semibold text-slate-500 mt-2.5 text-center flex items-center gap-1.5">
                    <svg class="w-4 h-4 text-emerald-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/>
                    </svg>
                    Arahkan kamera smartphone juri untuk scan langsung
                </span>
                <a id="download_qr_btn" href="" target="_blank" download="qr-penilaian-qcc.png" 
                    class="mt-1.5 text-xs font-bold text-blue-600 hover:text-blue-800 hover:underline inline-flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                    </svg>
                    Buka / Download Gambar QR
                </a>
            </div>
        </div>

        <!-- Link Preview Box -->
        <div>
            <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Link URL Penilaian:</label>
            <div class="flex items-center gap-2">
                <input type="text" id="share_url_display" readonly 
                    placeholder="Pilih tahap penilaian di atas terlebih dahulu..."
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-100 text-xs font-mono text-slate-800 select-all focus:outline-none">
                <button type="button" onclick="copyShareUrl()" id="copy_btn" 
                    class="px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs transition flex-shrink-0 shadow-sm flex items-center gap-1.5 disabled:opacity-50 disabled:cursor-not-allowed">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3"/>
                    </svg>
                    <span id="copy_btn_text">Salin Link</span>
                </button>
            </div>
        </div>

        <!-- Quick Share to WhatsApp -->
        <div class="pt-2 flex items-center gap-2">
            <button type="button" id="whatsapp_share_btn" onclick="shareToWhatsApp()" 
                class="w-full py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs sm:text-sm shadow-md shadow-emerald-600/20 transition flex items-center justify-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed">
                <svg class="w-4 h-4 fill-current" viewBox="0 0 24 24">
                    <path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.582 2.128 2.182-.573c.978.58 1.911.928 3.145.929 3.178 0 5.767-2.587 5.768-5.766.001-3.187-2.575-5.771-5.764-5.771zm3.392 8.244c-.144.405-.837.774-1.17.824-.299.045-.677.063-1.092-.069-.252-.08-.575-.187-.988-.365-1.739-.751-2.874-2.502-2.961-2.617-.087-.116-.708-.94-.708-1.793s.448-1.273.607-1.446c.159-.173.346-.217.462-.217l.332.007c.106.005.249-.04.39.298.144.347.491 1.2.534 1.287.043.087.072.188.014.304-.058.116-.087.188-.173.289l-.26.304c-.087.086-.177.18-.076.354.101.174.449.741.964 1.201.662.591 1.221.774 1.394.86s.274.072.376-.043c.101-.116.433-.506.549-.68.116-.173.231-.145.39-.087s1.011.477 1.184.564.289.13.332.202c.045.072.045.419-.099.824zm-3.423-14.416c-6.627 0-12 5.373-12 12 0 2.152.569 4.174 1.564 5.922l-1.564 5.706 5.86-1.538c1.705.932 3.659 1.472 5.74 1.472 6.627 0 12-5.373 12-12s-5.373-12-12-12z"/>
                </svg>
                <span>Bagikan ke WhatsApp</span>
            </button>
        </div>

    </div>
</div>

@push('scripts')
<script>
    let currentCircle = null;

    function resetShareModal() {
        const stageSelect = document.getElementById('share_stage_select');
        if (stageSelect) {
            if (stageSelect.tomselect) {
                stageSelect.tomselect.clear();
                stageSelect.tomselect.setValue('');
            }
            stageSelect.value = '';
        }

        document.querySelectorAll('.share-judge-cb').forEach(cb => cb.checked = false);
        const toggleBtn = document.getElementById('toggle_all_judges_btn');
        if (toggleBtn) toggleBtn.innerText = 'Pilih Semua';

        updateGeneratedShareUrl();
    }

    function openShareModalForCircle(btnOrId, name, code, theme) {
        let id = btnOrId;
        let stageStatuses = {};
        if (typeof btnOrId === 'object' && btnOrId !== null && btnOrId.dataset) {
            id = btnOrId.dataset.id;
            name = btnOrId.dataset.name;
            code = btnOrId.dataset.code;
            theme = btnOrId.dataset.theme;
            try {
                stageStatuses = JSON.parse(btnOrId.dataset.stageStatuses || '{}');
            } catch (e) {
                stageStatuses = {};
            }
        }
        currentCircle = { id, name, code, theme };
        const nameEl = document.getElementById('share_circle_name');
        const themeEl = document.getElementById('share_circle_theme');
        if (nameEl) nameEl.innerText = name + ' (' + code + ')';
        if (themeEl) themeEl.innerText = '"' + theme + '"';

        const stageSelect = document.getElementById('share_stage_select');
        if (stageSelect) {
            Array.from(stageSelect.options).forEach(opt => {
                if (!opt.value || opt.value === 'all') return;
                const baseLabel = opt.dataset.baseLabel || opt.textContent;
                const st = stageStatuses[opt.value];
                if (st && st.is_unlocked === false) {
                    opt.disabled = true;
                    opt.textContent = `${baseLabel} [🔒 ${st.lock_reason || 'Terkunci'}]`;
                } else {
                    opt.disabled = false;
                    opt.textContent = baseLabel;
                }
            });
            if (stageSelect.tomselect) {
                stageSelect.tomselect.sync();
            }
        }
        
        resetShareModal();

        const modal = document.getElementById('shareModal');
        if (modal) {
            modal.classList.remove('hidden');
            if (window.initSearchableSelects) window.initSearchableSelects(modal);
        }
    }

    function closeShareModal() {
        const modal = document.getElementById('shareModal');
        if (modal) modal.classList.add('hidden');
        resetShareModal();
    }

    function toggleAllShareJudges() {
        const cbs = document.querySelectorAll('.share-judge-cb');
        const anyUnchecked = Array.from(cbs).some(cb => !cb.checked);
        cbs.forEach(cb => cb.checked = anyUnchecked);
        const toggleBtn = document.getElementById('toggle_all_judges_btn');
        if (toggleBtn) toggleBtn.innerText = anyUnchecked ? 'Kosongkan Semua' : 'Pilih Semua';
        updateGeneratedShareUrl();
    }

    function updateGeneratedShareUrl() {
        if (!currentCircle) return;
        const stageVal = document.getElementById('share_stage_select').value;
        const qrPlaceholderBox = document.getElementById('qr_placeholder_box');
        const qrReadyBox = document.getElementById('qr_ready_box');
        const shareUrlInput = document.getElementById('share_url_display');
        const copyBtn = document.getElementById('copy_btn');
        const waBtn = document.getElementById('whatsapp_share_btn');
        const qrImg = document.getElementById('share_qr_image');
        const downloadQrBtn = document.getElementById('download_qr_btn');

        if (!stageVal) {
            // Tahap belum dipilih: sembunyikan QR & link
            if (qrPlaceholderBox) qrPlaceholderBox.classList.remove('hidden');
            if (qrReadyBox) {
                qrReadyBox.classList.add('hidden');
                qrReadyBox.classList.remove('flex');
            }
            if (shareUrlInput) {
                shareUrlInput.value = '';
                shareUrlInput.placeholder = 'Pilih tahap penilaian di atas terlebih dahulu...';
            }
            if (copyBtn) copyBtn.disabled = true;
            if (waBtn) waBtn.disabled = true;
            if (qrImg) qrImg.src = '';
            if (downloadQrBtn) downloadQrBtn.href = '#';
            return;
        }

        // Tahap sudah dipilih: buat link & QR
        if (qrPlaceholderBox) qrPlaceholderBox.classList.add('hidden');
        if (qrReadyBox) {
            qrReadyBox.classList.remove('hidden');
            qrReadyBox.classList.add('flex');
        }
        if (copyBtn) copyBtn.disabled = false;
        if (waBtn) waBtn.disabled = false;

        const checkedJudges = Array.from(document.querySelectorAll('.share-judge-cb:checked')).map(cb => cb.value);
        
        let url = new URL(window.location.origin + '/circles/' + currentCircle.id + '/assess');
        if (stageVal && stageVal !== 'all') {
            url.searchParams.set('category_id', stageVal);
        }
        if (checkedJudges.length > 0) {
            url.searchParams.set('judges', checkedJudges.join(','));
        }

        const fullUrl = url.toString();
        if (shareUrlInput) {
            shareUrlInput.value = fullUrl;
            shareUrlInput.placeholder = '';
        }
        
        // Update QR Code Image
        const qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=250x250&margin=10&data=' + encodeURIComponent(fullUrl);
        if (qrImg) qrImg.src = qrUrl;
        if (downloadQrBtn) downloadQrBtn.href = qrUrl;

        document.getElementById('copy_btn_text').innerText = 'Salin Link';
    }

    function copyShareUrl() {
        const input = document.getElementById('share_url_display');
        if (!input.value) return;
        input.select();
        input.setSelectionRange(0, 99999);
        navigator.clipboard.writeText(input.value).then(() => {
            document.getElementById('copy_btn_text').innerText = '✓ Tersalin!';
            setTimeout(() => {
                document.getElementById('copy_btn_text').innerText = 'Salin Link';
            }, 2500);
        });
    }

    function shareToWhatsApp() {
        if (!currentCircle) return;
        const url = document.getElementById('share_url_display').value;
        const stageSelect = document.getElementById('share_stage_select');
        if (!stageSelect || !stageSelect.value || !url) {
            alert('Silakan pilih tahap penilaian di atas terlebih dahulu!');
            return;
        }

        const stageName = (stageSelect.selectedIndex >= 0)
            ? stageSelect.options[stageSelect.selectedIndex].text
            : 'Semua Tahap Penilaian';
        
        const checkedJudges = Array.from(document.querySelectorAll('.share-judge-cb:checked'));
        let judgeName = 'Bapak/Ibu Dewan Juri';
        if (checkedJudges.length === 1) {
            judgeName = checkedJudges[0].closest('label').querySelector('.font-semibold').innerText;
        } else if (checkedJudges.length > 1) {
            judgeName = 'Bapak/Ibu Tim Juri (' + checkedJudges.length + ' Juri)';
        }

        const text = `*FORM PENILAIAN QCC {{ $activeYear ?? date('Y') }}*\n` +
            `Halo ${judgeName},\n` +
            `Berikut link penilaian untuk:\n` +
            `• *Circle:* ${currentCircle.name} (${currentCircle.code})\n` +
            `• *Tema:* ${currentCircle.theme}\n` +
            `• *Tahap:* ${stageName}\n\n` +
            `Silakan scan QR Code atau akses link di bawah ini:\n${url}`;

        window.open('https://api.whatsapp.com/send?text=' + encodeURIComponent(text), '_blank');
    }
</script>
@endif

@push('scripts')
<script>
    let chartsInitialized = false;
    let statusDonutChart = null;
    let deptBarChart = null;

    function toggleCharts() {
        const container = document.getElementById('chartsContainer');
        const chevron = document.getElementById('chartChevronIcon');

        if (!container) return;

        const isHidden = container.classList.contains('hidden');

        if (isHidden) {
            container.classList.remove('hidden');
            if (chevron) chevron.style.transform = 'rotate(180deg)';

            if (!chartsInitialized) {
                initCharts();
                chartsInitialized = true;
            } else {
                setTimeout(() => {
                    if (statusDonutChart) statusDonutChart.resize();
                    if (deptBarChart) deptBarChart.resize();
                }, 50);
            }
        } else {
            container.classList.add('hidden');
            if (chevron) chevron.style.transform = 'rotate(0deg)';
        }
    }

    function initCharts() {
        const donutCtx = document.getElementById('statusDonutChart');
        const barCtx = document.getElementById('deptBarChart');

        if (donutCtx && typeof Chart !== 'undefined') {
            const statusData = [
                {{ $stats['submitted'] }},
                {{ $stats['verified'] }},
                {{ $stats['evaluating'] }},
                {{ $stats['evaluated'] }}
            ];

            statusDonutChart = new Chart(donutCtx, {
                type: 'doughnut',
                data: {
                    labels: ['Submitted', 'Verified', 'Evaluating', 'Evaluated'],
                    datasets: [{
                        data: statusData,
                        backgroundColor: [
                            '#f59e0b',
                            '#0284c7',
                            '#2563eb',
                            '#10b981'
                        ],
                        hoverBackgroundColor: [
                            '#d97706',
                            '#0369a1',
                            '#1d4ed8',
                            '#059669'
                        ],
                        borderWidth: 3,
                        borderColor: '#ffffff',
                        hoverOffset: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '72%',
                    plugins: {
                        legend: {
                            display: false
                        },
                        tooltip: {
                            backgroundColor: '#0f172a',
                            titleFont: { size: 12, weight: 'bold', family: "'Plus Jakarta Sans', sans-serif" },
                            bodyFont: { size: 12, family: "'Plus Jakarta Sans', sans-serif" },
                            padding: 10,
                            cornerRadius: 10,
                            callbacks: {
                                label: function(context) {
                                    const val = context.raw || 0;
                                    const total = {{ $stats['total'] }};
                                    const pct = total > 0 ? Math.round((val / total) * 100) : 0;
                                    return ' ' + context.label + ': ' + val + ' Circle (' + pct + '%)';
                                }
                            }
                        }
                    }
                }
            });
        }

        if (barCtx && typeof Chart !== 'undefined') {
            const deptLabels = {!! json_encode($departmentStats->pluck('name')) !!};
            const deptCodes = {!! json_encode($departmentStats->pluck('code')) !!};
            const deptCounts = {!! json_encode($departmentStats->pluck('count')) !!};

            deptBarChart = new Chart(barCtx, {
                type: 'bar',
                data: {
                    labels: deptCodes,
                    datasets: [{
                        label: 'Jumlah Circle',
                        data: deptCounts,
                        backgroundColor: '#0055b8',
                        hoverBackgroundColor: '#004399',
                        borderRadius: 8,
                        borderSkipped: false,
                        maxBarThickness: 48
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        x: {
                            grid: {
                                display: false
                            },
                            ticks: {
                                maxRotation: 0,
                                minRotation: 0,
                                font: {
                                    size: 12,
                                    weight: '700',
                                    family: "'Plus Jakarta Sans', sans-serif"
                                },
                                color: '#334155'
                            }
                        },
                        y: {
                            beginAtZero: true,
                            ticks: {
                                precision: 0,
                                font: {
                                    size: 11,
                                    family: "'Plus Jakarta Sans', sans-serif"
                                },
                                color: '#94a3b8'
                            },
                            grid: {
                                color: '#f1f5f9'
                            }
                        }
                    },
                    plugins: {
                        legend: {
                            display: false
                        },
                        tooltip: {
                            backgroundColor: '#0f172a',
                            titleFont: { size: 12, weight: 'bold', family: "'Plus Jakarta Sans', sans-serif" },
                            bodyFont: { size: 12, family: "'Plus Jakarta Sans', sans-serif" },
                            padding: 10,
                            cornerRadius: 10,
                            callbacks: {
                                title: function(items) {
                                    const idx = items[0].dataIndex;
                                    return deptLabels[idx] + ' (' + deptCodes[idx] + ')';
                                },
                                label: function(context) {
                                    return ' ' + context.raw + ' Circle Mutu Terdaftar';
                                }
                            }
                        }
                    }
                }
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function() {
            if (!chartsInitialized) {
                initCharts();
                chartsInitialized = true;
            }
        });
    } else {
        initCharts();
        chartsInitialized = true;
    }
</script>
@endpush
@endsection
