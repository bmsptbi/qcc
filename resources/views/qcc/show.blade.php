@extends('layouts.app')

@section('title', 'Detail Risalah - ' . $circle->circle_name)

@push('styles')
<style>
    @page {
        margin: 0;
    }
    @media print {
        body {
            padding: 10mm 12mm !important;
        }
    }
</style>
@endpush

@section('content')
@php
    $isJudgeUnlocked = (bool) session('admin_unlocked_judges', false);
    $isSpiderScoresUnlocked = (bool) session('admin_unlocked_spider_scores', false);
@endphp
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">

    <!-- Breadcrumb & Top Actions -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4 print:hidden">
        <a href="{{ route('qcc.index') }}" class="inline-flex items-center gap-1.5 text-xs sm:text-sm font-semibold text-slate-600 hover:text-blue-600 transition">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
            </svg>
            Kembali ke Daftar
        </a>

        <div class="flex flex-wrap items-center gap-2">
            <!-- Unduh Format Excel (CSV) Button -->
            <a href="{{ route('qcc.circles.export', $circle) }}" class="px-3.5 py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-bold text-xs sm:text-sm border border-emerald-200 transition inline-flex items-center gap-1.5 shadow-2xs" title="Unduh Summary Matrix Penilaian Format Excel / CSV">
                <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <span>Unduh Excel (CSV)</span>
            </a>

            <!-- Share Assessment Link & QR Code Button (Only for Admin with Verified Circle) -->
            @if(Auth::check() && Auth::user()->role === 'admin' && in_array($circle->status, ['verified', 'evaluating', 'evaluated', 'awarded']))
                <button type="button" onclick="openShareModal()" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold text-xs sm:text-sm border border-slate-200 transition inline-flex items-center gap-1.5 shadow-2xs" title="Buat Link & QR Code Penilaian">
                    <svg class="w-4 h-4 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/>
                    </svg>
                    <span>Bagikan Link & QR</span>
                </button>
            @endif
        </div>
    </div>

    <!-- Main Header Card -->
    <div class="bg-white rounded-3xl p-6 sm:p-8 border border-slate-200/90 shadow-sm mb-6">
        <div class="flex flex-col md:flex-row md:items-start justify-between gap-4">
            <div class="space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="px-2.5 py-1 rounded-md text-xs font-black uppercase tracking-wider bg-blue-100 text-blue-800">
                        {{ $circle->circle_code }}
                    </span>
                </div>

                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">
                    {{ $circle->circle_name }}
                </h1>
                <p class="text-base sm:text-lg font-medium text-slate-700 leading-snug">
                    "{{ $circle->theme_title }}"
                </p>
            </div>

            <!-- Score Summary Card -->
            <div class="p-4 rounded-2xl bg-gradient-to-br from-slate-900 to-indigo-950 text-white text-center min-w-[150px] shadow-lg flex-shrink-0">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-300 block">Rata-rata Skor</span>
                <span class="text-3xl sm:text-4xl font-black text-amber-400 block my-1">
                    {{ number_format($circle->final_score ?? $calculatedFinalScore, 2) }}
                </span>
                <span class="text-[11px] font-semibold text-slate-300">
                    {{ count($allEvaluatingJudges) > 0 ? count($allEvaluatingJudges) . ' Juri Terlibat' : 'Belum Ada Penilaian' }}
                </span>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
        
        <!-- Left: Rekap Penilaian per Tahapan (2 Cols) -->
        <div class="lg:col-span-2 space-y-6">
            <!-- Rekap Penilaian per Tahapan (Per Stage Per Judge) -->
            <div class="bg-white rounded-3xl p-6 border border-slate-200/90 shadow-xs space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-3">
                    <div>
                        <h2 class="text-base font-bold text-slate-900 tracking-tight">Rekap Penilaian per Tahapan</h2>
                        <p class="text-xs text-slate-500">Penilaian dewan juri dipetakan secara khusus pada masing-masing tahapan</p>
                    </div>
                    <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-blue-50 text-blue-700 self-start sm:self-auto">
                        {{ collect($stagesMatrix)->filter(fn($s) => count($s['judges']) > 0)->count() }} dari {{ count($stagesMatrix) }} Tahap Dinilai
                    </span>
                </div>                <div class="space-y-2.5">
                    @foreach($stagesMatrix as $stageId => $stageData)
                        @php
                            $cat = $stageData['category'];
                            $stageJudges = $stageData['judges'];
                            $hasJudges = count($stageJudges) > 0;
                            $isUnlocked = $stageData['is_unlocked'] ?? true;
                            $passingStatus = $stageData['passing_status'] ?? 'not_assessed';
                            $passingType = $stageData['passing_type'] ?? 'score';
                            $passingTopN = $stageData['passing_top_n'] ?? null;
                            $minPassing = $stageData['min_passing_score'] ?? null;
                            $stageRank = $stageData['stage_rank'] ?? null;
                            $stageCohortTotal = $stageData['stage_cohort_total'] ?? null;
                        @endphp
                        <div class="p-3.5 sm:p-4 rounded-2xl border {{ $hasJudges ? 'border-slate-200/80 bg-slate-50/60' : ($isUnlocked ? 'border-dashed border-sky-200 bg-white' : 'border-dashed border-slate-200 bg-slate-50/40 opacity-85') }} flex flex-col sm:flex-row sm:items-center justify-between gap-3 transition hover:border-slate-300">
                            <div class="flex items-center gap-2.5 flex-wrap">
                                <span class="w-2.5 h-2.5 rounded-full shrink-0 {{ $passingStatus === 'passed' ? 'bg-emerald-500 ring-4 ring-emerald-100' : ($passingStatus === 'failed' ? 'bg-rose-500 ring-4 ring-rose-100' : ($isUnlocked ? 'bg-blue-500 ring-4 ring-blue-100' : 'bg-slate-300')) }}"></span>
                                <h3 class="font-bold text-sm text-slate-900">{{ $cat->name }}</h3>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-md bg-slate-100 text-slate-600">
                                    Bobot {{ number_format($stageData['weight'], 0) }}%
                                </span>
                                @if($passingType === 'top_n' && $passingTopN !== null)
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 border border-indigo-200/60">
                                        Top {{ $passingTopN }} Tertinggi
                                    </span>
                                @elseif($minPassing !== null)
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 border border-indigo-200/60">
                                        Min. Lolos: {{ number_format($minPassing, 2) }}
                                    </span>
                                @endif
                                @if($hasJudges && $passingStatus === 'passed')
                                    <span class="text-[10px] font-extrabold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-200">
                                        ✓ Lolos{{ $passingType === 'top_n' && $stageRank !== null ? " (#{$stageRank}/{$stageCohortTotal})" : '' }}
                                    </span>
                                @elseif($hasJudges && $passingStatus === 'failed')
                                    <span class="text-[10px] font-extrabold px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 border border-rose-200">
                                        ✕ Tidak Lolos{{ $passingType === 'top_n' && $stageRank !== null ? " (#{$stageRank}/{$stageCohortTotal})" : '' }}
                                    </span>
                                @endif
                                @if(!empty($stageData['adjustments']))
                                    <span class="text-[9px] font-bold uppercase text-emerald-800 bg-emerald-100 border border-emerald-300 px-1.5 py-0.5 rounded shadow-2xs" title="Menggunakan nilai {{ end($stageData['adjustments'])['name'] }}">
                                        {{ end($stageData['adjustments'])['name'] }}
                                    </span>
                                @endif
                            </div>

                            <div class="flex items-center gap-3 justify-between sm:justify-end">
                                @if($hasJudges)
                                    <div class="text-right">
                                        <span class="text-[10px] font-semibold text-slate-500 uppercase block leading-tight">Rata-rata Tahap</span>
                                        <span class="text-sm font-black {{ $passingStatus === 'failed' ? 'text-rose-600' : 'text-blue-700' }}">
                                            {{ number_format($stageData['stage_stats']['average'], 2) }}
                                            <span class="text-[10px] font-medium text-slate-400">/ 100</span>
                                        </span>
                                    </div>
                                    <div class="text-right pl-3 border-l border-slate-200">
                                        <span class="text-[10px] font-semibold text-slate-500 uppercase block leading-tight">Kontribusi</span>
                                        <span class="text-sm font-black text-emerald-700">
                                            +{{ number_format($stageData['stage_contribution'], 2) }}
                                        </span>
                                    </div>
                                @else
                                    <div class="flex flex-col items-end gap-1">
                                        <div class="flex items-center gap-2.5">
                                            @if($isUnlocked)
                                                <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-sky-50 text-sky-700 border border-sky-200">
                                                    Siap Dinilai
                                                </span>
                                                @if(Auth::check() && (Auth::user()->role === 'admin' || Auth::user()->hasRole('admin')) && in_array($circle->status, ['verified', 'evaluating', 'evaluated', 'awarded']))
                                                    <a href="{{ route('qcc.circles.assess', [$circle, 'category_id' => $cat->id]) }}" class="text-xs text-blue-600 hover:text-blue-800 font-bold hover:underline inline-flex items-center gap-1">
                                                        <span>Beri Nilai</span>
                                                        <span>&rarr;</span>
                                                    </a>
                                                @endif
                                            @else
                                                <span class="text-xs font-bold px-2.5 py-1 rounded-full bg-slate-100 text-slate-500 border border-slate-200 inline-flex items-center gap-1" title="{{ $stageData['lock_reason'] }}">
                                                    <span>🔒</span>
                                                    <span>Terkunci</span>
                                                </span>
                                            @endif
                                        </div>
                                        @if(! $isUnlocked && ! empty($stageData['lock_reason']))
                                            <span class="text-[10px] text-slate-400 text-right">{{ $stageData['lock_reason'] }}</span>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <!-- Right: Circle Members & Team Structure (1 Col) -->
        <div class="space-y-4">
            <!-- Fasilitator Pendamping -->
            <div class="bg-white rounded-2xl p-4 border border-slate-200/90 shadow-2xs flex items-center justify-between">
                <div class="flex items-center space-x-3">
                    <div class="w-9 h-9 rounded-xl bg-gradient-to-tr from-purple-100 to-indigo-100 text-purple-700 font-black text-sm flex items-center justify-center shadow-2xs">
                        {{ strtoupper(substr($circle->facilitator->name ?? 'F', 0, 1)) }}
                    </div>
                    <div>
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block leading-tight">Fasilitator Pendamping</span>
                        <div class="font-extrabold text-xs sm:text-sm text-slate-900">{{ $circle->facilitator->name ?? 'Belum Ditentukan' }}</div>
                    </div>
                </div>
                <span class="px-2.5 py-1 rounded-md text-[10px] font-bold uppercase tracking-wider bg-purple-100 text-purple-800">
                    Fasilitator
                </span>
            </div>

            <div class="bg-white rounded-3xl p-6 border border-slate-200/90 shadow-xs">
                <h2 class="text-base font-bold text-slate-900 tracking-tight mb-4 flex items-center gap-2">
                    <svg class="w-4 h-4 text-blue-600" fill="currentColor" viewBox="0 0 20 20">
                        <path d="M9 6a3 3 0 11-6 0 3 3 0 016 0zM17 6a3 3 0 11-6 0 3 3 0 016 0zM12.93 17c.046-.327.07-.66.07-1a6.97 6.97 0 00-1.5-4.33A5 5 0 0119 16v1h-6.07zM6 11a5 5 0 015 5v1H1v-1a5 5 0 015-5z"/>
                    </svg>
                    Susunan Anggota Circle
                </h2>

                <div class="space-y-3">
                    @forelse($circle->members as $member)
                        <div class="flex items-center justify-between p-2.5 rounded-xl hover:bg-slate-50 transition border border-transparent hover:border-slate-100">
                            <div class="flex items-center space-x-2.5">
                                <div class="w-8 h-8 rounded-full bg-gradient-to-tr from-slate-200 to-slate-300 text-slate-700 font-bold text-xs flex items-center justify-center">
                                    {{ strtoupper(substr($member->name, 0, 1)) }}
                                </div>
                                <div>
                                    <div class="font-bold text-xs sm:text-sm text-slate-800">{{ $member->name }}</div>
                                    <div class="text-[10px] text-slate-400 font-medium">NIK: {{ $member->nik }}</div>
                                </div>
                            </div>

                            <span class="px-2 py-0.5 rounded-md text-[10px] font-bold uppercase tracking-wider {{ $member->role === 'leader' ? 'bg-amber-100 text-amber-800' : ($member->role === 'secretary' ? 'bg-indigo-100 text-indigo-800' : 'bg-slate-100 text-slate-600') }}">
                                {{ $member->role }}
                            </span>
                        </div>
                    @empty
                        <div class="text-center py-4 text-slate-400 text-xs">
                            Belum ada daftar anggota.
                        </div>
                    @endforelse
                </div>
            </div>

            <!-- SharePoint Folder & Documents -->
            <div class="bg-white rounded-3xl p-6 border border-slate-200/90 shadow-xs space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-bold text-slate-900 tracking-tight flex items-center gap-2">
                        <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z"/>
                        </svg>
                        <span>Dokumen & Risalah SharePoint</span>
                    </h2>
                </div>

                @if($circle->sharepoint_url)
                    <div class="p-4 rounded-2xl bg-gradient-to-br from-blue-50/60 to-indigo-50/40 border border-blue-100 flex flex-col gap-3">
                        <div class="flex items-start gap-3">
                            <div class="w-10 h-10 rounded-xl bg-blue-600 text-white flex items-center justify-center flex-shrink-0 shadow-sm shadow-blue-500/20">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 15a4 4 0 004 4h9a5 5 0 10-.1-9.999 5.002 5.002 0 10-9.78 2.096A4.001 4.001 0 003 15z"/>
                                </svg>
                            </div>
                            <div class="flex-1 min-w-0">
                                <span class="text-xs font-bold text-slate-800 block truncate">Folder Dokumen Circle</span>
                                <span class="text-[11px] text-slate-500 leading-tight block mt-0.5">
                                    Akses file risalah 8 langkah, slide presentasi, dan berkas pendukung resmi.
                                </span>
                            </div>
                        </div>

                        <div class="pt-1 flex items-center gap-2">
                            <a href="{{ $circle->sharepoint_url }}" target="_blank" rel="noopener noreferrer"
                                class="flex-1 py-2.5 px-3.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs shadow-sm transition inline-flex items-center justify-center gap-1.5">
                                <span>Buka Folder SharePoint</span>
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                                </svg>
                            </a>
                            <button type="button" onclick="copySharePointUrl('{{ addslashes($circle->sharepoint_url) }}', this)"
                                class="p-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 transition text-xs font-semibold" title="Salin Tautan">
                                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3"/>
                                </svg>
                            </button>
                        </div>
                    </div>
                @else
                    <div class="p-4 rounded-2xl bg-slate-50 border border-slate-100 text-center">
                        <div class="w-9 h-9 rounded-xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-2">
                            <svg class="w-5 h-5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z"/>
                            </svg>
                        </div>
                        <p class="text-xs font-semibold text-slate-600">Link Folder SharePoint Belum Ada</p>
                        <p class="text-[11px] text-slate-400 mt-0.5">Tautan folder dokumen risalah belum ditambahkan untuk circle ini.</p>
                        @if(Auth::check() && Auth::user()->role === 'admin')
                            <a href="{{ route('admin.circles.edit', $circle) }}" class="mt-2.5 inline-flex items-center gap-1 text-xs font-bold text-blue-600 hover:text-blue-800 hover:underline">
                                <span>+ Tambahkan Link Sekarang</span>
                            </a>
                        @endif
                    </div>
                @endif
            </div>
        </div>

    </div>

    <!-- Summary & Matriks Penilaian Dewan Juri per Tahap (Format Excel Mockup) -->
    @auth
    <div class="bg-white rounded-3xl p-5 sm:p-6 border border-slate-200/90 shadow-xs mb-8 space-y-4">
        <!-- Top Row: Title & Nilai Keseluruhan -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-3">
            <div>
                <h2 class="text-base sm:text-lg font-extrabold text-slate-900 tracking-tight flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-blue-600"></span>
                    Summary & Matriks Penilaian Dewan Juri per Tahap
                </h2>
                <p class="text-xs text-slate-500 mt-0.5 print:hidden">
                    Tampilan butir kriteria penilaian, skor masing-masing dewan juri per tahap, statistik deviasi, dan nilai tertimbang.
                </p>
                <p class="hidden print:block text-xs text-slate-500 mt-0.5">
                    Rekap nilai rata-rata seluruh dewan juri per butir kriteria dan nilai tertimbang tiap tahap.
                </p>
            </div>

            @php
                $hasAnyAssessedStage = collect($stagesMatrix)->contains(fn ($s) => count($s['judges']) > 0);
            @endphp
            <div class="flex items-center gap-2.5 flex-wrap self-start sm:self-auto flex-shrink-0">
                @if($hasAnyAssessedStage)
                    <button type="button" onclick="openStageSpiderChartModal('all')"
                            class="print:hidden px-3 py-1.5 rounded-xl bg-sky-50 hover:bg-sky-100 text-sky-700 border border-sky-200 font-bold text-xs transition inline-flex items-center gap-1.5 shadow-2xs"
                            title="Tampilkan Spider Chart Rata-rata Kategori Kriteria Seluruh Tahap">
                        <svg class="w-3.5 h-3.5 text-sky-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3l8 4.5v9L12 21l-8-4.5v-9L12 3z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 12l8-4.5M12 12v9M12 12L4 7.5" />
                        </svg>
                        Spider Chart
                    </button>
                @endif

                <!-- Nilai Keseluruhan di Header -->
                <div class="flex items-center gap-2 px-3 py-1.5 rounded-xl bg-slate-900 text-white shadow-xs border border-slate-800">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-300">Nilai Keseluruhan:</span>
                    <span class="px-2.5 py-0.5 bg-yellow-300 border border-yellow-400 font-mono font-black text-slate-950 text-sm sm:text-base rounded shadow-2xs" title="Total Nilai Akhir Keseluruhan Circle">
                        {{ number_format($circle->final_score ?? $calculatedFinalScore, 4) }}
                    </span>
                </div>
            </div>
        </div>

        <!-- Controls Row: Stage Navigation Tabs & Action Buttons -->
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-2.5 print:hidden">
            <!-- Stage Navigation Tabs -->
            <div class="flex items-center gap-1.5 overflow-x-auto pb-1 md:pb-0 text-xs font-bold scrollbar-none">
                <button type="button" onclick="selectMatrixStageTab('all')" data-tab-id="all" data-stage-name="Semua Tahap Penilaian"
                    class="matrix-tab-btn px-3 py-1.5 rounded-lg bg-blue-600 text-white transition shadow-2xs whitespace-nowrap">
                    Semua Tahap Penilaian
                </button>
                @foreach($stagesMatrix as $stageId => $stageData)
                    <button type="button" onclick="selectMatrixStageTab('{{ $stageId }}')" data-tab-id="{{ $stageId }}" data-stage-name="{{ $stageData['category']->name }}"
                        class="matrix-tab-btn px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200 transition whitespace-nowrap">
                        {{ $stageData['category']->name }} ({{ number_format($stageData['weight'], 0) }}%)
                    </button>
                @endforeach
            </div>

            <!-- Action Buttons Toolbar (Icon Only for Compact & Mobile Friendly Layout) -->
            <div class="flex items-center gap-1.5 sm:gap-2 flex-shrink-0 self-start md:self-auto">
                @if(Auth::check() && (Auth::user()->role === 'admin' || Auth::user()->hasRole('admin')))
                    <!-- Tombol Hapus Penilaian (Hanya untuk Admin) -->
                    <button type="button" onclick="openDeleteAssessmentModal()" id="btn_delete_assessments"
                        class="p-2 sm:p-2.5 rounded-xl bg-white hover:bg-rose-50 text-slate-600 hover:text-rose-600 border border-slate-200 hover:border-rose-300 transition inline-flex items-center justify-center shadow-2xs group"
                        title="Hapus Penilaian Dewan Juri (Verifikasi Password Admin)"
                        aria-label="Hapus Penilaian">
                        <svg class="w-4 h-4 text-slate-500 group-hover:text-rose-600 transition" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                        </svg>
                    </button>

                    <!-- Tombol Tampilkan / Sembunyikan Nama Juri (Hanya untuk Admin) -->
                    <button type="button" onclick="handleToggleJudgeNames()" id="btn_toggle_judge_names"
                        class="p-2 sm:p-2.5 rounded-xl {{ $isJudgeUnlocked ? 'bg-amber-100 hover:bg-amber-200 text-amber-900 border-amber-300' : 'bg-white hover:bg-slate-100 text-slate-700 border-slate-200' }} border transition inline-flex items-center justify-center shadow-2xs"
                        title="{{ $isJudgeUnlocked ? 'Sembunyikan Nama Juri' : 'Tampilkan Nama Juri (Verifikasi Password Admin)' }}"
                        aria-label="{{ $isJudgeUnlocked ? 'Sembunyikan Nama Juri' : 'Tampilkan Nama Juri' }}">
                        <svg class="w-4 h-4 {{ $isJudgeUnlocked ? 'text-amber-700' : 'text-slate-600' }}" id="icon_toggle_judge_names" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            @if($isJudgeUnlocked)
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                            @else
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                            @endif
                        </svg>
                    </button>
                @endif

                <!-- Global Toggle Expand/Collapse Semua Detail Butir -->
                <button type="button" onclick="toggleAllCriteriaDetails()" id="btn_toggle_all_details" 
                    class="p-2 sm:p-2.5 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 transition inline-flex items-center justify-center shadow-2xs"
                    title="Sembunyikan / Buka Semua Detail Kriteria"
                    aria-label="Toggle Detail Kriteria">
                    <svg class="w-4 h-4 text-slate-600 transition-transform duration-200" id="icon_toggle_all" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                </button>

                <!-- Unduh Excel (CSV) -->
                <a href="{{ route('qcc.circles.export', $circle) }}" 
                    class="p-2 sm:p-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white shadow-xs transition inline-flex items-center justify-center"
                    title="Unduh Excel (CSV)"
                    aria-label="Unduh Excel">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                </a>

                <!-- Print Button -->
                <button type="button" onclick="printSummaryMatrixPdf()" 
                    class="p-2 sm:p-2.5 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 transition inline-flex items-center justify-center shadow-2xs"
                    title="Cetak Halaman"
                    aria-label="Cetak Halaman">
                    <svg class="w-4 h-4 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                    </svg>
                </button>
            </div>
        </div>

        <!-- Stage Panels Loop -->
        <div class="space-y-8">
            @foreach($stagesMatrix as $stageId => $stageData)
                @php
                    $cat = $stageData['category'];
                    $stageJudges = $stageData['judges'];
                    $hasJudges = count($stageJudges) > 0;
                @endphp
                <div id="stage_matrix_panel_{{ $stageId }}" class="stage-matrix-panel space-y-4" data-stage-id="{{ $stageId }}">
                    
                    <!-- Excel-Like Top Banner -->
                    <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/90 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="flex flex-wrap items-center gap-2.5">
                            <span class="text-xs uppercase font-extrabold tracking-wider text-slate-400">Team:</span>
                            <span class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">{{ $circle->circle_name }}</span>
                            <span class="px-2.5 py-1 rounded-lg text-xs font-bold bg-blue-100 text-blue-800">
                                {{ $cat->name }}
                            </span>
                            <span class="text-xs font-semibold text-slate-500">
                                (Bobot Tahap: {{ number_format($stageData['weight'], 0) }}%)
                            </span>
                        </div>

                        <!-- Right: Chart Button, Toggle Detail Button & Nilai Tertimbang Tahap Tersebut -->
                        <div class="flex items-center gap-2.5 self-start sm:self-auto flex-wrap">
                            @if($hasJudges)
                                <button type="button" onclick="openStageSpiderChartModal('{{ $stageId }}')"
                                    class="px-3 py-1.5 rounded-xl bg-sky-50 hover:bg-sky-100 text-sky-700 font-bold text-xs border border-sky-200 transition inline-flex items-center gap-1.5 shadow-2xs print:hidden"
                                    title="Lihat Spider Chart Rata-rata per Kategori Kriteria">
                                    <svg class="w-3.5 h-3.5 text-sky-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 2l7 4v8l-7 4-7-4V6l7-4zM12 2v20M5 6l14 8M19 6L5 14"/>
                                    </svg>
                                    <span>Spider Chart</span>
                                </button>

                                <button type="button" onclick="openStageChartModal('{{ $stageId }}')"
                                    class="px-3 py-1.5 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold text-xs border border-indigo-200 transition inline-flex items-center gap-1.5 shadow-2xs print:hidden"
                                    title="Lihat Grafik Line Linearitas Penilaian Dewan Juri">
                                    <svg class="w-3.5 h-3.5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z"/>
                                    </svg>
                                    <span>Chart</span>
                                </button>

                                <button type="button" onclick="toggleStageCriteria('{{ $stageId }}')" id="btn_toggle_{{ $stageId }}" 
                                    class="px-3 py-1.5 rounded-xl bg-white hover:bg-slate-100 text-slate-700 font-bold text-xs border border-slate-200 transition inline-flex items-center gap-1.5 shadow-2xs print:hidden">
                                    <svg class="w-3.5 h-3.5 text-slate-500 transition-transform duration-200" id="icon_toggle_{{ $stageId }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                    </svg>
                                    <span id="text_toggle_{{ $stageId }}">Sembunyikan Detail</span>
                                </button>
                            @endif

                            <div class="flex items-center gap-2 pl-1">
                                <!-- Teks Nilai Tertimbang & Tanda Adjustment di bawahnya -->
                                <div class="flex flex-col items-end justify-center">
                                    <span class="text-[11px] sm:text-xs font-black uppercase tracking-wider text-slate-500 leading-tight">
                                        Nilai Tertimbang:
                                    </span>
                                    @if(!empty($stageData['adjustments']))
                                        <span class="text-[9px] font-black uppercase text-emerald-800 bg-emerald-100 border border-emerald-300 px-1.5 py-0.5 rounded mt-0.5 shadow-2xs leading-none" title="Nilai tahap ini menggunakan hasil {{ end($stageData['adjustments'])['name'] }} karena deviasi awal melebihi {{ number_format($stageData['max_deviation_threshold'], 0) }}%">
                                            {{ end($stageData['adjustments'])['name'] }}
                                        </span>
                                    @endif
                                </div>

                                <!-- Box Skor Tertimbang & Nilai Sesuai Bobot (Font Lebih Kecil) -->
                                <div class="flex flex-col items-center justify-center">
                                    <span class="px-3 py-1 bg-yellow-300 border border-yellow-400 font-mono font-black text-slate-950 text-base sm:text-lg rounded-md shadow-2xs tracking-wide leading-tight" title="Nilai Rata-rata Tertimbang Tahap Ini (Skala 0 - 100)">
                                        {{ $stageData['stage_stats']['average'] !== null ? number_format($stageData['stage_stats']['average'], 2) : '-' }}
                                    </span>
                                    <span class="text-[10px] font-bold text-slate-500 font-mono mt-0.5 leading-none" title="Nilai Sesuai Bobot Tahap ({{ number_format($stageData['weight'], 0) }}%) = {{ number_format($stageData['stage_stats']['average'], 2) }} × {{ number_format($stageData['weight'], 0) }}%">
                                        Bobot: {{ number_format($stageData['stage_contribution'], 4) }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    @if($hasJudges)
                        <!-- Table Content (Item | Judges | Max | Min | Range | Average | Deviasi Max | Deviasi Min | Deviasi) -->
                        <div class="overflow-x-auto print:overflow-visible border border-slate-200 rounded-2xl shadow-2xs bg-white">
                            <table class="w-full text-left text-xs border-collapse min-w-[950px] print:min-w-0 print:w-full">
                                <thead>
                                    <!-- Table Column Headers -->
                                    <tr class="bg-slate-100 border-b border-slate-200 text-slate-700 text-[11px] font-bold uppercase tracking-wider">
                                        <th class="p-3 sticky left-0 print:static bg-slate-100 z-10 border-r border-slate-200">
                                            Item Penilaian
                                        </th>
                                        @foreach($stageJudges as $judge)
                                            <th class="p-3 text-center border-r border-slate-200 whitespace-nowrap font-bold print:hidden">
                                                <span class="judge-anon-name {{ $isJudgeUnlocked ? 'hidden' : '' }}">Juri {{ $loop->iteration }}</span>
                                                <span class="judge-real-name {{ $isJudgeUnlocked ? '' : 'hidden' }}">{{ $judge->name }}</span>
                                            </th>
                                        @endforeach
                                        <th class="p-3 text-center border-r border-slate-200 print:hidden">Max</th>
                                        <th class="p-3 text-center border-r border-slate-200 print:hidden">Min</th>
                                        <th class="p-3 text-center border-r border-slate-200 print:hidden">Range</th>
                                        <th class="p-3 text-center bg-blue-100/80 text-blue-900 border-r border-slate-200 print:border-r-0 print:w-32">Average</th>
                                        <th class="p-3 text-center border-r border-slate-200 print:hidden">Deviasi Max</th>
                                        <th class="p-3 text-center border-r border-slate-200 print:hidden">Deviasi Min</th>
                                        <th class="p-3 text-center bg-purple-100/80 text-purple-900 print:hidden">Deviasi (%)</th>
                                    </tr>

                                    <!-- Row(s): Adjustment jika Deviasi > Batas Maksimum (Urutan: Final di paling atas, bertahap ke Nilai Tertimbang di bawah) -->
                                    @if(!empty($stageData['adjustments']))
                                        @foreach(array_reverse($stageData['adjustments']) as $adj)
                                            <tr class="{{ $adj['is_final'] ? 'bg-emerald-50/70 border-b-2 border-emerald-200 text-slate-900' : 'bg-amber-50/50 border-b border-slate-200 text-slate-800 print:hidden' }} font-bold">
                                                <th class="p-3 font-black text-xs text-slate-900 sticky left-0 print:static {{ $adj['is_final'] ? 'bg-emerald-50/95' : 'bg-amber-50/95' }} z-10 border-r border-slate-200">
                                                    <div class="flex items-center justify-between gap-1.5">
                                                        <span class="{{ $adj['is_final'] ? 'text-emerald-950' : 'text-slate-900' }}">{{ $adj['name'] }}</span>
                                                        @if($adj['is_final'])
                                                            <span class="text-[9px] px-1.5 py-0.5 rounded bg-emerald-600 text-white font-extrabold uppercase tracking-wider shadow-2xs">FINAL</span>
                                                        @else
                                                            <span class="text-[9px] px-1.5 py-0.5 rounded bg-rose-100 text-rose-800 font-bold uppercase tracking-wider">&gt; {{ number_format($stageData['max_deviation_threshold'], 0) }}%</span>
                                                        @endif
                                                    </div>
                                                </th>
                                                @foreach($stageJudges as $judge)
                                                    @php
                                                        $isTarget = ($adj['target_judge_id'] == $judge->id);
                                                    @endphp
                                                    <th class="p-2.5 text-center font-black text-sm border-r border-slate-200/80 print:hidden">
                                                        @if($isTarget)
                                                            <div class="inline-flex flex-col items-center justify-center">
                                                                <span class="px-2 py-0.5 bg-amber-200/90 border border-amber-400 text-amber-950 rounded shadow-2xs font-mono font-black" title="Skor juri ini dikalibrasi dari {{ number_format($adj['replaced_score'], 2) }} ke {{ number_format($adj['new_score'], 2) }} (Average sebelumnya)">
                                                                    {{ number_format($adj['judge_scores'][$judge->id], 2) }}
                                                                </span>
                                                                <span class="text-[9px] text-slate-400 font-semibold line-through">
                                                                    {{ number_format($adj['replaced_score'], 2) }}
                                                                </span>
                                                            </div>
                                                        @else
                                                            <span class="text-blue-800">
                                                                {{ isset($adj['judge_scores'][$judge->id]) ? number_format($adj['judge_scores'][$judge->id], 2) : '-' }}
                                                            </span>
                                                        @endif
                                                    </th>
                                                @endforeach
                                                <th class="p-3 text-center font-bold text-slate-700 bg-slate-100/60 border-r border-slate-200/80 print:hidden">
                                                    {{ $adj['stats']['max'] !== null ? number_format($adj['stats']['max'], 2) : '-' }}
                                                </th>
                                                <th class="p-3 text-center font-bold text-slate-700 bg-slate-100/60 border-r border-slate-200/80 print:hidden">
                                                    {{ $adj['stats']['min'] !== null ? number_format($adj['stats']['min'], 2) : '-' }}
                                                </th>
                                                <th class="p-3 text-center font-bold text-slate-700 bg-slate-100/60 border-r border-slate-200/80 print:hidden">
                                                    {{ $adj['stats']['range'] !== null ? number_format($adj['stats']['range'], 2) : '-' }}
                                                </th>
                                                <th class="p-3 text-center font-black text-sm {{ $adj['is_final'] ? 'text-emerald-950 bg-emerald-200/70' : 'text-blue-900 bg-blue-100/70' }} border-r border-slate-200/80 print:border-r-0">
                                                    {{ $adj['stats']['average'] !== null ? number_format($adj['stats']['average'], 2) : '-' }}
                                                </th>
                                                <th class="p-3 text-center font-bold text-slate-700 bg-slate-100/60 border-r border-slate-200/80 print:hidden">
                                                    {{ $adj['stats']['deviasi_max'] !== null ? number_format($adj['stats']['deviasi_max'], 2) : '-' }}
                                                </th>
                                                <th class="p-3 text-center font-bold text-slate-700 bg-slate-100/60 border-r border-slate-200/80 print:hidden">
                                                    {{ $adj['stats']['deviasi_min'] !== null ? number_format($adj['stats']['deviasi_min'], 2) : '-' }}
                                                </th>
                                                <th class="p-3 text-center font-black {{ $adj['stats']['deviasi'] > $stageData['max_deviation_threshold'] ? 'text-rose-700 bg-rose-100/80' : 'text-emerald-800 bg-emerald-100/80' }} print:hidden">
                                                    {{ $adj['stats']['deviasi'] !== null ? number_format($adj['stats']['deviasi'], 2) . '%' : '-' }}
                                                </th>
                                            </tr>
                                        @endforeach
                                    @endif

                                    <!-- Row: Nilai Tertimbang (Summary Row Tahap Ini) -->
                                    @php
                                        $rawStats = $stageData['raw_stage_stats'] ?? $stageData['stage_stats'];
                                        $hasAdj = !empty($stageData['adjustments']);
                                    @endphp
                                    <tr class="{{ $hasAdj ? 'bg-slate-50/80 border-b-2 border-slate-200 text-slate-600' : 'bg-amber-50/80 border-b-2 border-slate-200 text-slate-900' }} font-bold">
                                        <th class="p-3 font-black text-xs text-slate-900 sticky left-0 print:static {{ $hasAdj ? 'bg-slate-50/95' : 'bg-amber-50/95' }} z-10 border-r border-slate-200">
                                            <div class="flex items-center justify-between gap-1.5">
                                                <span>Nilai Tertimbang</span>
                                                @if($hasAdj)
                                                    <span class="text-[9px] px-1.5 py-0.5 rounded bg-slate-200 text-slate-700 font-semibold uppercase">Awal</span>
                                                @else
                                                    <span class="text-[9px] px-1.5 py-0.5 rounded bg-amber-200/70 text-amber-900 font-semibold uppercase">Summary</span>
                                                @endif
                                            </div>
                                        </th>
                                        @foreach($stageJudges as $judge)
                                            <th class="p-3 text-center font-black text-sm {{ $hasAdj ? 'text-slate-600' : 'text-blue-800' }} border-r border-slate-200/80 print:hidden">
                                                {{ $stageData['judge_stage_scores'][$judge->id] ?? '-' }}
                                            </th>
                                        @endforeach
                                        <th class="p-3 text-center font-bold text-slate-700 bg-slate-100/60 border-r border-slate-200/80 print:hidden">
                                            {{ $rawStats['max'] !== null ? number_format($rawStats['max'], 2) : '-' }}
                                        </th>
                                        <th class="p-3 text-center font-bold text-slate-700 bg-slate-100/60 border-r border-slate-200/80 print:hidden">
                                            {{ $rawStats['min'] !== null ? number_format($rawStats['min'], 2) : '-' }}
                                        </th>
                                        <th class="p-3 text-center font-bold text-slate-700 bg-slate-100/60 border-r border-slate-200/80 print:hidden">
                                            {{ $rawStats['range'] !== null ? number_format($rawStats['range'], 2) : '-' }}
                                        </th>
                                        <th class="p-3 text-center font-black text-sm {{ $hasAdj ? 'text-slate-700 bg-slate-100/80' : 'text-blue-900 bg-blue-100/70' }} border-r border-slate-200/80 print:border-r-0">
                                            {{ $rawStats['average'] !== null ? number_format($rawStats['average'], 2) : '-' }}
                                        </th>
                                        <th class="p-3 text-center font-bold text-slate-700 bg-slate-100/60 border-r border-slate-200/80 print:hidden">
                                            {{ $rawStats['deviasi_max'] !== null ? number_format($rawStats['deviasi_max'], 2) : '-' }}
                                        </th>
                                        <th class="p-3 text-center font-bold text-slate-700 bg-slate-100/60 border-r border-slate-200/80 print:hidden">
                                            {{ $rawStats['deviasi_min'] !== null ? number_format($rawStats['deviasi_min'], 2) : '-' }}
                                        </th>
                                        <th class="p-3 text-center font-black {{ ($rawStats['deviasi'] !== null && $rawStats['deviasi'] > $stageData['max_deviation_threshold']) ? 'text-rose-700 bg-rose-100/80' : 'text-purple-900 bg-purple-100/70' }} print:hidden" title="{{ ($rawStats['deviasi'] !== null && $rawStats['deviasi'] > $stageData['max_deviation_threshold']) ? 'Deviasi melebihi batas ' . number_format($stageData['max_deviation_threshold'], 0) . '%' : '' }}">
                                            {{ $rawStats['deviasi'] !== null ? number_format($rawStats['deviasi'], 2) . '%' : '-' }}
                                        </th>
                                    </tr>
                                </thead>
                                
                                <!-- Detail Butir Kriteria (Bisa di Expand / Hide) -->
                                <tbody id="criteria_tbody_{{ $stageId }}" class="stage-criteria-tbody divide-y divide-slate-100 print:!table-row-group">
                                    @foreach($stageData['criteria_rows'] as $row)
                                        @php
                                            $crit = $row['criterion'];
                                            $stats = $row['stats'];
                                        @endphp
                                        <tr class="hover:bg-slate-50/80 transition even:bg-slate-50/30 print:break-inside-avoid">
                                            <td class="p-3 font-semibold text-slate-900 sticky left-0 print:static bg-white group-hover:bg-slate-50 border-r border-slate-200">
                                                <div class="flex items-center gap-1.5">
                                                    @if($crit->code)
                                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-mono font-bold bg-slate-100 text-slate-700 flex-shrink-0">
                                                            {{ $crit->code }}
                                                        </span>
                                                    @endif
                                                    <span class="line-clamp-2 print:line-clamp-none" title="{{ $crit->title }}">{{ $crit->title }}</span>
                                                    @if($crit->criterion_category)
                                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-sky-50 text-sky-700 border border-sky-200/70 flex-shrink-0">
                                                            {{ $crit->criterion_category }}
                                                        </span>
                                                    @endif
                                                </div>
                                            </td>
                                            @foreach($stageJudges as $judge)
                                                @php
                                                    $sc = $row['scores_by_judge'][$judge->id] ?? null;
                                                @endphp
                                                <td class="p-3 text-center font-bold text-slate-800 border-r border-slate-100 print:hidden">
                                                    {{ $sc !== null ? rtrim(rtrim(number_format($sc, 2, '.', ''), '0'), '.') : '-' }}
                                                </td>
                                            @endforeach
                                            <td class="p-3 text-center text-slate-600 font-medium bg-slate-50/50 border-r border-slate-100 print:hidden">
                                                {{ $stats['max'] !== null ? number_format($stats['max'], 2) : '-' }}
                                            </td>
                                            <td class="p-3 text-center text-slate-600 font-medium bg-slate-50/50 border-r border-slate-100 print:hidden">
                                                {{ $stats['min'] !== null ? number_format($stats['min'], 2) : '-' }}
                                            </td>
                                            <td class="p-3 text-center text-slate-600 font-medium bg-slate-50/50 border-r border-slate-100 print:hidden">
                                                {{ $stats['range'] !== null ? number_format($stats['range'], 2) : '-' }}
                                            </td>
                                            <td class="p-3 text-center font-bold text-blue-900 bg-blue-50/60 border-r border-slate-100 print:border-r-0">
                                                {{ $stats['average'] !== null ? number_format($stats['average'], 2) : '-' }}
                                            </td>
                                            <td class="p-3 text-center text-slate-600 font-medium bg-slate-50/50 border-r border-slate-100 print:hidden">
                                                {{ $stats['deviasi_max'] !== null ? number_format($stats['deviasi_max'], 2) : '-' }}
                                            </td>
                                            <td class="p-3 text-center text-slate-600 font-medium bg-slate-50/50 border-r border-slate-100 print:hidden">
                                                {{ $stats['deviasi_min'] !== null ? number_format($stats['deviasi_min'], 2) : '-' }}
                                            </td>
                                            <td class="p-3 text-center font-semibold text-purple-900 bg-purple-50/60 print:hidden">
                                                {{ $stats['deviasi'] !== null ? number_format($stats['deviasi'], 2) . '%' : '-' }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>

                            <!-- Toggle Button di bagian bawah tabel -->
                            <div class="p-2.5 bg-slate-50 border-t border-slate-100 flex items-center justify-center print:hidden">
                                <button type="button" onclick="toggleStageCriteria('{{ $stageId }}')" class="text-xs font-bold text-blue-600 hover:text-blue-800 hover:underline inline-flex items-center gap-1 transition">
                                    <span id="footer_toggle_text_{{ $stageId }}">▲ Sembunyikan Detail (Tampilkan Summary Saja)</span>
                                </button>
                            </div>
                        </div>
                    @else
                        <!-- Empty State for this stage -->
                        @if($stageData['is_unlocked'] ?? true)
                            <div class="p-8 text-center rounded-2xl border border-dashed border-slate-200 bg-slate-50/50 space-y-2">
                                <span class="text-2xl block">📋</span>
                                <p class="text-sm font-bold text-slate-700">Tahap ini belum dinilai oleh dewan juri</p>
                                <p class="text-xs text-slate-500">Nilai akan otomatis muncul di matriks ini setelah juri mengirimkan penilaian.</p>
                                @if(Auth::check() && (Auth::user()->role === 'admin' || Auth::user()->hasRole('admin')) && in_array($circle->status, ['verified', 'evaluating', 'evaluated', 'awarded']))
                                    <div class="pt-2">
                                        <a href="{{ route('qcc.circles.assess', [$circle, 'category_id' => $cat->id]) }}" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs inline-flex items-center gap-1.5 shadow-sm transition">
                                            <span>Buka Form Penilaian Tahap Ini</span>
                                            <span>&rarr;</span>
                                        </a>
                                    </div>
                                @endif
                            </div>
                        @else
                            <div class="p-8 text-center rounded-2xl border border-dashed border-amber-200 bg-amber-50/40 space-y-2">
                                <span class="text-2xl block">🔒</span>
                                <p class="text-sm font-bold text-slate-800">Tahap {{ $cat->name }} Masih Terkunci</p>
                                <p class="text-xs text-amber-800 font-medium">{{ $stageData['lock_reason'] ?? 'Tahap sebelumnya harus dinilai dan memenuhi batas nilai lolos terlebih dahulu.' }}</p>
                            </div>
                        @endif
                    @endif

                    @php
                        $isAdminUser = Auth::check() && Auth::user()->isAdmin();
                        $stageFeedbackEntries = [];
                        $judgesWithoutFeedback = [];
                        $handledJudgeIds = [];
                        foreach ($stageJudges as $idx => $judge) {
                            $fb = $stageData['judge_feedback'][$judge->id] ?? null;
                            $handledJudgeIds[] = $judge->id;
                            $strengthText = trim((string) ($fb['strengths'] ?? ''));
                            $improvementText = trim((string) ($fb['improvements'] ?? ''));
                            $anonLabel = 'Juri ' . ($idx + 1);
                            $realName = $judge->name ?? $anonLabel;
                            if ($strengthText !== '' || $improvementText !== '') {
                                $stageFeedbackEntries[] = [
                                    'judge_id' => $judge->id,
                                    'anon_label' => $anonLabel,
                                    'real_name' => $realName,
                                    'status' => $fb['status'] ?? 'draft',
                                    'strengths' => $strengthText,
                                    'improvements' => $improvementText,
                                ];
                            } else {
                                $judgesWithoutFeedback[] = [
                                    'id' => $judge->id,
                                    'anon_label' => $anonLabel,
                                    'real_name' => $realName,
                                ];
                            }
                        }
                        foreach (($stageData['judge_feedback'] ?? []) as $jId => $fb) {
                            if (in_array($jId, $handledJudgeIds, true)) {
                                continue;
                            }
                            $strengthText = trim((string) ($fb['strengths'] ?? ''));
                            $improvementText = trim((string) ($fb['improvements'] ?? ''));
                            if ($strengthText !== '' || $improvementText !== '') {
                                $stageFeedbackEntries[] = [
                                    'judge_id' => $jId,
                                    'anon_label' => 'Juri Draft',
                                    'real_name' => $fb['judge']->name ?? 'Juri Draft',
                                    'status' => $fb['status'] ?? 'draft',
                                    'strengths' => $strengthText,
                                    'improvements' => $improvementText,
                                ];
                            }
                        }
                    @endphp

                    @if(count($stageFeedbackEntries) > 0)
                        <div class="rounded-2xl border border-slate-200/90 bg-white p-4 sm:p-5 shadow-2xs space-y-3.5">
                            <div class="flex items-center justify-between gap-2 flex-wrap border-b border-slate-100 pb-2.5">
                                <div class="flex items-center gap-2">
                                    <span class="w-7 h-7 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center flex-shrink-0">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z"/>
                                        </svg>
                                    </span>
                                    <div>
                                        <h4 class="text-xs sm:text-sm font-extrabold text-slate-900">
                                            Catatan & Saran Evaluator (Juri) &mdash; {{ $cat->name }}
                                        </h4>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    @if($isAdminUser && count($judgesWithoutFeedback) > 0)
                                        <button type="button"
                                            onclick="openAddStageFeedbackModal(this)"
                                            data-stage-id="{{ $cat->id }}"
                                            data-stage-name="{{ $cat->name }}"
                                            data-judges="{{ json_encode($judgesWithoutFeedback) }}"
                                            class="px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 text-[11px] font-bold transition inline-flex items-center gap-1">
                                            <span>+ Tambah Catatan</span>
                                        </button>
                                    @endif
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200/70">
                                        {{ count($stageFeedbackEntries) }} Catatan Juri
                                    </span>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 {{ count($stageFeedbackEntries) > 1 ? 'lg:grid-cols-2' : '' }} gap-3">
                                @foreach($stageFeedbackEntries as $entry)
                                    <div class="rounded-2xl border border-slate-200/80 bg-slate-50/70 p-3.5 space-y-2.5">
                                        <div class="flex items-center justify-between gap-2">
                                            <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-900 text-white text-xs font-bold">
                                                <span>⚖️</span>
                                                <span class="judge-anon-name {{ $isJudgeUnlocked ? 'hidden' : '' }}">{{ $entry['anon_label'] }}</span>
                                                <span class="judge-real-name {{ $isJudgeUnlocked ? '' : 'hidden' }}">{{ $entry['real_name'] }}</span>
                                            </div>
                                            <div class="flex items-center gap-1.5">
                                                @if($isAdminUser)
                                                    <button type="button"
                                                        onclick="openEditStageFeedbackModal(this)"
                                                        data-stage-id="{{ $cat->id }}"
                                                        data-stage-name="{{ $cat->name }}"
                                                        data-judge-id="{{ $entry['judge_id'] }}"
                                                        data-anon-label="{{ $entry['anon_label'] }}"
                                                        data-real-name="{{ $entry['real_name'] }}"
                                                        data-strengths="{{ $entry['strengths'] }}"
                                                        data-improvements="{{ $entry['improvements'] }}"
                                                        class="px-2 py-0.5 rounded-lg bg-white hover:bg-blue-50 text-slate-600 hover:text-blue-700 border border-slate-200 hover:border-blue-300 text-[10px] font-bold transition inline-flex items-center gap-1 shadow-2xs"
                                                        title="Edit Catatan & Saran">
                                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                                        </svg>
                                                        <span>Edit</span>
                                                    </button>
                                                @endif
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $entry['status'] === 'submitted' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">
                                                    {{ $entry['status'] === 'submitted' ? 'Final' : 'Draft' }}
                                                </span>
                                            </div>
                                        </div>

                                        @if($entry['strengths'] !== '')
                                            <div class="rounded-xl bg-white border border-emerald-200/70 p-2.5 space-y-1">
                                                <span class="block text-[10px] font-extrabold uppercase tracking-wider text-emerald-700">
                                                    1. Kelebihan & Nilai Unggul Circle (Strengths)
                                                </span>
                                                <p class="text-xs text-slate-700 leading-relaxed whitespace-pre-line">{{ $entry['strengths'] }}</p>
                                            </div>
                                        @endif

                                        @if($entry['improvements'] !== '')
                                            <div class="rounded-xl bg-white border border-amber-200/70 p-2.5 space-y-1">
                                                <span class="block text-[10px] font-extrabold uppercase tracking-wider text-amber-700">
                                                    2. Area Perbaikan & Rekomendasi (Opportunities for Improvement)
                                                </span>
                                                <p class="text-xs text-slate-700 leading-relaxed whitespace-pre-line">{{ $entry['improvements'] }}</p>
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @elseif($hasJudges)
                        <div class="px-4 py-2.5 rounded-xl border border-dashed border-slate-200 bg-slate-50/50 text-[11px] text-slate-500 flex items-center justify-between gap-2 flex-wrap">
                            <div class="flex items-center gap-2">
                                <span>💬</span>
                                <span>Belum ada catatan & saran evaluator untuk tahap <strong>{{ $cat->name }}</strong>.</span>
                            </div>
                            @if($isAdminUser && count($judgesWithoutFeedback) > 0)
                                <button type="button"
                                    onclick="openAddStageFeedbackModal(this)"
                                    data-stage-id="{{ $cat->id }}"
                                    data-stage-name="{{ $cat->name }}"
                                    data-judges="{{ json_encode($judgesWithoutFeedback) }}"
                                    class="px-2.5 py-1 rounded-lg bg-white hover:bg-indigo-50 text-indigo-700 border border-indigo-200 text-[11px] font-bold transition inline-flex items-center gap-1 shadow-2xs">
                                    <span>+ Tambah Catatan</span>
                                </button>
                            @endif
                        </div>
                    @endif

                </div>
            @endforeach
        </div>
    </div>
    @else
    <!-- Lock State untuk Pengunjung yang Belum Login -->
    <div class="bg-white rounded-3xl p-8 border border-slate-200/90 shadow-xs mb-8 text-center space-y-3">
        <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-500 flex items-center justify-center mx-auto text-xl">
            🔒
        </div>
        <h3 class="text-base font-bold text-slate-800">Summary & Matriks Penilaian Dibatasi</h3>
        <p class="text-xs text-slate-500 max-w-md mx-auto">
            Rincian matriks butir kriteria per tahap, statistik deviasi, dan skor dewan juri hanya dapat diakses oleh pengguna yang telah login.
        </p>
        <div class="pt-2">
            <a href="{{ route('login') }}" class="px-5 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs inline-flex items-center gap-2 transition shadow-sm">
                <span>Sign In untuk Melihat Matriks</span>
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
            </a>
        </div>
    </div>
    @endauth

</div>

<!-- Modal Verifikasi Password Admin untuk Menampilkan Nama Juri / Nilai Spider Chart -->
<div id="modal_admin_auth" class="fixed inset-0 z-[60] bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 hidden">
    <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-100 space-y-4">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <div class="flex items-center gap-2.5">
                <div class="w-9 h-9 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center text-base font-bold shadow-2xs">
                    🔒
                </div>
                <div>
                    <h3 class="text-sm sm:text-base font-bold text-slate-900">Verifikasi Hak Akses Admin</h3>
                    <p id="admin_auth_subtitle" class="text-[11px] text-slate-500">Buka nama asli dewan juri penilai</p>
                </div>
            </div>
            <button type="button" onclick="closeAdminAuthModal()" class="text-slate-400 hover:text-slate-600 text-xl font-bold p-1 leading-none">&times;</button>
        </div>

        <form id="form_admin_auth" onsubmit="submitAdminAuth(event)" class="space-y-4">
            <p id="admin_auth_desc" class="text-xs text-slate-600 leading-relaxed">
                Untuk menjaga independensi penilaian, nama dewan juri disamarkan sebagai <strong>Juri 1, Juri 2, dst</strong>. Masukkan password akun Administrator untuk membuka nama asli dewan juri.
            </p>

            <div>
                <label for="admin_auth_password" class="block text-xs font-bold text-slate-700 uppercase mb-1.5">
                    Password Administrator:
                </label>
                <div class="relative">
                    <input type="password" id="admin_auth_password" name="password" required placeholder="Ketik password admin..."
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition pr-10">
                    <button type="button" onclick="togglePasswordVisibility('admin_auth_password', 'icon_pwd_toggle')" 
                        class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600">
                        <svg class="w-4 h-4" id="icon_pwd_toggle" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                        </svg>
                    </button>
                </div>
                <div id="admin_auth_error" class="text-xs text-rose-600 font-semibold mt-1.5 hidden"></div>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2">
                <button type="button" onclick="closeAdminAuthModal()" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-100 transition">
                    Batal
                </button>
                <button type="submit" id="btn_submit_auth" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition shadow-xs flex items-center gap-1.5">
                    <span id="btn_submit_auth_text">Buka Nama Juri</span>
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                    </svg>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Hapus Penilaian Dewan Juri (Verifikasi Password Admin) -->
<div id="deleteAssessmentModal" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 hidden">
    <div class="bg-white rounded-3xl max-w-lg w-full p-6 sm:p-7 shadow-2xl border border-slate-100 space-y-4 max-h-[92vh] overflow-y-auto">
        
        <!-- Modal Header -->
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <div class="flex items-center gap-2.5">
                <div class="w-9 h-9 rounded-xl bg-rose-100 text-rose-700 flex items-center justify-center text-base font-bold shadow-2xs">
                    <svg class="w-5 h-5 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-base font-extrabold text-slate-900 tracking-tight">Hapus Penilaian Dewan Juri</h3>
                    <p class="text-xs text-slate-500 font-medium">Circle: <span class="font-bold text-slate-800">{{ $circle->circle_name }}</span> ({{ $circle->circle_code }})</p>
                </div>
            </div>
            <button type="button" onclick="closeDeleteAssessmentModal()" class="text-slate-400 hover:text-slate-600 text-xl font-bold p-1 leading-none">&times;</button>
        </div>

        <form id="form_delete_assessment" method="POST" action="{{ route('qcc.circles.delete-assessments', $circle) }}" class="space-y-4">
            @csrf

            <!-- STEP 1: Pilih Tahap & Dewan Juri -->
            <div id="del_step_1" class="space-y-4">
                <p class="text-xs text-slate-600 leading-relaxed">
                    Pilih lingkup tahap penilaian dan dewan juri yang ingin Anda hapus. Anda dapat menghapus seluruh tahap sekaligus atau memilih tahap & juri tertentu.
                </p>

                <!-- 1. Pilihan Tahap -->
                <div>
                    <label for="del_stage_select" class="block text-xs font-bold text-slate-700 uppercase mb-1.5">
                        1. Pilih Tahap Penilaian: <span class="text-rose-500">*</span>
                    </label>
                    <select id="del_stage_select" name="stage_id" onchange="onDeleteStageChange()"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs sm:text-sm bg-slate-50 font-semibold text-slate-800 focus:bg-white focus:outline-none focus:border-rose-500 focus:ring-2 focus:ring-rose-100 transition">
                        <option value="all" selected>Semua Tahap Penilaian (Lengkap Seluruh Tahap)</option>
                        @foreach($criteriaStages as $cat)
                            <option value="{{ $cat->id }}">
                                Tahap: {{ $cat->name }} (Bobot: {{ number_format($cat->weight_percentage, 0) }}%)
                            </option>
                        @endforeach
                    </select>
                </div>

                <!-- 2. Pilihan Dewan Juri -->
                <div>
                    <label for="del_judge_select" class="block text-xs font-bold text-slate-700 uppercase mb-1.5">
                        2. Pilih Dewan Juri: <span class="text-rose-500">*</span>
                    </label>
                    <select id="del_judge_select" name="judge_id" onchange="updateDeleteSummary()"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs sm:text-sm bg-slate-50 font-semibold text-slate-800 focus:bg-white focus:outline-none focus:border-rose-500 focus:ring-2 focus:ring-rose-100 transition">
                        <option value="all" selected>Semua Dewan Juri (Semua Penilai pada Tahap Ini)</option>
                        @foreach($allEvaluatingJudges as $idx => $j)
                            <option value="{{ $j->id }}">
                                Juri {{ $idx + 1 }}{{ $j->name ? ' - ' . $j->name : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <!-- Petunjuk / Help Text -->
                <div class="p-3 rounded-2xl bg-slate-50 border border-slate-200/80 text-[11px] text-slate-600 space-y-1">
                    <div class="font-bold text-slate-700 flex items-center gap-1.5">
                        <span>💡 Opsi yang Tersedia:</span>
                    </div>
                    <ul class="list-disc list-inside space-y-0.5 text-slate-500">
                        <li><strong>Semua Tahap & Semua Juri:</strong> Menghapus bersih seluruh skor circle kembali ke status awal.</li>
                        <li><strong>Tahap Tertentu & Semua Juri:</strong> Hanya menghapus penilaian di tahap tersebut dari semua juri.</li>
                        <li><strong>Juri Tertentu:</strong> Hanya menghapus penilaian dari satu juri yang dipilih.</li>
                    </ul>
                </div>

                <!-- Footer Step 1 -->
                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeDeleteAssessmentModal()" 
                        class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-100 transition">
                        Batal
                    </button>
                    <button type="button" onclick="goToDeleteStep2()" 
                        class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition shadow-xs flex items-center gap-1.5">
                        <span>Lanjut (Next)</span>
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/>
                        </svg>
                    </button>
                </div>
            </div>

            <!-- STEP 2: Konfirmasi Ringkasan & Password Admin -->
            <div id="del_step_2" class="space-y-4 hidden">
                <!-- Ringkasan Target Penghapusan -->
                <div class="p-3.5 rounded-2xl bg-rose-50/80 border border-rose-200/80 text-xs text-rose-950 space-y-2">
                    <div class="font-bold text-rose-900 flex items-center gap-1.5">
                        <span class="text-sm">⚠️</span>
                        <span>Konfirmasi Tindakan Penghapusan:</span>
                    </div>
                    <div class="space-y-1 text-xs">
                        <div class="flex items-start justify-between py-0.5 border-b border-rose-100">
                            <span class="text-rose-700 font-medium">Circle Target:</span>
                            <span class="font-bold text-slate-900">{{ $circle->circle_name }} ({{ $circle->circle_code }})</span>
                        </div>
                        <div class="flex items-start justify-between py-0.5 border-b border-rose-100">
                            <span class="text-rose-700 font-medium">Tahap Penilaian:</span>
                            <span id="del_summary_stage" class="font-bold text-rose-800 text-right">Semua Tahap Penilaian</span>
                        </div>
                        <div class="flex items-start justify-between py-0.5">
                            <span class="text-rose-700 font-medium">Dewan Juri:</span>
                            <span id="del_summary_judge" class="font-bold text-rose-800 text-right">Semua Dewan Juri</span>
                        </div>
                    </div>
                    <p class="text-[11px] text-rose-600 italic pt-1">
                        * Nilai yang dihapus tidak dapat dipulihkan. Skor akhir dan status circle akan otomatis dihitung ulang.
                    </p>
                </div>

                <!-- Input Password Admin -->
                <div>
                    <label for="del_admin_password" class="block text-xs font-bold text-slate-700 uppercase mb-1.5">
                        Masukkan Password Administrator: <span class="text-rose-500">*</span>
                    </label>
                    <div class="relative">
                        <input type="password" id="del_admin_password" name="admin_password" placeholder="Ketik password admin..."
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs sm:text-sm focus:outline-none focus:border-rose-500 focus:ring-2 focus:ring-rose-100 transition pr-10">
                        <button type="button" onclick="togglePasswordVisibility('del_admin_password', 'icon_del_pwd_toggle')" 
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600">
                            <svg class="w-4 h-4" id="icon_del_pwd_toggle" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                            </svg>
                        </button>
                    </div>
                    <div id="del_pwd_error" class="text-xs text-rose-600 font-semibold mt-1.5 hidden"></div>
                </div>

                <!-- Footer Step 2 -->
                <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="goToDeleteStep1()" 
                        class="px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-100 transition flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                        </svg>
                        <span>Kembali</span>
                    </button>
                    <div class="flex items-center gap-2">
                        <button type="button" onclick="closeDeleteAssessmentModal()" 
                            class="px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-100 transition">
                            Batal
                        </button>
                        <button type="submit" id="btn_submit_delete_assessment"
                            class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold transition shadow-sm hover:shadow-md shadow-rose-600/25 flex items-center gap-1.5">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                            </svg>
                            <span>Hapus Penilaian Sekarang</span>
                        </button>
                    </div>
                </div>
            </div>

        </form>
    </div>
</div>

<!-- Modal Bagikan Link & QR Code Penilaian (Hanya untuk Admin dengan Circle Verified) -->
@if(Auth::check() && Auth::user()->role === 'admin' && in_array($circle->status, ['verified', 'evaluating', 'evaluated', 'awarded']))
<div id="shareModal" onclick="if(event.target === this) closeShareModal()" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 hidden">
    <div class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl border border-slate-100 space-y-4 max-h-[92vh] overflow-y-auto">
        
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <div class="flex items-center gap-2">
                <div class="w-8 h-8 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center text-sm font-bold">
                    📱
                </div>
                <div>
                    <h3 class="text-base font-bold text-slate-900">QR Code & Link Penilaian Juri</h3>
                    <p class="text-[11px] text-slate-500">Atur tahap apa yang ingin dibagikan ke juri</p>
                </div>
            </div>
            <button type="button" onclick="closeShareModal()" class="text-slate-400 hover:text-slate-600 text-xl font-bold">&times;</button>
        </div>

        <!-- Setup Form: Tahap & Juri -->
        <div class="space-y-3 bg-slate-50 p-4 rounded-2xl border border-slate-200/70">
            <!-- 1. Setup Tahap yang Ditampilkan -->
            <div>
                <label class="block text-xs font-bold text-slate-700 uppercase mb-1">
                    Tahap yang Ditampilkan:
                </label>
                <select id="share_stage_select" onchange="updateGeneratedShareUrl()" 
                    class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs sm:text-sm bg-white font-semibold text-slate-800 focus:outline-none focus:border-blue-500">
                    <option value="" selected>-- Pilih Tahap Penilaian (Belum Dipilih) --</option>
                    @if(! ($sequentialStageEnabled ?? true))
                        <option value="all">Semua Tahap Penilaian (Lengkap)</option>
                    @endif
                    @foreach($criteriaStages as $cat)
                        @php
                            $shareStageUnlocked = $stagesMatrix[$cat->id]['is_unlocked'] ?? true;
                            $shareLockReason = $stagesMatrix[$cat->id]['lock_reason'] ?? 'Terkunci';
                        @endphp
                        <option value="{{ $cat->id }}" {{ ! $shareStageUnlocked ? 'disabled' : '' }}>
                            Tahap: {{ $cat->name }} (Bobot: {{ number_format($cat->weight_percentage, 0) }}%){{ ! $shareStageUnlocked ? ' [🔒 ' . $shareLockReason . ']' : '' }}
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
                    Scan menggunakan kamera smartphone juri
                </span>
                <a id="download_qr_btn" href="" target="_blank" download="qr-penilaian-{{ $circle->circle_code }}.png" 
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
            <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Link Penilaian Siap Dibagikan:</label>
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
@endif

@if(Auth::check() && Auth::user()->isAdmin())
<!-- Modal Edit / Tambah Catatan & Saran Evaluator per Tahap (Admin Only) -->
<div id="editStageFeedbackModal" onclick="if(event.target === this) closeEditStageFeedbackModal()" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 hidden">
    <div class="bg-white rounded-3xl max-w-xl w-full p-6 shadow-2xl border border-slate-100 space-y-4 max-h-[92vh] overflow-y-auto">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <div class="flex items-center gap-2.5">
                <div class="w-9 h-9 rounded-xl bg-indigo-100 text-indigo-700 flex items-center justify-center flex-shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm sm:text-base font-extrabold text-slate-900" id="edit_fb_modal_title">
                        Edit Catatan & Saran Evaluator
                    </h3>
                    <p class="text-[11px] text-slate-500">
                        Tahap: <span id="edit_fb_stage_label" class="font-bold text-indigo-700"></span>
                    </p>
                </div>
            </div>
            <button type="button" onclick="closeEditStageFeedbackModal()" class="text-slate-400 hover:text-slate-600 text-xl font-bold leading-none p-1">&times;</button>
        </div>

        <form method="POST" action="{{ route('qcc.circles.update-stage-feedback', $circle) }}" class="space-y-4">
            @csrf
            <input type="hidden" name="criteria_category_id" id="edit_fb_stage_id">
            <input type="hidden" name="judge_id" id="edit_fb_judge_id_hidden">

            <div id="edit_fb_judge_badge_wrap">
                <span class="block text-xs font-bold text-slate-700 uppercase mb-1">Evaluator (Juri)</span>
                <div class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-900 text-white text-xs font-bold">
                    <span>⚖️</span>
                    <span id="edit_fb_judge_label"></span>
                </div>
            </div>

            <div id="edit_fb_judge_select_wrap" class="hidden">
                <label for="edit_fb_judge_select" class="block text-xs font-bold text-slate-700 uppercase mb-1">
                    Pilih Evaluator (Juri) <span class="text-rose-500">*</span>
                </label>
                <select id="edit_fb_judge_select" onchange="syncStageFeedbackModalJudgeSelection()"
                    class="no-search w-full px-3 py-2.5 rounded-xl border border-slate-200 text-xs sm:text-sm bg-white font-semibold text-slate-800 focus:outline-none focus:border-blue-500">
                </select>
            </div>

            <div>
                <label for="edit_fb_strengths" class="block text-xs font-bold text-slate-700 uppercase mb-1">
                    1. Kelebihan & Nilai Unggul Circle (Strengths)
                </label>
                <textarea id="edit_fb_strengths" name="feedback_strengths" rows="4"
                    placeholder="Tuliskan keunggulan inovasi, penguasaan metodologi, atau kerjasama tim..."
                    class="w-full p-3 rounded-2xl border border-slate-200 text-xs sm:text-sm focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500"></textarea>
            </div>

            <div>
                <label for="edit_fb_improvements" class="block text-xs font-bold text-slate-700 uppercase mb-1">
                    2. Area Perbaikan & Rekomendasi (Opportunities for Improvement)
                </label>
                <textarea id="edit_fb_improvements" name="feedback_improvements" rows="4"
                    placeholder="Tuliskan masukan untuk peningkatan standarisasi, analisis risiko, atau langkah perbaikan berikutnya..."
                    class="w-full p-3 rounded-2xl border border-slate-200 text-xs sm:text-sm focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500"></textarea>
                <p class="text-[11px] text-slate-400 mt-1">
                    Kosongkan kedua kolom jika ingin menghapus catatan pada tahap ini.
                </p>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                <button type="button" onclick="closeEditStageFeedbackModal()" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs transition">
                    Batal
                </button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs shadow-sm transition">
                    Simpan Catatan
                </button>
            </div>
        </form>
    </div>
</div>
@endif

@auth
<!-- Modal Popup Chart Linearitas Penilaian Juri -->
<div id="stageLinearityChartModal" onclick="if (event.target === this) closeStageChartModal()"
    class="fixed inset-0 z-50 bg-slate-900/75 backdrop-blur-xs flex items-center justify-center p-3 sm:p-5 hidden print:hidden">
    <div class="bg-white rounded-3xl max-w-5xl w-full p-5 sm:p-6 shadow-2xl border border-slate-200 space-y-4 max-h-[92vh] flex flex-col">
        <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-3.5">
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="px-2.5 py-0.5 rounded-lg bg-indigo-50 text-indigo-700 border border-indigo-200 text-[11px] font-extrabold uppercase tracking-wider">
                        Grafik Linearitas Juri
                    </span>
                    <span id="chart_modal_stage_badge" class="px-2.5 py-0.5 rounded-lg bg-blue-100 text-blue-800 text-xs font-bold"></span>
                </div>
                <h3 class="text-base sm:text-lg font-extrabold text-slate-900 mt-1">
                    Perbandingan Skor Antar Juri per Kriteria — {{ $circle->circle_name }}
                </h3>
                <p class="text-xs text-slate-500 mt-0.5">
                    Garis per juri membantu melihat konsistensi/linearitas penilaian terhadap seluruh butir kriteria. Klik nama juri pada legenda untuk menyembunyikan/menampilkan garis.
                </p>
            </div>
            <button type="button" onclick="closeStageChartModal()" class="p-2 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition flex-shrink-0" aria-label="Tutup Grafik">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
            <div id="chart_modal_judge_pills" class="flex flex-wrap items-center gap-2"></div>

            <label class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer select-none font-semibold text-slate-700 hover:bg-slate-100 transition">
                <input type="checkbox" id="chart_scale_full_toggle" onchange="toggleChartYAxisScale()" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                <span>Skala Penuh (0 - 100)</span>
            </label>
        </div>

        <div class="relative w-full h-[340px] sm:h-[400px] bg-slate-50/60 rounded-2xl border border-slate-200/80 p-3 sm:p-4">
            <canvas id="stageLinearityChartCanvas"></canvas>
        </div>
    </div>
</div>

<!-- Modal Popup Spider Chart per Kategori Kriteria (Nilai Average) -->
<div id="stageSpiderChartModal" onclick="if (event.target === this) closeStageSpiderChartModal()"
    class="fixed inset-0 z-50 bg-slate-900/75 backdrop-blur-xs flex items-center justify-center p-3 sm:p-5 hidden print:hidden">
    <div class="bg-white rounded-3xl max-w-5xl w-full p-5 sm:p-6 shadow-2xl border border-slate-200 space-y-4 max-h-[94vh] overflow-y-auto">
        <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-3.5">
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="px-2.5 py-0.5 rounded-lg bg-sky-50 text-sky-700 border border-sky-200 text-[11px] font-extrabold uppercase tracking-wider">
                        Spider Chart Kategori Kriteria
                    </span>
                    <span id="spider_modal_stage_badge" class="px-2.5 py-0.5 rounded-lg bg-blue-100 text-blue-800 text-xs font-bold"></span>
                </div>
                <h3 class="text-base sm:text-lg font-extrabold text-slate-900 mt-1">
                    Profil Nilai Average per Kategori Kriteria — {{ $circle->circle_name }}
                </h3>
                <p class="text-xs text-slate-500 mt-0.5">
                    Profil poligon nilai rata-rata berdasarkan <span class="font-semibold">Kategori Kriteria</span> beserta catatan &amp; saran evaluator.
                </p>
            </div>
            <div class="flex items-center gap-2.5 flex-shrink-0 ml-auto flex-wrap justify-end">
                <div id="spider_modal_scores_container" class="flex items-center gap-2.5 flex-wrap justify-end {{ $isSpiderScoresUnlocked ? '' : 'hidden' }}">
                    <div id="spider_modal_final_score_box" class="flex items-center gap-2 px-3 py-1.5 rounded-2xl bg-slate-50 border border-slate-200/90 shadow-2xs">
                        <span class="text-[10px] font-black uppercase tracking-wider text-slate-500 leading-tight whitespace-nowrap">
                            Nilai Tahap:
                        </span>
                        <div class="flex flex-col items-center justify-center">
                            <span id="spider_modal_final_score" class="px-2.5 py-1 bg-yellow-300 border border-yellow-400 font-mono font-black text-slate-950 text-sm sm:text-base rounded-md shadow-2xs tracking-wide leading-none">-</span>
                            <span id="spider_modal_contribution" class="text-[9px] font-bold text-slate-500 font-mono mt-0.5 leading-none whitespace-nowrap"></span>
                        </div>
                    </div>

                    <div id="spider_modal_cumulative_box" class="flex items-center gap-2 px-3 py-1.5 rounded-2xl bg-slate-900 text-white border border-slate-800 shadow-2xs" title="Akumulasi nilai tertimbang dari tahap awal sampai tahap ini">
                        <div class="flex flex-col items-end justify-center">
                            <span class="text-[10px] font-black uppercase tracking-wider text-slate-300 leading-tight whitespace-nowrap">
                                Total Tertimbang:
                            </span>
                            <span id="spider_modal_cumulative_label" class="text-[9px] font-semibold text-slate-400 leading-none mt-0.5 whitespace-nowrap">
                                s/d Tahap Ini
                            </span>
                        </div>
                        <span id="spider_modal_cumulative_score" class="px-2.5 py-1 bg-yellow-300 border border-yellow-400 font-mono font-black text-slate-950 text-sm sm:text-base rounded-md shadow-2xs tracking-wide leading-none">-</span>
                    </div>
                </div>

                <button type="button" onclick="closeStageSpiderChartModal()" class="p-2 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition flex-shrink-0" aria-label="Tutup Spider Chart">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2 text-xs">
            @if(Auth::check() && Auth::user()->isAdmin())
                <button type="button" onclick="handleToggleSpiderScores()" id="btn_toggle_spider_scores"
                    class="px-3 py-1.5 rounded-xl {{ $isSpiderScoresUnlocked ? 'bg-amber-100 hover:bg-amber-200 text-amber-900 border-amber-300' : 'bg-white hover:bg-slate-100 text-slate-700 border-slate-200' }} border font-bold text-xs transition inline-flex items-center gap-1.5 shadow-2xs"
                    title="{{ $isSpiderScoresUnlocked ? 'Sembunyikan Label Nilai' : 'Tampilkan Label Nilai (Verifikasi Password Admin)' }}">
                    <svg id="icon_toggle_spider_scores" class="w-3.5 h-3.5 {{ $isSpiderScoresUnlocked ? 'text-amber-700' : 'text-slate-600' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        @if($isSpiderScoresUnlocked)
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                        @else
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                        @endif
                    </svg>
                    <span id="text_toggle_spider_scores">{{ $isSpiderScoresUnlocked ? 'Sembunyikan Nilai' : 'Tampilkan Nilai' }}</span>
                </button>
            @endif

            <label class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer select-none font-semibold text-slate-700 hover:bg-slate-100 transition">
                <input type="checkbox" id="spider_scale_zoom_toggle" checked onchange="toggleSpiderChartScale()" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                <span>Zoom Rentang Nilai</span>
            </label>

            <button type="button" onclick="exportSpiderChartPdf()"
                class="px-3.5 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-bold text-xs transition inline-flex items-center gap-1.5 shadow-xs">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                </svg>
                <span>Export PDF</span>
            </button>
        </div>

        <p id="spider_modal_few_categories_hint" class="hidden text-[11px] text-amber-800 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2 font-medium">
            Catatan: Terdapat kurang dari 3 Kategori Kriteria pada tahap ini. Poligon spider tampil paling optimal jika memiliki 3 atau lebih kategori berbeda.
        </p>

        <div class="relative w-full h-[460px] sm:h-[560px] min-h-[460px] sm:min-h-[560px] flex-shrink-0 bg-slate-50/60 rounded-2xl border border-slate-200/80 p-2 sm:p-3">
            <canvas id="stageSpiderChartCanvas"></canvas>
        </div>

        <!-- Catatan & Saran Evaluator di dalam Popup Spider Chart -->
        <div id="spider_modal_feedback_section" class="rounded-2xl border border-slate-200/90 bg-slate-50/50 p-4 space-y-3 flex-shrink-0">
            <div class="flex items-center justify-between gap-2 border-b border-slate-200/70 pb-2">
                <h4 class="text-xs sm:text-sm font-extrabold text-slate-900 flex items-center gap-2">
                    <svg class="w-4 h-4 text-indigo-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z"/>
                    </svg>
                    <span>Catatan &amp; Saran Evaluator</span>
                </h4>
                <span id="spider_modal_feedback_count" class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-white border border-slate-200 text-slate-600"></span>
            </div>
            <div id="spider_modal_feedback_list" class="space-y-2.5"></div>
        </div>
    </div>
</div>
<iframe id="spider_pdf_print_frame" class="hidden" title="Export PDF Spider Chart"></iframe>
@endauth
@endsection

@if(Auth::check() && Auth::user()->role === 'admin' && in_array($circle->status, ['verified', 'evaluating', 'evaluated', 'awarded']))
@push('scripts')
<script>
    const baseUrl = @json(route('qcc.circles.assess', $circle));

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

    function openShareModal() {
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
        
        let url = new URL(baseUrl);
        if (stageVal && stageVal !== 'all') {
            url.searchParams.set('category_id', stageVal);
        }
        if (checkedJudges.length === 1) {
            url.searchParams.set('judge_id', checkedJudges[0]);
        } else if (checkedJudges.length > 1) {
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

        const text = `*FORM PENILAIAN QCC {{ $circle->year ?? $activeYear ?? date('Y') }}*\n` +
            `Halo ${judgeName},\n` +
            `Berikut link penilaian untuk:\n` +
            `• *Circle:* {{ $circle->circle_name }} ({{ $circle->circle_code }})\n` +
            `• *Tema:* "{{ $circle->theme_title }}"\n` +
            `• *Tahap:* ${stageName}\n\n` +
            `Silakan scan QR Code atau akses link di bawah ini:\n${url}`;

        window.open('https://api.whatsapp.com/send?text=' + encodeURIComponent(text), '_blank');
    }
</script>
@endpush
@endif

@push('scripts')
<script>
    function copySharePointUrl(url, btn) {
        if (!url) return;
        navigator.clipboard.writeText(url).then(() => {
            const originalHtml = btn.innerHTML;
            btn.innerHTML = '<span class="text-[10px] font-bold text-emerald-600 px-1">✓ Tersalin!</span>';
            setTimeout(() => {
                btn.innerHTML = originalHtml;
            }, 2000);
        });
    }

    let currentMatrixStageTabLabel = 'Semua Tahap Penilaian';

    function selectMatrixStageTab(tabId) {
        document.querySelectorAll('.stage-matrix-panel').forEach(panel => {
            if (tabId === 'all') {
                panel.classList.remove('hidden');
            } else {
                panel.classList.toggle('hidden', panel.dataset.stageId !== String(tabId));
            }
        });

        document.querySelectorAll('.matrix-tab-btn').forEach(btn => {
            const isActive = btn.dataset.tabId === String(tabId);
            if (isActive) {
                currentMatrixStageTabLabel = btn.dataset.stageName || btn.textContent.trim();
                btn.classList.add('bg-blue-600', 'text-white', 'shadow-xs');
                btn.classList.remove('bg-slate-100', 'text-slate-700', 'hover:bg-slate-200');
            } else {
                btn.classList.remove('bg-blue-600', 'text-white', 'shadow-xs');
                btn.classList.add('bg-slate-100', 'text-slate-700', 'hover:bg-slate-200');
            }
        });
    }

    let allDetailsExpanded = true;

    function toggleStageCriteria(stageId) {
        const tbody = document.getElementById('criteria_tbody_' + stageId);
        const btnText = document.getElementById('text_toggle_' + stageId);
        const btnIcon = document.getElementById('icon_toggle_' + stageId);
        const footerText = document.getElementById('footer_toggle_text_' + stageId);
        if (!tbody) return;

        const isHidden = tbody.classList.toggle('hidden');
        if (btnText) btnText.innerText = isHidden ? 'Tampilkan Detail' : 'Sembunyikan Detail';
        if (btnIcon) btnIcon.style.transform = isHidden ? 'rotate(-90deg)' : 'rotate(0deg)';
        if (footerText) footerText.innerText = isHidden ? '▼ Tampilkan Detail Butir Kriteria' : '▲ Sembunyikan Detail (Tampilkan Summary Saja)';
    }

    function toggleAllCriteriaDetails() {
        allDetailsExpanded = !allDetailsExpanded;
        const tbodies = document.querySelectorAll('.stage-criteria-tbody');
        const icon = document.getElementById('icon_toggle_all');
        const text = document.getElementById('text_toggle_all');

        tbodies.forEach(tbody => {
            const stageId = tbody.id.replace('criteria_tbody_', '');
            const btnText = document.getElementById('text_toggle_' + stageId);
            const btnIcon = document.getElementById('icon_toggle_' + stageId);
            const footerText = document.getElementById('footer_toggle_text_' + stageId);

            if (allDetailsExpanded) {
                tbody.classList.remove('hidden');
                if (btnText) btnText.innerText = 'Sembunyikan Detail';
                if (btnIcon) btnIcon.style.transform = 'rotate(0deg)';
                if (footerText) footerText.innerText = '▲ Sembunyikan Detail (Tampilkan Summary Saja)';
            } else {
                tbody.classList.add('hidden');
                if (btnText) btnText.innerText = 'Tampilkan Detail';
                if (btnIcon) btnIcon.style.transform = 'rotate(-90deg)';
                if (footerText) footerText.innerText = '▼ Tampilkan Detail Butir Kriteria';
            }
        });

        const allBtn = document.getElementById('btn_toggle_all_details');
        if (allBtn) {
            allBtn.title = allDetailsExpanded ? 'Sembunyikan Semua Detail' : 'Buka Semua Detail';
        }
        if (icon) icon.style.transform = allDetailsExpanded ? 'rotate(0deg)' : 'rotate(-90deg)';
    }

    let isJudgeNamesRevealed = {{ $isJudgeUnlocked ? 'true' : 'false' }};
    let isSpiderScoresRevealed = {{ $isSpiderScoresUnlocked ? 'true' : 'false' }};
    let pendingAdminAuthScope = 'judges';

    function handleToggleJudgeNames() {
        if (isJudgeNamesRevealed) {
            setJudgeNamesState(false);
            fetch('{{ route('qcc.circles.hide-judges') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({ scope: 'judges' })
            });
        } else {
            openAdminAuthModal('judges');
        }
    }

    function openAdminAuthModal(scope = 'judges') {
        pendingAdminAuthScope = scope;
        const modal = document.getElementById('modal_admin_auth');
        const pwd = document.getElementById('admin_auth_password');
        const err = document.getElementById('admin_auth_error');
        const subtitle = document.getElementById('admin_auth_subtitle');
        const desc = document.getElementById('admin_auth_desc');
        const btnText = document.getElementById('btn_submit_auth_text');

        if (scope === 'spider_scores') {
            if (subtitle) subtitle.textContent = 'Tampilkan label nilai pada Spider Chart';
            if (desc) desc.innerHTML = 'Label angka nilai pada Spider Chart disembunyikan secara default. Masukkan password akun Administrator untuk menampilkan angka/label nilai.';
            if (btnText) btnText.innerText = 'Tampilkan Nilai';
        } else {
            if (subtitle) subtitle.textContent = 'Buka nama asli dewan juri penilai';
            if (desc) desc.innerHTML = 'Untuk menjaga independensi penilaian, nama dewan juri disamarkan sebagai <strong>Juri 1, Juri 2, dst</strong>. Masukkan password akun Administrator untuk membuka nama asli dewan juri.';
            if (btnText) btnText.innerText = 'Buka Nama Juri';
        }

        if (err) {
            err.innerText = '';
            err.classList.add('hidden');
        }
        if (pwd) pwd.value = '';
        if (modal) modal.classList.remove('hidden');
        setTimeout(() => {
            if (pwd) pwd.focus();
        }, 100);
    }

    function closeAdminAuthModal() {
        const modal = document.getElementById('modal_admin_auth');
        if (modal) modal.classList.add('hidden');
    }

    function togglePasswordVisibility(inputId, iconId) {
        const input = document.getElementById(inputId);
        const icon = document.getElementById(iconId);
        if (!input) return;
        if (input.type === 'password') {
            input.type = 'text';
            if (icon) {
                icon.innerHTML = `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18" />`;
            }
        } else {
            input.type = 'password';
            if (icon) {
                icon.innerHTML = `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>`;
            }
        }
    }

    async function submitAdminAuth(event) {
        event.preventDefault();
        const pwdInput = document.getElementById('admin_auth_password');
        const errBox = document.getElementById('admin_auth_error');
        const btnSubmit = document.getElementById('btn_submit_auth');
        const btnText = document.getElementById('btn_submit_auth_text');

        if (!pwdInput || !pwdInput.value) return;

        errBox.classList.add('hidden');
        btnSubmit.disabled = true;
        btnText.innerText = 'Memverifikasi...';

        try {
            const response = await fetch('{{ route('qcc.circles.verify-admin-password') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    password: pwdInput.value,
                    scope: pendingAdminAuthScope
                })
            });

            const data = await response.json();

            if (response.ok && data.success) {
                const verifiedScope = pendingAdminAuthScope;
                closeAdminAuthModal();
                if (verifiedScope === 'spider_scores') {
                    setSpiderScoresState(true);
                } else {
                    setJudgeNamesState(true);
                }
            } else {
                errBox.innerText = data.message || 'Password Administrator tidak cocok.';
                errBox.classList.remove('hidden');
                pwdInput.select();
            }
        } catch (e) {
            errBox.innerText = 'Terjadi kesalahan sistem saat verifikasi. Silakan coba lagi.';
            errBox.classList.remove('hidden');
        } finally {
            btnSubmit.disabled = false;
            btnText.innerText = pendingAdminAuthScope === 'spider_scores' ? 'Tampilkan Nilai' : 'Buka Nama Juri';
        }
    }

    function setJudgeNamesState(revealed) {
        isJudgeNamesRevealed = revealed;
        const anonSpans = document.querySelectorAll('.judge-anon-name');
        const realSpans = document.querySelectorAll('.judge-real-name');
        const toggleBtn = document.getElementById('btn_toggle_judge_names');
        const toggleIcon = document.getElementById('icon_toggle_judge_names');

        anonSpans.forEach(el => el.classList.toggle('hidden', revealed));
        realSpans.forEach(el => el.classList.toggle('hidden', !revealed));

        if (toggleBtn && toggleIcon) {
            if (revealed) {
                toggleBtn.className = 'p-2 sm:p-2.5 rounded-xl bg-amber-100 hover:bg-amber-200 text-amber-900 border border-amber-300 transition inline-flex items-center justify-center shadow-2xs';
                toggleBtn.title = 'Sembunyikan Nama Juri';
                toggleBtn.setAttribute('aria-label', 'Sembunyikan Nama Juri');
                toggleIcon.className = 'w-4 h-4 text-amber-700';
                toggleIcon.innerHTML = `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />`;
            } else {
                toggleBtn.className = 'p-2 sm:p-2.5 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 transition inline-flex items-center justify-center shadow-2xs';
                toggleBtn.title = 'Tampilkan Nama Juri (Verifikasi Password Admin)';
                toggleBtn.setAttribute('aria-label', 'Tampilkan Nama Juri');
                toggleIcon.className = 'w-4 h-4 text-slate-600';
                toggleIcon.innerHTML = `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>`;
            }
        }
    }

    // Mapping dewan juri yang menilai pada masing-masing tahap
    const deleteStageJudgesMap = {
        'all': [
            @foreach($allEvaluatingJudges as $idx => $j)
                { id: {{ $j->id }}, name: @json($j->name ?? ('Juri ' . ($idx + 1))) },
            @endforeach
        ],
        @foreach($stagesMatrix as $sId => $sData)
        '{{ $sId }}': [
            @foreach($sData['judges'] as $idx => $j)
                { id: {{ $j->id }}, name: @json($j->name ?? ('Juri ' . ($idx + 1))) },
            @endforeach
        ],
        @endforeach
    };

    function openDeleteAssessmentModal() {
        const modal = document.getElementById('deleteAssessmentModal');
        goToDeleteStep1();
        const stageSelect = document.getElementById('del_stage_select');
        if (stageSelect) stageSelect.value = 'all';
        onDeleteStageChange();
        const pwdInput = document.getElementById('del_admin_password');
        if (pwdInput) pwdInput.value = '';
        const errBox = document.getElementById('del_pwd_error');
        if (errBox) { errBox.innerText = ''; errBox.classList.add('hidden'); }
        if (modal) modal.classList.remove('hidden');
    }

    function closeDeleteAssessmentModal() {
        const modal = document.getElementById('deleteAssessmentModal');
        if (modal) modal.classList.add('hidden');
    }

    function goToDeleteStep1() {
        const s1 = document.getElementById('del_step_1');
        const s2 = document.getElementById('del_step_2');
        if (s1 && s2) {
            s1.classList.remove('hidden');
            s2.classList.add('hidden');
        }
    }

    function goToDeleteStep2() {
        updateDeleteSummary();
        const s1 = document.getElementById('del_step_1');
        const s2 = document.getElementById('del_step_2');
        if (s1 && s2) {
            s1.classList.add('hidden');
            s2.classList.remove('hidden');
        }
        const pwdInput = document.getElementById('del_admin_password');
        if (pwdInput) {
            setTimeout(() => pwdInput.focus(), 100);
        }
    }

    function onDeleteStageChange() {
        const stageSelect = document.getElementById('del_stage_select');
        const judgeSelect = document.getElementById('del_judge_select');
        if (!stageSelect || !judgeSelect) return;

        const stageId = stageSelect.value;
        const availableJudges = deleteStageJudgesMap[stageId] || [];

        judgeSelect.innerHTML = '';

        const optAll = document.createElement('option');
        optAll.value = 'all';
        optAll.textContent = (stageId === 'all') 
            ? 'Semua Dewan Juri (Semua Tahapan)' 
            : (availableJudges.length > 0 
                ? `Semua Dewan Juri pada Tahap ini (${availableJudges.length} Juri)` 
                : 'Semua Dewan Juri (Belum ada juri yang menilai tahap ini)');
        judgeSelect.appendChild(optAll);

        availableJudges.forEach((j, idx) => {
            const opt = document.createElement('option');
            opt.value = j.id;
            opt.textContent = `Juri ${idx + 1} - ${j.name}`;
            judgeSelect.appendChild(opt);
        });

        updateDeleteSummary();
    }

    function updateDeleteSummary() {
        const stageSelect = document.getElementById('del_stage_select');
        const judgeSelect = document.getElementById('del_judge_select');
        const summaryStage = document.getElementById('del_summary_stage');
        const summaryJudge = document.getElementById('del_summary_judge');

        if (stageSelect && summaryStage) {
            summaryStage.textContent = (stageSelect.selectedIndex >= 0) 
                ? stageSelect.options[stageSelect.selectedIndex].text 
                : 'Semua Tahap Penilaian';
        }
        if (judgeSelect && summaryJudge) {
            summaryJudge.textContent = (judgeSelect.selectedIndex >= 0) 
                ? judgeSelect.options[judgeSelect.selectedIndex].text 
                : 'Semua Dewan Juri';
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        const formDelete = document.getElementById('form_delete_assessment');
        if (formDelete) {
            formDelete.addEventListener('submit', function(e) {
                const pwdInput = document.getElementById('del_admin_password');
                const errBox = document.getElementById('del_pwd_error');
                if (!pwdInput || !pwdInput.value.trim()) {
                    e.preventDefault();
                    if (errBox) {
                        errBox.textContent = 'Password Administrator wajib diisi untuk verifikasi.';
                        errBox.classList.remove('hidden');
                    }
                    if (pwdInput) pwdInput.focus();
                    return false;
                }
                const btnSubmit = document.getElementById('btn_submit_delete_assessment');
                if (btnSubmit) {
                    btnSubmit.disabled = true;
                    btnSubmit.innerHTML = `
                        <svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                        </svg>
                        <span>Menghapus...</span>
                    `;
                }
            });
        }
    });

    function openEditStageFeedbackModal(btn) {
        const stageId = btn.dataset.stageId || '';
        const stageName = btn.dataset.stageName || '';
        const judgeId = btn.dataset.judgeId || '';
        const anonLabel = btn.dataset.anonLabel || '';
        const realName = btn.dataset.realName || '';
        const strengths = btn.dataset.strengths || '';
        const improvements = btn.dataset.improvements || '';

        document.getElementById('edit_fb_modal_title').innerText = 'Edit Catatan & Saran Evaluator';
        document.getElementById('edit_fb_stage_id').value = stageId;
        document.getElementById('edit_fb_stage_label').innerText = stageName;
        document.getElementById('edit_fb_judge_id_hidden').value = judgeId;
        document.getElementById('edit_fb_judge_label').innerText = isJudgeNamesRevealed ? realName : anonLabel;
        document.getElementById('edit_fb_strengths').value = strengths;
        document.getElementById('edit_fb_improvements').value = improvements;

        document.getElementById('edit_fb_judge_badge_wrap').classList.remove('hidden');
        document.getElementById('edit_fb_judge_select_wrap').classList.add('hidden');

        document.getElementById('editStageFeedbackModal').classList.remove('hidden');
    }

    function openAddStageFeedbackModal(btn) {
        const stageId = btn.dataset.stageId || '';
        const stageName = btn.dataset.stageName || '';
        const judges = JSON.parse(btn.dataset.judges || '[]');

        document.getElementById('edit_fb_modal_title').innerText = 'Tambah Catatan & Saran Evaluator';
        document.getElementById('edit_fb_stage_id').value = stageId;
        document.getElementById('edit_fb_stage_label').innerText = stageName;
        document.getElementById('edit_fb_strengths').value = '';
        document.getElementById('edit_fb_improvements').value = '';

        const selectEl = document.getElementById('edit_fb_judge_select');
        selectEl.innerHTML = '';
        judges.forEach(j => {
            const opt = document.createElement('option');
            opt.value = j.id;
            opt.textContent = isJudgeNamesRevealed ? j.real_name : j.anon_label;
            selectEl.appendChild(opt);
        });

        document.getElementById('edit_fb_judge_badge_wrap').classList.add('hidden');
        document.getElementById('edit_fb_judge_select_wrap').classList.remove('hidden');
        syncStageFeedbackModalJudgeSelection();

        document.getElementById('editStageFeedbackModal').classList.remove('hidden');
    }

    function syncStageFeedbackModalJudgeSelection() {
        const selectEl = document.getElementById('edit_fb_judge_select');
        if (selectEl) {
            document.getElementById('edit_fb_judge_id_hidden').value = selectEl.value;
        }
    }

    function closeEditStageFeedbackModal() {
        const modal = document.getElementById('editStageFeedbackModal');
        if (modal) modal.classList.add('hidden');
    }

    @auth
    @php
        $stageChartPayloads = [];
        foreach ($stagesMatrix as $sId => $sData) {
            if (count($sData['judges']) === 0) {
                continue;
            }

            $labels = [];
            $fullLabels = [];
            $avgSeries = [];
            foreach ($sData['criteria_rows'] as $row) {
                $crit = $row['criterion'];
                $labels[] = $crit->code ?: \Illuminate\Support\Str::limit($crit->title, 12);
                $fullLabels[] = ($crit->code ? $crit->code . ' - ' : '') . $crit->title;
                $avgSeries[] = $row['stats']['average'] !== null ? round((float) $row['stats']['average'], 2) : null;
            }

            $judgesSeries = [];
            foreach ($sData['judges'] as $idx => $judge) {
                $scores = [];
                foreach ($sData['criteria_rows'] as $row) {
                    $sc = $row['scores_by_judge'][$judge->id] ?? null;
                    $scores[] = $sc !== null ? round((float) $sc, 2) : null;
                }
                $judgesSeries[] = [
                    'id' => $judge->id,
                    'anon_name' => 'Juri ' . ($idx + 1),
                    'real_name' => $judge->name,
                    'stage_avg' => isset($sData['judge_stage_scores'][$judge->id])
                        ? round((float) $sData['judge_stage_scores'][$judge->id], 2)
                        : null,
                    'scores' => $scores,
                ];
            }

            $stageChartPayloads[(string) $sId] = [
                'stage_name' => $sData['category']->name,
                'weight' => number_format($sData['weight'], 0) . '%',
                'labels' => $labels,
                'full_labels' => $fullLabels,
                'average_series' => $avgSeries,
                'judges' => $judgesSeries,
            ];
        }
    @endphp
    const stageChartPayloads = @json($stageChartPayloads);
    const judgeChartColors = [
        '#2563eb', '#16a34a', '#f59e0b', '#dc2626',
        '#9333ea', '#0891b2', '#db2777', '#4f46e5',
    ];
    let stageLinearityChartInstance = null;
    let currentChartStageId = null;

    function openStageChartModal(stageId) {
        const modal = document.getElementById('stageLinearityChartModal');
        const payload = stageChartPayloads[String(stageId)];
        if (!modal || !payload) return;

        currentChartStageId = String(stageId);
        const badge = document.getElementById('chart_modal_stage_badge');
        if (badge) {
            badge.textContent = `${payload.stage_name} (Bobot ${payload.weight})`;
        }

        modal.classList.remove('hidden');
        renderStageLinearityChart(payload);
    }

    function closeStageChartModal() {
        const modal = document.getElementById('stageLinearityChartModal');
        if (modal) modal.classList.add('hidden');
    }

    function toggleChartYAxisScale() {
        if (currentChartStageId && stageChartPayloads[currentChartStageId]) {
            renderStageLinearityChart(stageChartPayloads[currentChartStageId]);
        }
    }

    function renderStageLinearityChart(payload) {
        const canvas = document.getElementById('stageLinearityChartCanvas');
        const pillsWrap = document.getElementById('chart_modal_judge_pills');
        const fullScaleCheckbox = document.getElementById('chart_scale_full_toggle');
        if (!canvas || typeof Chart === 'undefined') return;

        const useFullScale = fullScaleCheckbox ? fullScaleCheckbox.checked : false;
        const allNumericValues = [];

        if (pillsWrap) {
            pillsWrap.innerHTML = '';
        }

        const datasets = payload.judges.map((j, idx) => {
            const color = judgeChartColors[idx % judgeChartColors.length];
            const displayName = isJudgeNamesRevealed ? j.real_name : j.anon_name;

            j.scores.forEach(v => {
                if (v !== null) allNumericValues.push(v);
            });

            if (pillsWrap) {
                const pill = document.createElement('span');
                pill.className = 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl bg-white border border-slate-200 text-[11px] font-bold text-slate-700 shadow-2xs';
                const avgText = j.stage_avg !== null ? ` (${j.stage_avg.toFixed(2)})` : '';
                pill.innerHTML = `<span class="w-2.5 h-2.5 rounded-full flex-shrink-0" style="background-color: ${color}"></span><span></span>`;
                pill.querySelector('span:last-child').textContent = displayName + avgText;
                pillsWrap.appendChild(pill);
            }

            return {
                label: displayName,
                data: j.scores,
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

        payload.average_series.forEach(v => {
            if (v !== null) allNumericValues.push(v);
        });

        datasets.push({
            label: 'Average (Semua Juri)',
            data: payload.average_series,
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

        if (stageLinearityChartInstance) {
            stageLinearityChartInstance.destroy();
        }

        stageLinearityChartInstance = new Chart(canvas.getContext('2d'), {
            type: 'line',
            data: {
                labels: payload.labels,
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
                                const idx = items[0].dataIndex;
                                return payload.full_labels[idx] || items[0].label;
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
                        grid: {
                            display: false,
                        },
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
                        grid: {
                            color: '#e2e8f0',
                        },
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

    @php
        $stageSpiderPayloads = [];
        $allGroupedCats = [];
        $allSpiderFeedbacks = [];

        foreach ($stagesMatrix as $sId => $sData) {
            if (count($sData['judges']) === 0) {
                continue;
            }

            $groupedCats = [];
            foreach ($sData['criteria_rows'] as $row) {
                $crit = $row['criterion'];
                $catLabel = trim((string) ($crit->criterion_category ?? ''));
                if ($catLabel === '') {
                    $catLabel = $crit->title;
                }
                if (! isset($groupedCats[$catLabel])) {
                    $groupedCats[$catLabel] = [
                        'label' => $catLabel,
                        'values' => [],
                        'codes' => [],
                    ];
                }
                if (! isset($allGroupedCats[$catLabel])) {
                    $allGroupedCats[$catLabel] = [
                        'label' => $catLabel,
                        'values' => [],
                        'codes' => [],
                    ];
                }
                if ($row['stats']['average'] !== null) {
                    $avgFloat = (float) $row['stats']['average'];
                    $groupedCats[$catLabel]['values'][] = $avgFloat;
                    $allGroupedCats[$catLabel]['values'][] = $avgFloat;
                }
                if (! empty($crit->code)) {
                    $groupedCats[$catLabel]['codes'][] = $crit->code;
                    $allGroupedCats[$catLabel]['codes'][] = $crit->code;
                }
            }

            $spiderItems = [];
            foreach ($groupedCats as $grp) {
                $vals = $grp['values'];
                $avg = count($vals) > 0 ? round(array_sum($vals) / count($vals), 2) : null;
                $spiderItems[] = [
                    'label' => $grp['label'],
                    'average' => $avg,
                    'count' => count($grp['codes']) > 0 ? count($grp['codes']) : count($vals),
                    'codes' => implode(', ', $grp['codes']),
                ];
            }

            $spiderFeedbacks = [];
            $handledSpiderJudgeIds = [];
            foreach ($sData['judges'] as $idx => $judge) {
                $fb = $sData['judge_feedback'][$judge->id] ?? null;
                $handledSpiderJudgeIds[] = $judge->id;
                $strengthText = trim((string) ($fb['strengths'] ?? ''));
                $improvementText = trim((string) ($fb['improvements'] ?? ''));
                if ($strengthText !== '' || $improvementText !== '') {
                    $fbItem = [
                        'stage_name' => $sData['category']->name,
                        'anon_label' => 'Juri ' . ($idx + 1),
                        'real_name' => $judge->name ?? ('Juri ' . ($idx + 1)),
                        'strengths' => $strengthText,
                        'improvements' => $improvementText,
                    ];
                    $spiderFeedbacks[] = $fbItem;
                    $allSpiderFeedbacks[] = $fbItem;
                }
            }
            foreach (($sData['judge_feedback'] ?? []) as $jId => $fb) {
                if (in_array($jId, $handledSpiderJudgeIds, true)) {
                    continue;
                }
                $strengthText = trim((string) ($fb['strengths'] ?? ''));
                $improvementText = trim((string) ($fb['improvements'] ?? ''));
                if ($strengthText !== '' || $improvementText !== '') {
                    $fbItem = [
                        'stage_name' => $sData['category']->name,
                        'anon_label' => 'Juri Draft',
                        'real_name' => $fb['judge']->name ?? 'Juri Draft',
                        'strengths' => $strengthText,
                        'improvements' => $improvementText,
                    ];
                    $spiderFeedbacks[] = $fbItem;
                    $allSpiderFeedbacks[] = $fbItem;
                }
            }

            $stageSpiderPayloads[(string) $sId] = [
                'is_all_stages' => false,
                'stage_name' => $sData['category']->name,
                'weight' => number_format($sData['weight'], 0) . '%',
                'stage_avg' => $sData['stage_stats']['average'] !== null ? round((float) $sData['stage_stats']['average'], 2) : null,
                'stage_contribution' => number_format((float) $sData['stage_contribution'], 2),
                'cumulative_weighted_score' => round((float) ($sData['cumulative_weighted_score'] ?? 0), 2),
                'items' => $spiderItems,
                'feedbacks' => $spiderFeedbacks,
            ];
        }

        if (count($allGroupedCats) > 0) {
            $allSpiderItems = [];
            foreach ($allGroupedCats as $grp) {
                $vals = $grp['values'];
                $avg = count($vals) > 0 ? round(array_sum($vals) / count($vals), 2) : null;
                $allSpiderItems[] = [
                    'label' => $grp['label'],
                    'average' => $avg,
                    'count' => count($grp['codes']) > 0 ? count($grp['codes']) : count($vals),
                    'codes' => implode(', ', $grp['codes']),
                ];
            }

            $stageSpiderPayloads['all'] = [
                'is_all_stages' => true,
                'stage_name' => 'Semua Tahap Penilaian',
                'weight' => 'Semua Tahap',
                'stage_avg' => null,
                'stage_contribution' => null,
                'cumulative_weighted_score' => round((float) ($circle->final_score ?? $calculatedFinalScore), 2),
                'items' => $allSpiderItems,
                'feedbacks' => $allSpiderFeedbacks,
            ];
        }
    @endphp
    const stageSpiderPayloads = @json($stageSpiderPayloads);
    let stageSpiderChartInstance = null;
    let currentSpiderStageId = null;

    function openStageSpiderChartModal(stageId) {
        const modal = document.getElementById('stageSpiderChartModal');
        const payload = stageSpiderPayloads[String(stageId)];
        if (!modal || !payload) return;

        currentSpiderStageId = String(stageId);
        const badge = document.getElementById('spider_modal_stage_badge');
        if (badge) {
            badge.textContent = payload.is_all_stages
                ? payload.stage_name
                : `${payload.stage_name} (Bobot ${payload.weight})`;
        }

        const finalScoreBox = document.getElementById('spider_modal_final_score_box');
        if (finalScoreBox) {
            finalScoreBox.classList.toggle('hidden', !!payload.is_all_stages);
        }

        const cumulativeLabel = document.getElementById('spider_modal_cumulative_label');
        if (cumulativeLabel) {
            cumulativeLabel.textContent = payload.is_all_stages ? 'Seluruh Tahap' : 's/d Tahap Ini';
        }

        const cumulativeBox = document.getElementById('spider_modal_cumulative_box');
        if (cumulativeBox) {
            cumulativeBox.title = payload.is_all_stages
                ? 'Akumulasi nilai tertimbang seluruh tahap penilaian'
                : 'Akumulasi nilai tertimbang dari tahap awal sampai tahap ini';
        }

        const scoreEl = document.getElementById('spider_modal_final_score');
        const contribEl = document.getElementById('spider_modal_contribution');
        const cumulativeEl = document.getElementById('spider_modal_cumulative_score');
        if (scoreEl) {
            scoreEl.textContent = payload.stage_avg !== null && payload.stage_avg !== undefined
                ? Number(payload.stage_avg).toFixed(2)
                : '-';
        }
        if (contribEl) {
            contribEl.textContent = payload.stage_contribution ? `Bobot: ${payload.stage_contribution}` : '';
        }
        if (cumulativeEl) {
            cumulativeEl.textContent = payload.cumulative_weighted_score !== null && payload.cumulative_weighted_score !== undefined
                ? Number(payload.cumulative_weighted_score).toFixed(2)
                : '-';
        }

        modal.classList.remove('hidden');
        updateSpiderModalHeaderScoresVisibility();
        renderStageSpiderChart(payload);
        renderSpiderModalFeedback(payload);
    }

    function updateSpiderModalHeaderScoresVisibility() {
        const container = document.getElementById('spider_modal_scores_container');
        if (container) {
            container.classList.toggle('hidden', !isSpiderScoresRevealed);
        }
    }

    function closeStageSpiderChartModal() {
        const modal = document.getElementById('stageSpiderChartModal');
        if (modal) modal.classList.add('hidden');
    }

    function toggleSpiderChartScale() {
        if (currentSpiderStageId && stageSpiderPayloads[currentSpiderStageId]) {
            renderStageSpiderChart(stageSpiderPayloads[currentSpiderStageId]);
        }
    }

    function handleToggleSpiderScores() {
        if (isSpiderScoresRevealed) {
            setSpiderScoresState(false);
            fetch('{{ route('qcc.circles.hide-judges') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({ scope: 'spider_scores' })
            });
        } else {
            openAdminAuthModal('spider_scores');
        }
    }

    function setSpiderScoresState(revealed) {
        isSpiderScoresRevealed = revealed;
        updateSpiderModalHeaderScoresVisibility();
        const btn = document.getElementById('btn_toggle_spider_scores');
        const icon = document.getElementById('icon_toggle_spider_scores');
        const text = document.getElementById('text_toggle_spider_scores');

        if (btn && icon && text) {
            if (revealed) {
                btn.className = 'px-3 py-1.5 rounded-xl bg-amber-100 hover:bg-amber-200 text-amber-900 border border-amber-300 font-bold text-xs transition inline-flex items-center gap-1.5 shadow-2xs';
                btn.title = 'Sembunyikan Label Nilai';
                icon.className = 'w-3.5 h-3.5 text-amber-700';
                icon.innerHTML = `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />`;
                text.textContent = 'Sembunyikan Nilai';
            } else {
                btn.className = 'px-3 py-1.5 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 font-bold text-xs transition inline-flex items-center gap-1.5 shadow-2xs';
                btn.title = 'Tampilkan Label Nilai (Verifikasi Password Admin)';
                icon.className = 'w-3.5 h-3.5 text-slate-600';
                icon.innerHTML = `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>`;
                text.textContent = 'Tampilkan Nilai';
            }
        }

        if (currentSpiderStageId && stageSpiderPayloads[currentSpiderStageId]) {
            renderStageSpiderChart(stageSpiderPayloads[currentSpiderStageId]);
        }
    }

    function wrapRadarLabel(label, maxLineLength = 15) {
        const words = String(label || '').trim().split(/\s+/);
        if (words.length <= 1 && String(label || '').length <= maxLineLength) {
            return label;
        }
        const lines = [];
        let current = '';
        words.forEach(word => {
            if (!current) {
                current = word;
            } else if ((current + ' ' + word).length <= maxLineLength) {
                current += ' ' + word;
            } else {
                lines.push(current);
                current = word;
            }
        });
        if (current) lines.push(current);
        return lines;
    }

    function escapeSpiderHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function renderSpiderModalFeedback(payload) {
        const listEl = document.getElementById('spider_modal_feedback_list');
        const countEl = document.getElementById('spider_modal_feedback_count');
        if (!listEl) return;

        const feedbacks = payload.feedbacks || [];
        if (countEl) {
            countEl.textContent = `${feedbacks.length} Evaluator`;
        }

        if (feedbacks.length === 0) {
            const emptyMsg = payload.is_all_stages
                ? 'Belum ada catatan atau saran evaluator.'
                : 'Belum ada catatan atau saran evaluator untuk tahap ini.';
            listEl.innerHTML = `<p class="text-xs text-slate-400 italic py-2 text-center">${emptyMsg}</p>`;
            return;
        }

        listEl.innerHTML = feedbacks.map(fb => {
            const judgeName = isJudgeNamesRevealed ? fb.real_name : fb.anon_label;
            const stageTagHtml = payload.is_all_stages && fb.stage_name
                ? `<span class="px-2 py-0.5 rounded-md bg-sky-50 text-sky-700 border border-sky-200 font-bold text-[10px]">${escapeSpiderHtml(fb.stage_name)}</span>`
                : '';
            const strengthsHtml = fb.strengths
                ? `<div class="p-2.5 rounded-xl bg-emerald-50/70 border border-emerald-200/70">
                        <span class="block text-[10px] font-extrabold uppercase tracking-wider text-emerald-800 mb-1">1. Kelebihan &amp; Keunggulan (Strengths)</span>
                        <p class="text-xs text-slate-700 leading-relaxed whitespace-pre-line">${escapeSpiderHtml(fb.strengths)}</p>
                   </div>`
                : '';
            const improvementsHtml = fb.improvements
                ? `<div class="p-2.5 rounded-xl bg-amber-50/70 border border-amber-200/70">
                        <span class="block text-[10px] font-extrabold uppercase tracking-wider text-amber-800 mb-1">2. Saran Perbaikan (Opportunities for Improvement)</span>
                        <p class="text-xs text-slate-700 leading-relaxed whitespace-pre-line">${escapeSpiderHtml(fb.improvements)}</p>
                   </div>`
                : '';

            return `
                <div class="p-3 rounded-xl bg-white border border-slate-200/80 space-y-2">
                    <div class="flex items-center flex-wrap gap-2">
                        ${stageTagHtml}
                        <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-800 font-bold text-[11px]">${escapeSpiderHtml(judgeName)}</span>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5">
                        ${strengthsHtml}
                        ${improvementsHtml}
                    </div>
                </div>
            `;
        }).join('');
    }

    @php
        $spiderCircleMeta = [
            'code' => $circle->circle_code,
            'name' => $circle->circle_name,
            'department' => $circle->department->name ?? '-',
            'theme' => $circle->theme_title,
        ];
    @endphp
    const spiderCircleMeta = @json($spiderCircleMeta);

    function buildStagePdfTitle(stageLabel) {
        const clean = (s) => String(s ?? '').replace(/[\\/:*?"<>|]+/g, ' ').replace(/\s+/g, ' ').trim();
        return [clean(stageLabel), clean(spiderCircleMeta.name), clean(spiderCircleMeta.theme)]
            .filter(Boolean)
            .join(' - ');
    }

    function printWithTemporaryTitle(targetWindow, customTitle) {
        const originalTitle = document.title;
        let restored = false;
        const restoreTitle = () => {
            if (restored) return;
            restored = true;
            document.title = originalTitle;
        };

        document.title = customTitle;
        window.addEventListener('afterprint', restoreTitle, { once: true });
        if (targetWindow && targetWindow !== window) {
            targetWindow.addEventListener('afterprint', restoreTitle, { once: true });
        }

        targetWindow.focus();
        targetWindow.print();
        setTimeout(restoreTitle, 1500);
    }

    function printSummaryMatrixPdf() {
        printWithTemporaryTitle(window, buildStagePdfTitle(currentMatrixStageTabLabel));
    }

    function exportSpiderChartPdf() {
        const payload = currentSpiderStageId ? stageSpiderPayloads[currentSpiderStageId] : null;
        const iframe = document.getElementById('spider_pdf_print_frame');
        if (!payload || !stageSpiderChartInstance || !iframe) return;

        const chartImgSrc = stageSpiderChartInstance.toBase64Image('image/png', 1.0);
        const feedbacks = payload.feedbacks || [];

        const feedbackRowsHtml = feedbacks.length > 0
            ? feedbacks.map(fb => {
                const judgeName = isJudgeNamesRevealed ? fb.real_name : fb.anon_label;
                const stageMeta = payload.is_all_stages && fb.stage_name
                    ? `<span class="badge stage" style="margin-right: 6px;">${escapeSpiderHtml(fb.stage_name)}</span>`
                    : '';
                return `
                    <div class="fb-card">
                        <div class="fb-judge">${stageMeta}${escapeSpiderHtml(judgeName)}</div>
                        <div class="fb-grid">
                            ${fb.strengths ? `<div class="fb-box strength"><div class="fb-label">1. Kelebihan &amp; Keunggulan (Strengths)</div><div class="fb-text">${escapeSpiderHtml(fb.strengths)}</div></div>` : ''}
                            ${fb.improvements ? `<div class="fb-box improve"><div class="fb-label">2. Saran Perbaikan (Opportunities for Improvement)</div><div class="fb-text">${escapeSpiderHtml(fb.improvements)}</div></div>` : ''}
                        </div>
                    </div>
                `;
            }).join('')
            : `<p class="empty-note">${payload.is_all_stages ? 'Belum ada catatan atau saran evaluator.' : 'Belum ada catatan atau saran evaluator untuk tahap ini.'}</p>`;

        let scoreBadgeHtml = '';
        if (isSpiderScoresRevealed) {
            if (payload.is_all_stages) {
                scoreBadgeHtml = `<span class="badge score">Total Tertimbang (Seluruh Tahap): ${Number(payload.cumulative_weighted_score ?? 0).toFixed(2)}</span>`;
            } else if (payload.stage_avg !== null) {
                scoreBadgeHtml =
                    `<span class="badge score">Nilai Tahap: ${Number(payload.stage_avg).toFixed(2)} / 100</span>` +
                    `<span class="badge score">Total Tertimbang (s/d Tahap Ini): ${Number(payload.cumulative_weighted_score ?? 0).toFixed(2)}</span>`;
            }
        }

        const stageBadgeText = payload.is_all_stages
            ? payload.stage_name
            : `${payload.stage_name} (Bobot ${payload.weight})`;

        const pdfTitle = buildStagePdfTitle(payload.stage_name);

        const doc = iframe.contentWindow.document;
        doc.open();
        doc.write('<' + '!DOCTYPE html><' + 'html lang="id"><' + 'head><meta charset="UTF-8"><' + '/head><' + 'body><' + '/body><' + '/html>');
        doc.close();

        doc.title = pdfTitle;

        const styleEl = doc.createElement('style');
        styleEl.textContent = `
            @page { size: A4 portrait; margin: 0; }
            * { box-sizing: border-box; }
            body { font-family: "Plus Jakarta Sans", Arial, sans-serif; color: #0f172a; margin: 0; padding: 0 12mm; font-size: 12px; }
            .print-shell { width: 100%; border-collapse: collapse; }
            .print-shell > thead > tr > td,
            .print-shell > tbody > tr > td,
            .print-shell > tfoot > tr > td { padding: 0; border: 0; vertical-align: top; }
            .page-margin { height: 12mm; }
            .header { border-bottom: 2px solid #e2e8f0; padding-bottom: 10px; margin-bottom: 14px; }
            .meta { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 6px; }
            .badge { display: inline-block; padding: 3px 8px; border-radius: 6px; font-size: 10px; font-weight: 700; background: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe; }
            .badge.stage { background: #e0f2fe; color: #0369a1; border-color: #bae6fd; }
            .badge.score { background: #fef08a; color: #0f172a; border-color: #facc15; }
            h1 { font-size: 18px; margin: 2px 0; font-weight: 800; }
            .theme { font-size: 11px; color: #475569; margin: 2px 0 0; }
            .chart-wrap { text-align: center; border: 1px solid #e2e8f0; border-radius: 12px; padding: 10px; margin-bottom: 14px; background: #f8fafc; }
            .chart-wrap img { max-width: 100%; max-height: 460px; height: auto; }
            .section-title { font-size: 13px; font-weight: 800; margin: 0 0 8px; padding-bottom: 4px; border-bottom: 1px solid #e2e8f0; }
            .fb-card { border: 1px solid #e2e8f0; border-radius: 10px; padding: 10px; margin-bottom: 8px; page-break-inside: avoid; }
            .fb-judge { font-size: 11px; font-weight: 800; color: #1e293b; margin-bottom: 6px; }
            .fb-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
            .fb-box { border-radius: 8px; padding: 8px; border: 1px solid #e2e8f0; }
            .fb-box.strength { background: #ecfdf5; border-color: #a7f3d0; }
            .fb-box.improve { background: #fffbeb; border-color: #fde68a; }
            .fb-label { font-size: 9px; font-weight: 800; text-transform: uppercase; margin-bottom: 4px; color: #334155; }
            .fb-text { font-size: 11px; line-height: 1.45; white-space: pre-line; color: #1e293b; }
            .empty-note { font-size: 11px; color: #64748b; font-style: italic; }
        `;
        doc.head.appendChild(styleEl);

        doc.body.innerHTML = `
            <table class="print-shell">
                <thead><tr><td><div class="page-margin"></div></td></tr></thead>
                <tbody><tr><td>
                    <div class="header">
                        <div class="meta">
                            <span class="badge">${escapeSpiderHtml(spiderCircleMeta.code)}</span>
                            <span class="badge">${escapeSpiderHtml(spiderCircleMeta.department)}</span>
                            <span class="badge stage">${escapeSpiderHtml(stageBadgeText)}</span>
                            ${scoreBadgeHtml}
                        </div>
                        <h1>${escapeSpiderHtml(spiderCircleMeta.name)}</h1>
                        <p class="theme">"${escapeSpiderHtml(spiderCircleMeta.theme)}"</p>
                    </div>
                    <div class="chart-wrap">
                        <img id="pdf_spider_img" src="${chartImgSrc}" alt="Spider Chart Kategori Kriteria">
                    </div>
                    <h2 class="section-title">Catatan &amp; Saran Evaluator</h2>
                    ${feedbackRowsHtml}
                </td></tr></tbody>
                <tfoot><tr><td><div class="page-margin"></div></td></tr></tfoot>
            </table>
        `;

        const triggerPrint = () => {
            printWithTemporaryTitle(iframe.contentWindow, pdfTitle);
        };

        const imgEl = doc.getElementById('pdf_spider_img');
        if (imgEl && !imgEl.complete) {
            imgEl.onload = triggerPrint;
        } else {
            setTimeout(triggerPrint, 120);
        }
    }

    function renderStageSpiderChart(payload) {
        const canvas = document.getElementById('stageSpiderChartCanvas');
        const hintEl = document.getElementById('spider_modal_few_categories_hint');
        const zoomCheckbox = document.getElementById('spider_scale_zoom_toggle');
        if (!canvas || typeof Chart === 'undefined') return;

        const items = payload.items || [];
        if (hintEl) {
            hintEl.classList.toggle('hidden', items.length >= 3 || items.length === 0);
        }

        const labels = items.map(i => wrapRadarLabel(i.label, 22));
        const dataValues = items.map(i => i.average);
        const numericVals = dataValues.filter(v => v !== null);

        const useZoom = zoomCheckbox ? zoomCheckbox.checked : true;
        let rMin = 0;
        let rMax = 100;
        if (useZoom && numericVals.length > 0) {
            const minVal = Math.min(...numericVals);
            const maxVal = Math.max(...numericVals);
            const span = Math.max(2, maxVal - minVal);
            rMin = Math.max(0, Math.floor(minVal - Math.max(1.5, span * 0.28)));
            rMax = Math.min(100, Math.ceil(maxVal + Math.max(1.0, span * 0.15)));
            if (rMax - rMin < 4) {
                rMin = Math.max(0, rMax - 4);
            }
        }

        if (stageSpiderChartInstance) {
            stageSpiderChartInstance.destroy();
        }

        stageSpiderChartInstance = new Chart(canvas.getContext('2d'), {
            type: 'radar',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Profil Kategori Kriteria',
                    data: dataValues,
                    borderColor: '#0284c7',
                    backgroundColor: 'rgba(2, 132, 199, 0.22)',
                    borderWidth: 2.5,
                    pointRadius: 5,
                    pointHoverRadius: 7,
                    pointBackgroundColor: '#ffffff',
                    pointBorderColor: '#0284c7',
                    pointBorderWidth: 2.5,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                layout: {
                    padding: {
                        left: 16,
                        right: 16,
                        top: 8,
                        bottom: 8,
                    },
                },
                plugins: {
                    legend: {
                        display: false,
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
                            title: function(ctxItems) {
                                if (!ctxItems.length) return '';
                                const idx = ctxItems[0].dataIndex;
                                return items[idx]?.label || '';
                            },
                            label: function(ctx) {
                                const item = items[ctx.dataIndex];
                                const extra = item?.codes ? ` (${item.codes})` : '';
                                if (!isSpiderScoresRevealed) {
                                    return ` Nilai disembunyikan${extra}`;
                                }
                                const val = ctx.parsed.r;
                                const valStr = val !== null && val !== undefined ? Number(val).toFixed(2) : '-';
                                return ` Average: ${valStr}${extra}`;
                            },
                        },
                    },
                },
                scales: {
                    r: {
                        min: rMin,
                        max: rMax,
                        ticks: {
                            display: isSpiderScoresRevealed,
                            stepSize: useZoom ? undefined : 20,
                            backdropColor: 'transparent',
                            font: {
                                family: '"Plus Jakarta Sans", Inter, sans-serif',
                                size: 10,
                                weight: '600',
                            },
                            color: '#64748b',
                        },
                        grid: {
                            color: '#cbd5e1',
                        },
                        angleLines: {
                            color: '#cbd5e1',
                        },
                        pointLabels: {
                            padding: 8,
                            font: {
                                family: '"Plus Jakarta Sans", Inter, sans-serif',
                                size: 11,
                                weight: '700',
                                lineHeight: 1.2,
                            },
                            color: '#1e293b',
                        },
                    },
                },
            },
        });
    }

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeStageChartModal();
            closeStageSpiderChartModal();
        }
    });
    @endauth
</script>
@endpush

