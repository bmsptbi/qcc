<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Assessment;
use App\Models\AssessmentCriterion;
use App\Models\AssessmentPeriod;
use App\Models\AssessmentScore;
use App\Models\AssessmentStageFeedback;
use App\Models\Circle;
use App\Models\CircleCategory;
use App\Models\CriteriaCategory;
use App\Models\Department;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QccAssessmentController extends Controller
{
    /**
     * Cache skor rata-rata per tahap per tahun untuk evaluasi aturan Top N dalam 1 request.
     *
     * @var array<int, array<int, array<int, float>>>
     */
    private array $cohortStageScoresCache = [];

    /**
     * Dashboard & Circle Overview
     */
    public function index(Request $request): View
    {
        $currentYear = (int) date('Y');
        if ($request->filled('year')) {
            $activeYear = $request->query('year') === 'all' ? 'all' : (int) $request->query('year');
            session(['active_year' => $activeYear]);
        } else {
            $activeYear = $currentYear;
            session(['active_year' => $currentYear]);
        }

        $activePeriod = null;
        if ($activeYear !== 'all') {
            $activePeriod = AssessmentPeriod::where('year', $activeYear)->first();
        }
        if (! $activePeriod) {
            $activePeriod = AssessmentPeriod::where('status', 'active')->latest()->first()
                ?? AssessmentPeriod::latest()->first();
        }

        $categories = CircleCategory::where('is_active', true)->get();
        $departments = Department::where('is_active', true)->orderBy('display_order', 'asc')->get();

        $query = Circle::with(['category', 'department', 'leader', 'facilitator', 'members'])
            ->withCount(['members', 'assessments']);

        // Bersihkan data lama berstatus 'Bronze'
        Circle::where('award_level', 'Bronze')->update(['award_level' => null]);

        if ($activeYear !== 'all') {
            $query->where('year', $activeYear);
        }

        if ($request->filled('department')) {
            $query->where('department_id', $request->department);
        }

        if ($request->filled('status')) {
            if ($request->status === 'evaluated') {
                $query->whereIn('status', ['evaluated', 'awarded']);
            } else {
                $query->where('status', $request->status);
            }
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('circle_name', 'like', "%{$search}%")
                    ->orWhere('circle_code', 'like', "%{$search}%")
                    ->orWhere('theme_title', 'like', "%{$search}%");
            });
        }

        $sort = $request->input('sort', 'status');
        $direction = strtolower($request->input('direction', 'asc')) === 'desc' ? 'desc' : 'asc';

        switch ($sort) {
            case 'code':
            case 'circle_code':
                $query->orderBy('circle_code', $direction)->orderBy('id', 'asc');
                break;
            case 'name':
            case 'circle_name':
                $query->orderBy('circle_name', $direction)->orderBy('id', 'asc');
                break;
            case 'theme':
            case 'theme_title':
                $query->orderBy('theme_title', $direction)->orderBy('id', 'asc');
                break;
            case 'department':
                $query->orderBy(Department::select('name')->whereColumn('departments.id', 'circles.department_id'), $direction)
                    ->orderBy('id', 'asc');
                break;
            case 'schedule':
            case 'presentation_schedule':
                $query->orderByRaw("presentation_schedule IS NULL, presentation_schedule {$direction}")
                    ->orderBy('id', 'asc');
                break;
            case 'score':
            case 'final_score':
                $query->orderByRaw("final_score IS NULL, final_score {$direction}")
                    ->orderBy('id', 'asc');
                break;
            case 'status':
            default:
                if ($direction === 'desc') {
                    $query->orderByRaw("FIELD(status, 'submitted', 'verified', 'evaluating', 'evaluated') ASC");
                } else {
                    $query->orderByRaw("FIELD(status, 'evaluated', 'evaluating', 'verified', 'submitted') ASC");
                }
                $query->orderBy('circle_code', 'asc')
                    ->orderBy('id', 'asc');
                break;
        }

        $circles = $query->get();

        $statsQuery = Circle::query();
        if ($activeYear !== 'all') {
            $statsQuery->where('year', $activeYear);
        }

        $stats = [
            'total' => (clone $statsQuery)->count(),
            'total_circles' => (clone $statsQuery)->count(),
            'submitted' => (clone $statsQuery)->where('status', 'submitted')->count(),
            'verified' => (clone $statsQuery)->where('status', 'verified')->count(),
            'evaluating' => (clone $statsQuery)->where('status', 'evaluating')->count(),
            'evaluated' => (clone $statsQuery)->whereIn('status', ['evaluated', 'awarded'])->count(),
        ];

        // Statistik circle per departemen untuk visualisasi bar chart
        $departmentStats = Department::where('is_active', true)
            ->withCount(['circles' => function ($q) use ($activeYear) {
                if ($activeYear !== 'all') {
                    $q->where('year', $activeYear);
                }
            }])
            ->orderBy('display_order', 'asc')
            ->get()
            ->map(function ($d) {
                return [
                    'id' => $d->id,
                    'name' => $d->name,
                    'code' => $d->code ?? $d->name,
                    'count' => (int) $d->circles_count,
                ];
            });

        $noDeptCount = (clone $statsQuery)->where(function ($q) {
            $q->whereNull('department_id')
                ->orWhereNotIn('department_id', Department::where('is_active', true)->select('id'));
        })->count();

        if ($noDeptCount > 0) {
            $departmentStats->push([
                'id' => 0,
                'name' => 'Lainnya',
                'code' => 'OTHER',
                'count' => (int) $noDeptCount,
            ]);
        }

        // Filter hanya departemen yang memiliki circle (> 0) dan urutkan terbanyak di awal
        $departmentStats = $departmentStats->filter(fn ($d) => $d['count'] > 0)->sortByDesc('count')->values();

        // Active judge in session or default to Judge 1 for convenient testing
        $currentJudgeId = session('active_judge_id', User::role('judge')->first()?->id);
        $currentJudge = User::find($currentJudgeId) ?? User::role('judge')->first();
        $allJudges = User::where(fn ($q) => $q->role('judge')->orWhere(fn ($sq) => $sq->role('admin')))->get();
        $queryYear = $activeYear !== 'all' ? (int) $activeYear : (int) date('Y');
        $criteriaStages = CriteriaCategory::getOrderedForYear($queryYear);

        // Preload kategori & skor seluruh circle pada periode aktif untuk Dashboard Tahapan Penilaian (tanpa N+1 query)
        $maxDeviationSetting = (float) AppSetting::getValue('max_deviation_percentage', 15.0);
        $sequentialStageEnabled = AppSetting::getValue('sequential_stage_assessment', '1') === '1';

        $allCategoriesByYear = $this->getCategoriesByYear();

        $fallbackYearCategories = $allCategoriesByYear->get($queryYear)
            ?? $allCategoriesByYear->get(2026)
            ?? collect();

        $allPeriodCircles = (clone $statsQuery)
            ->with(['assessments.judge', 'assessments.scores'])
            ->get();

        $hasAnyTopN = $allCategoriesByYear->flatten(1)->contains(fn ($c) => $c->usesTopNPassing());
        $cohortScoresByYear = $hasAnyTopN
            ? $this->buildCohortStageScores($allPeriodCircles, $allCategoriesByYear, $fallbackYearCategories, $maxDeviationSetting)
            : [];

        $circleStageMap = [];
        $stageProgressSummary = [];

        foreach ($criteriaStages as $idx => $stageCat) {
            $stageProgressSummary[$stageCat->id] = [
                'id' => $stageCat->id,
                'order' => $idx + 1,
                'name' => $stageCat->name,
                'weight' => (float) $stageCat->weight_percentage,
                'passing_type' => $stageCat->usesTopNPassing() ? 'top_n' : 'score',
                'passing_top_n' => $stageCat->usesTopNPassing() ? (int) $stageCat->passing_top_n : null,
                'min_passing_score' => $stageCat->usesScorePassing() ? (float) $stageCat->min_passing_score : null,
                'has_passing_rule' => $stageCat->hasPassingRule(),
                'passing_rule_label' => $stageCat->passingRuleLabel(),
                'assessed_count' => 0,
                'passed_count' => 0,
                'failed_count' => 0,
                'ready_count' => 0,
                'locked_count' => 0,
                'avg_scores' => [],
                'avg_score' => null,
            ];
        }

        foreach ($allPeriodCircles as $periodCircle) {
            $cYear = (int) ($periodCircle->year ?? 2026);
            $cCategories = $allCategoriesByYear->get($cYear) ?? $fallbackYearCategories;
            $cMatrix = $this->buildAssessmentMatrix(
                $periodCircle,
                $cCategories,
                $maxDeviationSetting,
                $sequentialStageEnabled,
                $cohortScoresByYear[$cYear] ?? []
            );
            $isVerifiable = in_array($periodCircle->status, ['verified', 'evaluating', 'evaluated', 'awarded'], true);

            $perCircleStatuses = [];
            foreach ($cMatrix['stages'] as $sId => $sData) {
                $passingStatus = $sData['passing_status'];
                $isUnlocked = $sData['is_unlocked'] && $isVerifiable;
                $effectiveBucket = match (true) {
                    $passingStatus === 'passed' => 'passed',
                    $passingStatus === 'failed' => 'failed',
                    $isUnlocked => 'ready',
                    default => 'locked',
                };

                $perCircleStatuses[$sId] = [
                    'stage_id' => $sId,
                    'stage_name' => $sData['category']->name,
                    'average' => $sData['stage_stats']['average'],
                    'passing_type' => $sData['passing_type'],
                    'passing_top_n' => $sData['passing_top_n'],
                    'min_passing_score' => $sData['min_passing_score'],
                    'stage_rank' => $sData['stage_rank'],
                    'stage_cohort_total' => $sData['stage_cohort_total'],
                    'passing_status' => $passingStatus,
                    'is_unlocked' => $isUnlocked,
                    'lock_reason' => ! $isVerifiable ? 'Circle belum diverifikasi.' : $sData['lock_reason'],
                    'bucket' => $effectiveBucket,
                ];

                if (isset($stageProgressSummary[$sId])) {
                    if ($sData['has_scores'] && $sData['stage_stats']['average'] !== null) {
                        $stageProgressSummary[$sId]['assessed_count']++;
                        $stageProgressSummary[$sId]['avg_scores'][] = (float) $sData['stage_stats']['average'];
                    }
                    $stageProgressSummary[$sId][$effectiveBucket.'_count']++;
                }
            }

            $circleStageMap[$periodCircle->id] = $perCircleStatuses;
        }

        foreach ($stageProgressSummary as $sId => $summary) {
            $scoresArr = $summary['avg_scores'];
            $stageProgressSummary[$sId]['avg_score'] = count($scoresArr) > 0
                ? round(array_sum($scoresArr) / count($scoresArr), 2)
                : null;
            unset($stageProgressSummary[$sId]['avg_scores']);
        }

        $filterStageId = $request->filled('stage_id') ? (int) $request->query('stage_id') : null;
        $filterStageStatus = in_array($request->query('stage_status'), ['passed', 'failed', 'ready', 'locked', 'assessed'], true)
            ? $request->query('stage_status')
            : null;

        foreach ($circles as $c) {
            $c->setAttribute('stage_statuses', $circleStageMap[$c->id] ?? []);
        }

        if ($filterStageId && $filterStageStatus) {
            $circles = $circles->filter(function ($c) use ($filterStageId, $filterStageStatus) {
                $statuses = $c->getAttribute('stage_statuses') ?? [];
                $st = $statuses[$filterStageId] ?? null;
                if (! $st) {
                    return false;
                }
                if ($filterStageStatus === 'assessed') {
                    return in_array($st['passing_status'], ['passed', 'failed'], true);
                }

                return $st['bucket'] === $filterStageStatus;
            })->values();
        }

        return view('qcc.index', compact(
            'activePeriod',
            'categories',
            'departments',
            'circles',
            'stats',
            'departmentStats',
            'currentJudge',
            'allJudges',
            'criteriaStages',
            'stageProgressSummary',
            'sequentialStageEnabled',
            'filterStageId',
            'filterStageStatus',
            'activeYear'
        ));
    }

    /**
     * Circle Detail Page
     */
    public function show(Circle $circle): View|RedirectResponse
    {
        if (! Auth::check()) {
            return redirect()->guest(route('login'))->with('error', 'Silakan masuk/login terlebih dahulu untuk melihat detail circle.');
        }
        $circle->load([
            'period',
            'category',
            'department',
            'leader',
            'facilitator',
            'members',
            'assessments.judge.department',
            'assessments.scores.criterion.category',
            'assessments.stageFeedbacks',
        ]);

        $currentJudgeId = session('active_judge_id', User::role('judge')->first()?->id);
        $currentJudge = User::find($currentJudgeId);

        $myAssessment = $circle->assessments->firstWhere('judge_id', $currentJudgeId);
        $circleYear = (int) ($circle->year ?? 2026);
        $categories = CriteriaCategory::getOrderedForYear($circleYear);
        $criteriaStages = $categories;
        $allJudges = User::where(fn ($q) => $q->role('judge')->orWhere(fn ($sq) => $sq->role('admin')))->get();

        $sequentialStageEnabled = AppSetting::getValue('sequential_stage_assessment', '1') === '1';

        $matrixData = $this->buildAssessmentMatrix($circle, $categories, null, $sequentialStageEnabled);
        $stagesMatrix = $matrixData['stages'];
        $allEvaluatingJudges = $matrixData['all_evaluating_judges'];
        $calculatedFinalScore = $matrixData['final_score'];

        if ((float) $circle->final_score !== (float) $calculatedFinalScore) {
            $circle->final_score = $calculatedFinalScore;
            $circle->saveQuietly();
        }

        return view('qcc.show', compact(
            'circle',
            'currentJudge',
            'myAssessment',
            'categories',
            'criteriaStages',
            'allJudges',
            'stagesMatrix',
            'allEvaluatingJudges',
            'calculatedFinalScore',
            'sequentialStageEnabled'
        ));
    }

    /**
     * Mobile-Optimized Assessment Form for Judges
     */
    public function assess(Request $request, Circle $circle): View|RedirectResponse
    {
        if (! in_array($circle->status, ['verified', 'evaluating', 'evaluated', 'awarded'])) {
            return redirect()->route('qcc.circles.show', $circle)
                ->with('error', 'Circle ini belum diverifikasi. Penilaian hanya dapat dilakukan setelah status Circle minimal "Verified".');
        }

        $circle->load(['period', 'category', 'department', 'leader', 'facilitator', 'members']);
        $circleYear = (int) ($circle->year ?? 2026);

        $allJudges = User::where(fn ($q) => $q->role('judge')->orWhere(fn ($sq) => $sq->role('admin')))->get();
        $allowedJudgeIds = [];

        // Deteksi jika link dikhususkan untuk multiple juri (?judges=1,3)
        if ($request->filled('judges')) {
            $allowedJudgeIds = array_values(array_map('intval', array_filter(explode(',', (string) $request->query('judges')))));
        }

        // Setup Tahap Penilaian yang Aktif / Terkunci
        $activeCategoryId = $request->query('category_id') ?? $request->query('stage_id');
        if (! $activeCategoryId && $request->filled('stage')) {
            $stageName = $request->query('stage');
            $matched = CriteriaCategory::where('year', $circleYear)
                ->where(fn ($q) => $q->where('stage', $stageName)->orWhere('name', 'like', "%{$stageName}%"))
                ->first();
            if ($matched) {
                $activeCategoryId = $matched->id;
            }
        }

        $isStageLocked = false;
        $lockedCategory = null;
        if ($activeCategoryId && $activeCategoryId !== 'all') {
            $lockedCategory = CriteriaCategory::with(['criteria' => fn ($q) => $q->where('is_active', true)])->find($activeCategoryId);
            if ($lockedCategory) {
                $isStageLocked = true;
            } else {
                $activeCategoryId = 'all';
            }
        } else {
            $activeCategoryId = 'all';
        }

        // Resolusi Juri Aktif:
        // Selalu tampil memilih nama juri dulu saat membuka form (tidak mengambil dari cache session)
        $currentJudge = null;
        $mustSelectJudge = true;

        if ($request->filled('judge_id')) {
            $chosenJudge = User::where(fn ($q) => $q->role('judge')->orWhere(fn ($sq) => $sq->role('admin')))
                ->find($request->query('judge_id'));

            if ($chosenJudge) {
                $currentJudge = $chosenJudge;
                $mustSelectJudge = false;
                session(['active_judge_id' => $currentJudge->id]);
            }
        } else {
            // Bersihkan session active_judge_id agar tidak memakai cache juri lama
            session()->forget('active_judge_id');
        }

        // Tentukan daftar juri yang boleh dipilih pada form
        $selectableJudges = ! empty($allowedJudgeIds)
            ? $allJudges->whereIn('id', $allowedJudgeIds)
            : $allJudges;

        // Get all criteria grouped by category for this circle's year
        $categoriesWithCriteria = CriteriaCategory::getOrderedForYear($circleYear);

        // Evaluasi status kelolosan & keterbukaan tiap tahap (sequential assessment gating)
        $matrixForEligibility = $this->buildAssessmentMatrix($circle, $categoriesWithCriteria);
        $stageEligibility = collect($matrixForEligibility['stages'])->mapWithKeys(fn ($s, $id) => [
            $id => [
                'is_unlocked' => $s['is_unlocked'],
                'lock_reason' => $s['lock_reason'],
                'passing_status' => $s['passing_status'],
                'passing_type' => $s['passing_type'],
                'passing_top_n' => $s['passing_top_n'],
                'min_passing_score' => $s['min_passing_score'],
                'stage_rank' => $s['stage_rank'],
                'stage_cohort_total' => $s['stage_cohort_total'],
                'average' => $s['stage_stats']['average'],
            ],
        ])->all();
        $sequentialStageEnabled = AppSetting::getValue('sequential_stage_assessment', '1') === '1';

        $lockedStageBlockedReason = null;
        if ($isStageLocked && $lockedCategory) {
            $lockedInfo = $stageEligibility[$lockedCategory->id] ?? null;
            if ($lockedInfo && ! $lockedInfo['is_unlocked']) {
                $lockedStageBlockedReason = $lockedInfo['lock_reason'] ?? 'Tahap penilaian sebelumnya belum diselesaikan atau belum memenuhi batas nilai lolos.';
            }
        }

        // Ambil data penilaian yang sudah pernah diisi oleh juri aktif
        $existingAssessment = $currentJudge
            ? Assessment::with(['scores', 'stageFeedbacks'])
                ->where('circle_id', $circle->id)
                ->where('judge_id', $currentJudge->id)
                ->first()
            : null;

        $existingScores = $existingAssessment
            ? $existingAssessment->scores->keyBy('assessment_criterion_id')
            : collect();

        $existingStageFeedbacks = $existingAssessment
            ? $existingAssessment->stageFeedbacks->keyBy('criteria_category_id')
            : collect();

        // Cek apakah juri aktif sudah pernah menilai circle & tahap ini
        $hasAlreadyAssessed = false;
        if ($currentJudge && $existingAssessment) {
            if ($isStageLocked && $lockedCategory) {
                $lockedCriteriaIds = $lockedCategory->criteria->pluck('id');
                $hasAlreadyAssessed = $lockedCriteriaIds->isNotEmpty()
                    && $existingScores->keys()->intersect($lockedCriteriaIds)->isNotEmpty();
            } else {
                $hasAlreadyAssessed = ($existingAssessment->status === 'submitted') || $existingScores->isNotEmpty();
            }
        }

        // Cari ID seluruh juri yang sudah pernah menilai gugus ini (dan tahap ini jika terkunci)
        $lockedCriteriaIds = ($isStageLocked && $lockedCategory) ? $lockedCategory->criteria->pluck('id') : null;
        $assessedJudgeIds = Assessment::where('circle_id', $circle->id)
            ->whereHas('scores', function ($q) use ($lockedCriteriaIds) {
                if ($lockedCriteriaIds && $lockedCriteriaIds->isNotEmpty()) {
                    $q->whereIn('assessment_criterion_id', $lockedCriteriaIds);
                }
            })
            ->pluck('judge_id')
            ->toArray();

        $categoriesMeta = $categoriesWithCriteria->mapWithKeys(fn ($c) => [
            $c->id => [
                'id' => $c->id,
                'name' => $c->name,
                'weight' => (float) $c->weight_percentage,
            ],
        ])->all();

        return view('qcc.assess', compact(
            'circle',
            'currentJudge',
            'categoriesWithCriteria',
            'categoriesMeta',
            'existingAssessment',
            'existingScores',
            'existingStageFeedbacks',
            'allJudges',
            'activeCategoryId',
            'isStageLocked',
            'lockedCategory',
            'mustSelectJudge',
            'selectableJudges',
            'allowedJudgeIds',
            'hasAlreadyAssessed',
            'assessedJudgeIds',
            'stageEligibility',
            'sequentialStageEnabled',
            'lockedStageBlockedReason'
        ));
    }

    /**
     * Store or Update Assessment Scores
     */
    public function storeAssessment(Request $request, Circle $circle): RedirectResponse
    {
        if (! in_array($circle->status, ['verified', 'evaluating', 'evaluated', 'awarded'])) {
            return redirect()->route('qcc.circles.show', $circle)
                ->with('error', 'Circle ini belum diverifikasi. Penilaian hanya dapat dilakukan setelah status Circle minimal "Verified".');
        }

        $judgeId = $request->input('judge_id') ?? session('active_judge_id', Auth::id());
        $judge = User::find($judgeId) ?? User::role('judge')->first();

        if (! $judge) {
            return back()->with('error', 'Juri penilai tidak ditemukan.');
        }

        session(['active_judge_id' => $judge->id]);

        $scoresInput = $request->input('scores', []);
        $notesInput = $request->input('notes', []);
        $isSubmit = $request->input('action') === 'submit';

        // Cek kelayakan tahap penilaian (penilaian bertahap / sequential gating)
        $circleYear = (int) ($circle->year ?? 2026);
        $categoriesForYear = CriteriaCategory::getOrderedForYear($circleYear);
        $stageEligibility = $this->buildAssessmentMatrix($circle, $categoriesForYear)['stages'];

        $targetCategoryId = $request->input('category_id');
        if ($targetCategoryId && $targetCategoryId !== 'all') {
            $targetCatInt = (int) $targetCategoryId;
            if (isset($stageEligibility[$targetCatInt]) && ! $stageEligibility[$targetCatInt]['is_unlocked']) {
                return back()
                    ->withInput()
                    ->with('error', 'Penilaian tahap ini terkunci: '.($stageEligibility[$targetCatInt]['lock_reason'] ?? 'Tahap sebelumnya belum memenuhi syarat.'));
            }
        }

        // Filter valid scores (hanya yang diisi & tahapnya sudah terbuka; nilai default adalah null / belum dinilai)
        $validScores = [];
        $criterionCategoryLookup = AssessmentCriterion::whereIn('id', array_keys($scoresInput))
            ->pluck('criteria_category_id', 'id');

        foreach ($scoresInput as $criterionId => $scoreVal) {
            $critCatId = $criterionCategoryLookup->get((int) $criterionId);
            if ($critCatId && isset($stageEligibility[$critCatId]) && ! $stageEligibility[$critCatId]['is_unlocked']) {
                continue;
            }
            if ($scoreVal !== null && $scoreVal !== '' && is_numeric($scoreVal)) {
                $scoreNum = (float) $scoreVal;
                if ($scoreNum > 100 || $scoreNum < 0) {
                    return back()
                        ->withInput()
                        ->with('error', 'Nilai butir penilaian tidak boleh lebih dari 100 atau kurang dari 0 (Skala 0 - 100).');
                }
                $validScores[$criterionId] = $scoreNum;
            }
        }

        // Jika Kirim Final, pastikan seluruh kriteria pada tahap yang terbuka sudah dinilai lengkap
        if ($isSubmit) {
            $requiredCriteriaQuery = AssessmentCriterion::where('is_active', true);
            if ($targetCategoryId && $targetCategoryId !== 'all') {
                $requiredCriteriaQuery->where('criteria_category_id', $targetCategoryId);
            } else {
                $unlockedCatIds = collect($stageEligibility)
                    ->filter(fn ($s) => $s['is_unlocked'])
                    ->keys()
                    ->all();
                $requiredCriteriaQuery->whereIn('criteria_category_id', $unlockedCatIds);
            }
            $requiredCriteria = $requiredCriteriaQuery->get();
            $missingCriteria = $requiredCriteria->filter(fn ($c) => ! array_key_exists($c->id, $validScores));

            if ($missingCriteria->isNotEmpty()) {
                return back()
                    ->withInput()
                    ->with('error', 'Penilaian belum lengkap ('.$missingCriteria->count().' butir kriteria belum dinilai). Silakan lengkapi atau gunakan "Simpan Draft" untuk menyimpan sementara.');
            }
        }

        // Get or create Assessment record
        $assessment = Assessment::firstOrCreate(
            [
                'circle_id' => $circle->id,
                'judge_id' => $judge->id,
            ],
            [
                'assessment_period_id' => $circle->assessment_period_id,
                'total_score' => 0,
                'weighted_score' => 0,
                'status' => 'draft',
            ]
        );

        // Save Detail Scores untuk butir-butir yang telah dinilai
        $criteria = AssessmentCriterion::with('category.criteria')->whereIn('id', array_keys($validScores))->get()->keyBy('id');

        foreach ($validScores as $criterionId => $score) {
            $crit = $criteria->get($criterionId);
            $weightInParent = $crit ? (float) $crit->effective_weight : 1.0;
            $subtotalInParent = ($score * $weightInParent) / 100;

            AssessmentScore::updateOrCreate(
                [
                    'assessment_id' => $assessment->id,
                    'assessment_criterion_id' => $criterionId,
                ],
                [
                    'score' => round($score, 2),
                    'weighted_score' => round($subtotalInParent, 2),
                    'notes' => $notesInput[$criterionId] ?? null,
                ]
            );
        }

        // Hitung ulang skor total dan weighted score berdasarkan butir aktif pada assessment ini
        $this->recalculateSingleAssessment($assessment, false);
        $assessment->refresh();

        // Simpan Catatan & Saran Evaluator per tahap penilaian
        $stageFeedbacksInput = $request->input('stage_feedbacks', []);
        $lockedCategoryId = $request->filled('category_id') ? (int) $request->input('category_id') : null;
        $validCategoryIds = CriteriaCategory::pluck('id')->all();

        $circleYear = (int) ($circle->year ?? 2026);
        $stageOneCategoryId = CriteriaCategory::where('year', $circleYear)
            ->orderBy('display_order', 'asc')
            ->orderBy('id', 'asc')
            ->value('id')
            ?? CriteriaCategory::orderBy('display_order', 'asc')->orderBy('id', 'asc')->value('id');

        $legacyStrengths = $assessment->feedback_strengths;
        $legacyImprovements = $assessment->feedback_improvements;

        if (is_array($stageFeedbacksInput)) {
            foreach ($stageFeedbacksInput as $catId => $fbData) {
                $catId = (int) $catId;
                if (! in_array($catId, $validCategoryIds, true)) {
                    continue;
                }
                if ($lockedCategoryId !== null && $catId !== $lockedCategoryId) {
                    continue;
                }

                $strengths = is_array($fbData) && trim((string) ($fbData['strengths'] ?? '')) !== ''
                    ? trim((string) $fbData['strengths'])
                    : null;
                $improvements = is_array($fbData) && trim((string) ($fbData['improvements'] ?? '')) !== ''
                    ? trim((string) $fbData['improvements'])
                    : null;

                if ($strengths === null && $improvements === null) {
                    AssessmentStageFeedback::where('assessment_id', $assessment->id)
                        ->where('criteria_category_id', $catId)
                        ->delete();
                } else {
                    AssessmentStageFeedback::updateOrCreate(
                        [
                            'assessment_id' => $assessment->id,
                            'criteria_category_id' => $catId,
                        ],
                        [
                            'feedback_strengths' => $strengths,
                            'feedback_improvements' => $improvements,
                        ]
                    );
                }

                if ($stageOneCategoryId && $catId === (int) $stageOneCategoryId) {
                    $legacyStrengths = $strengths;
                    $legacyImprovements = $improvements;
                }
            }
        }

        $assessment->update([
            'feedback_strengths' => $legacyStrengths,
            'feedback_improvements' => $legacyImprovements,
            'status' => $isSubmit ? 'submitted' : 'draft',
            'submitted_at' => $isSubmit ? now() : $assessment->submitted_at,
        ]);

        // Recalculate Circle Final Score, Award Level, and Status (evaluating/evaluated)
        $this->recalculateCircleScoreAndStatus($circle);

        $message = $isSubmit
            ? 'Penilaian berhasil dikirim secara final!'
            : 'Draft penilaian berhasil disimpan.';

        return redirect()->route('qcc.circles.show', $circle)->with('success', $message);
    }

    /**
     * Switch Active Judge for easy testing
     */
    public function switchJudge(Request $request): RedirectResponse
    {
        $judgeId = $request->input('judge_id');
        if (User::where('id', $judgeId)->exists()) {
            session(['active_judge_id' => $judgeId]);
        }

        return back()->with('info', 'Beralih ke akun penilai: '.User::find($judgeId)?->name);
    }

    /**
     * Switch Active Convention Year Period
     */
    public function switchYear(Request $request): RedirectResponse
    {
        $year = $request->input('year');
        if ($year === 'all' || is_numeric($year)) {
            $yearVal = $year === 'all' ? 'all' : (int) $year;
            session(['active_year' => $yearVal]);
        }

        $prevUrl = url()->previous();
        if ($prevUrl) {
            $parsed = parse_url($prevUrl);
            $query = [];
            if (! empty($parsed['query'])) {
                parse_str($parsed['query'], $query);
            }

            $path = $parsed['path'] ?? '';

            // Jika URL sebelumnya memiliki parameter ?year=... atau sedang di halaman criteria, circles, atau leaderboard
            $isCriteria = str_contains($path, '/admin/criteria');
            $isCircles = str_contains($path, '/admin/circles') || str_contains($path, '/circles');
            $isLeaderboard = str_contains($path, '/leaderboard');
            $isJudgeMatrix = str_contains($path, '/judge-matrix');

            if (isset($query['year']) || $isCriteria || $isCircles || $isLeaderboard || $isJudgeMatrix) {
                if ($isLeaderboard) {
                    unset($query['year']);
                } elseif ($year === 'all') {
                    if ($isCriteria) {
                        $query['year'] = 2026;
                    } else {
                        $query['year'] = 'all';
                    }
                } else {
                    $query['year'] = (int) $year;
                }

                $newQuery = http_build_query($query);
                $targetUrl = $path.($newQuery ? '?'.$newQuery : '');

                return redirect($targetUrl)->with('info', 'Periode konvensi aktif diubah ke: '.($year === 'all' ? 'Semua Tahun' : 'Tahun '.$year));
            }
        }

        return back()->with('info', 'Periode konvensi aktif diubah ke: '.($year === 'all' ? 'Semua Tahun' : 'Tahun '.$year));
    }

    /**
     * Live Leaderboard & Awarding
     */
    public function leaderboard(Request $request): View|RedirectResponse
    {
        if (! Auth::check()) {
            return redirect()->guest(route('login'))->with('error', 'Silakan masuk/login terlebih dahulu untuk melihat Leaderboard.');
        }
        $currentYear = (int) date('Y');
        if ($request->filled('year')) {
            $activeYear = $request->query('year') === 'all' ? 'all' : (int) $request->query('year');
            session(['active_year' => $activeYear]);
        } else {
            $activeYear = $currentYear;
            session(['active_year' => $currentYear]);
        }

        $activePeriod = null;
        if ($activeYear !== 'all') {
            $activePeriod = AssessmentPeriod::where('year', $activeYear)->first();
        }
        if (! $activePeriod) {
            $activePeriod = AssessmentPeriod::where('status', 'active')->latest()->first()
                ?? AssessmentPeriod::latest()->first();
        }

        $categories = CircleCategory::where('is_active', true)->get();

        $query = Circle::with(['category', 'department', 'leader', 'assessments.judge', 'assessments.scores'])
            ->withCount('assessments');

        if ($activeYear !== 'all') {
            $query->where('year', $activeYear);
        }

        // Leaderboard hanya menampilkan circle yang sudah berstatus verified ke atas
        $query->whereIn('status', ['verified', 'evaluating', 'evaluated', 'awarded']);

        $circles = $query->orderByDesc('final_score')
            ->orderBy('circle_name', 'asc')
            ->get();

        $maxDeviationSetting = (float) AppSetting::getValue('max_deviation_percentage', 15.0);
        $sequentialStageEnabled = AppSetting::getValue('sequential_stage_assessment', '1') === '1';
        $allCategoriesByYear = $this->getCategoriesByYear();
        $fallbackYear = $activeYear !== 'all' ? (int) $activeYear : (int) date('Y');
        $fallbackCategories = $allCategoriesByYear->get($fallbackYear)
            ?? $allCategoriesByYear->get(2026)
            ?? collect();

        $hasAnyTopN = $allCategoriesByYear->flatten(1)->contains(fn ($c) => $c->usesTopNPassing());
        $cohortScoresByYear = $hasAnyTopN
            ? $this->buildCohortStageScores($circles, $allCategoriesByYear, $fallbackCategories, $maxDeviationSetting)
            : [];

        $circleStageBreakdowns = [];
        foreach ($circles as $circle) {
            $cYear = (int) ($circle->year ?? 2026);
            $cCategories = $allCategoriesByYear->get($cYear) ?? $fallbackCategories;
            $matrix = $this->buildAssessmentMatrix(
                $circle,
                $cCategories,
                $maxDeviationSetting,
                $sequentialStageEnabled,
                $cohortScoresByYear[$cYear] ?? []
            );

            $assessedStages = [];
            foreach ($matrix['stages'] as $stageId => $stageData) {
                if (! $stageData['has_scores']) {
                    continue;
                }

                $assessedStages[] = [
                    'id' => $stageId,
                    'name' => $stageData['category']->name,
                    'weight' => (float) $stageData['weight'],
                    'average' => (float) ($stageData['stage_stats']['average'] ?? 0),
                    'contribution' => (float) $stageData['stage_contribution'],
                    'passing_status' => $stageData['passing_status'],
                    'passing_type' => $stageData['passing_type'],
                    'passing_top_n' => $stageData['passing_top_n'],
                    'min_passing_score' => $stageData['min_passing_score'],
                    'has_passing_rule' => $stageData['has_passing_rule'],
                    'stage_rank' => $stageData['stage_rank'],
                    'stage_cohort_total' => $stageData['stage_cohort_total'],
                ];
            }

            $circleStageBreakdowns[$circle->id] = $assessedStages;
        }

        return view('qcc.leaderboard', compact('activePeriod', 'categories', 'circles', 'activeYear', 'circleStageBreakdowns'));
    }

    /**
     * Halaman Matriks Penilaian Juri vs Circle QCC (Nilai Tertimbang / Adjustment & Line Chart Linearitas)
     */
    public function judgeMatrix(Request $request): View|RedirectResponse
    {
        if (! Auth::check()) {
            return redirect()->guest(route('login'))->with('error', 'Silakan masuk/login terlebih dahulu untuk melihat Matriks Penilaian Juri.');
        }

        $currentYear = (int) date('Y');
        if ($request->filled('year')) {
            $activeYear = $request->query('year') === 'all' ? 'all' : (int) $request->query('year');
            session(['active_year' => $activeYear]);
        } else {
            $activeYear = $currentYear;
            session(['active_year' => $currentYear]);
        }

        $circleCategories = CircleCategory::where('is_active', true)->get();
        $selectedCategoryId = $request->filled('category_id') ? (int) $request->query('category_id') : null;
        $sort = $request->query('sort', 'code') === 'score_desc' ? 'score_desc' : 'code';

        $circlesQuery = Circle::with(['category', 'department', 'assessments.judge', 'assessments.scores'])
            ->whereIn('status', ['verified', 'evaluating', 'evaluated', 'awarded'])
            ->whereHas('assessments.scores');

        if ($activeYear !== 'all') {
            $circlesQuery->where('year', $activeYear);
        }

        if ($selectedCategoryId !== null) {
            $circlesQuery->where('circle_category_id', $selectedCategoryId);
        }

        if ($sort === 'score_desc') {
            $circlesQuery->orderByDesc('final_score')->orderBy('circle_code', 'asc');
        } else {
            $circlesQuery->orderBy('circle_code', 'asc')->orderBy('id', 'asc');
        }

        $circles = $circlesQuery->get();

        $allCategoriesByYear = $this->getCategoriesByYear();
        $fallbackYear = $activeYear !== 'all' ? (int) $activeYear : $currentYear;
        $stageOptions = $allCategoriesByYear->get($fallbackYear)
            ?? $allCategoriesByYear->get(2026)
            ?? $allCategoriesByYear->first()
            ?? collect();

        $maxDeviationSetting = (float) AppSetting::getValue('max_deviation_percentage', 15.0);

        $stagePayloads = $this->buildJudgeMatrixPayloads(
            $circles,
            $allCategoriesByYear,
            $stageOptions,
            $stageOptions,
            $maxDeviationSetting
        );

        $requestedStageId = $request->query('stage_id');
        if ($requestedStageId !== null && $requestedStageId !== '' && isset($stagePayloads[(string) $requestedStageId])) {
            $selectedStageKey = (string) $requestedStageId;
        } else {
            $firstWithData = collect($stagePayloads)
                ->first(fn ($p, $key) => $key !== 'all' && ! empty($p['circles']));
            $selectedStageKey = $firstWithData
                ? $firstWithData['key']
                : ($stageOptions->isNotEmpty() ? (string) $stageOptions->first()->id : 'all');
        }

        $valueMode = $request->query('mode') === 'adjusted' ? 'adjusted' : 'raw';

        return view('qcc.judge-matrix', compact(
            'activeYear',
            'circleCategories',
            'selectedCategoryId',
            'sort',
            'stageOptions',
            'stagePayloads',
            'selectedStageKey',
            'valueMode',
            'maxDeviationSetting'
        ));
    }

    /**
     * Bangun payload matriks Juri (baris) x Circle (kolom) untuk setiap tahap dan akumulasi semua tahap.
     *
     * @return array<string, array<string, mixed>>
     */
    public function buildJudgeMatrixPayloads(
        $circles,
        $categoriesByYear,
        $fallbackCategories,
        $stageOptions,
        float $maxDeviationSetting
    ): array {
        $circleMatrices = [];
        foreach ($circles as $circle) {
            $cYear = (int) ($circle->year ?? 2026);
            $cCategories = $categoriesByYear->get($cYear) ?? $fallbackCategories;
            $circleMatrices[$circle->id] = $this->buildAssessmentMatrix(
                $circle,
                $cCategories,
                $maxDeviationSetting,
                false,
                []
            );
        }

        $payloads = [];

        foreach ($stageOptions as $stageOpt) {
            $sKey = (string) $stageOpt->id;
            $stageCircles = [];
            $judgesMap = [];
            $cellMap = [];

            foreach ($circles as $circle) {
                $matrix = $circleMatrices[$circle->id] ?? null;
                $stageData = $matrix['stages'][$stageOpt->id] ?? null;
                if (! $stageData || ! $stageData['has_scores']) {
                    continue;
                }

                $finalAdj = ! empty($stageData['adjustments']) ? end($stageData['adjustments']) : null;
                $rawAvg = $stageData['raw_stage_stats']['average'] ?? null;
                $adjAvg = $stageData['stage_stats']['average'] ?? null;

                $stageCircles[] = [
                    'id' => $circle->id,
                    'code' => $circle->circle_code,
                    'name' => $circle->circle_name,
                    'department' => $circle->department->name ?? '-',
                    'theme' => $circle->theme_title,
                    'url' => route('qcc.circles.show', $circle),
                    'raw_avg' => $rawAvg !== null ? round((float) $rawAvg, 2) : null,
                    'adjusted_avg' => $adjAvg !== null ? round((float) $adjAvg, 2) : null,
                    'is_adjusted' => $finalAdj !== null,
                    'adjustment_name' => $finalAdj['name'] ?? null,
                ];

                foreach ($stageData['judges'] as $judge) {
                    if (! isset($judgesMap[$judge->id])) {
                        $judgesMap[$judge->id] = [
                            'id' => $judge->id,
                            'real_name' => $judge->name,
                        ];
                    }

                    $rawScore = $stageData['judge_stage_scores'][$judge->id] ?? null;
                    $adjScore = ($finalAdj && isset($finalAdj['judge_scores'][$judge->id]))
                        ? $finalAdj['judge_scores'][$judge->id]
                        : $rawScore;

                    $rawRounded = $rawScore !== null ? round((float) $rawScore, 2) : null;
                    $adjRounded = $adjScore !== null ? round((float) $adjScore, 2) : null;
                    $wasAdjusted = $rawRounded !== null
                        && $adjRounded !== null
                        && abs($adjRounded - $rawRounded) > 0.0001;

                    $cellMap[$judge->id][$circle->id] = [
                        'raw' => $rawRounded,
                        'adjusted' => $adjRounded,
                        'was_adjusted' => $wasAdjusted,
                    ];
                }
            }

            $judgesList = collect(array_values($judgesMap))
                ->sortBy('real_name', SORT_NATURAL | SORT_FLAG_CASE)
                ->values()
                ->map(function ($j, $idx) {
                    $j['anon_name'] = 'Juri '.($idx + 1);

                    return $j;
                })
                ->all();

            $payloads[$sKey] = [
                'key' => $sKey,
                'label' => $stageOpt->name,
                'weight' => (float) $stageOpt->weight_percentage,
                'is_all_stages' => false,
                'circles' => $stageCircles,
                'judges' => $judgesList,
                'cells' => $cellMap,
            ];
        }

        // Bangun juga opsi akumulasi semua tahap (kontribusi bobot per tahap)
        $allCirclesList = [];
        $allJudgesMap = [];
        $allCellMap = [];

        foreach ($circles as $circle) {
            $matrix = $circleMatrices[$circle->id] ?? null;
            if (! $matrix) {
                continue;
            }

            $circleRawSum = 0.0;
            $circleAdjSum = 0.0;
            $hasAnyScore = false;
            $anyStageAdjusted = false;
            $judgeContribAccum = [];

            foreach ($matrix['stages'] as $stageData) {
                if (! $stageData['has_scores']) {
                    continue;
                }
                $hasAnyScore = true;
                $weightFactor = ((float) $stageData['weight']) / 100.0;
                $finalAdj = ! empty($stageData['adjustments']) ? end($stageData['adjustments']) : null;
                if ($finalAdj !== null) {
                    $anyStageAdjusted = true;
                }

                $rawAvg = $stageData['raw_stage_stats']['average'] ?? null;
                $adjAvg = $stageData['stage_stats']['average'] ?? null;
                if ($rawAvg !== null) {
                    $circleRawSum += ((float) $rawAvg * $weightFactor);
                }
                if ($adjAvg !== null) {
                    $circleAdjSum += ((float) $adjAvg * $weightFactor);
                }

                foreach ($stageData['judges'] as $judge) {
                    if (! isset($allJudgesMap[$judge->id])) {
                        $allJudgesMap[$judge->id] = [
                            'id' => $judge->id,
                            'real_name' => $judge->name,
                        ];
                    }

                    $rawScore = $stageData['judge_stage_scores'][$judge->id] ?? null;
                    $adjScore = ($finalAdj && isset($finalAdj['judge_scores'][$judge->id]))
                        ? $finalAdj['judge_scores'][$judge->id]
                        : $rawScore;

                    if ($rawScore === null) {
                        continue;
                    }

                    if (! isset($judgeContribAccum[$judge->id])) {
                        $judgeContribAccum[$judge->id] = [
                            'raw' => 0.0,
                            'adjusted' => 0.0,
                            'was_adjusted' => false,
                        ];
                    }

                    $judgeContribAccum[$judge->id]['raw'] += ((float) $rawScore * $weightFactor);
                    $judgeContribAccum[$judge->id]['adjusted'] += ((float) ($adjScore ?? $rawScore) * $weightFactor);
                    if ($adjScore !== null && abs((float) $adjScore - (float) $rawScore) > 0.0001) {
                        $judgeContribAccum[$judge->id]['was_adjusted'] = true;
                    }
                }
            }

            if (! $hasAnyScore) {
                continue;
            }

            $allCirclesList[] = [
                'id' => $circle->id,
                'code' => $circle->circle_code,
                'name' => $circle->circle_name,
                'department' => $circle->department->name ?? '-',
                'theme' => $circle->theme_title,
                'url' => route('qcc.circles.show', $circle),
                'raw_avg' => round($circleRawSum, 2),
                'adjusted_avg' => round($circleAdjSum, 2),
                'is_adjusted' => $anyStageAdjusted,
                'adjustment_name' => $anyStageAdjusted ? 'Adjusted' : null,
            ];

            foreach ($judgeContribAccum as $jId => $acc) {
                $allCellMap[$jId][$circle->id] = [
                    'raw' => round($acc['raw'], 2),
                    'adjusted' => round($acc['adjusted'], 2),
                    'was_adjusted' => $acc['was_adjusted'],
                ];
            }
        }

        $allJudgesList = collect(array_values($allJudgesMap))
            ->sortBy('real_name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->map(function ($j, $idx) {
                $j['anon_name'] = 'Juri '.($idx + 1);

                return $j;
            })
            ->all();

        $payloads['all'] = [
            'key' => 'all',
            'label' => 'Akumulasi Semua Tahap (Kontribusi Bobot)',
            'weight' => 100.0,
            'is_all_stages' => true,
            'circles' => $allCirclesList,
            'judges' => $allJudgesList,
            'cells' => $allCellMap,
        ];

        return $payloads;
    }

    /**
     * Hitung peta skor rata-rata tiap tahap per circle yang sudah dinilai, dikelompokkan per tahun.
     *
     * @return array<int, array<int, array<int, float>>>
     */
    private function buildCohortStageScores($circles, $categoriesByYear, $fallbackCategories, float $maxDeviationThreshold): array
    {
        $scoresByYear = [];

        foreach ($circles as $cohortCircle) {
            $cYear = (int) ($cohortCircle->year ?? 2026);
            $cCategories = $categoriesByYear->get($cYear) ?? $fallbackCategories;
            $rawMatrix = $this->buildAssessmentMatrix($cohortCircle, $cCategories, $maxDeviationThreshold, false, []);

            foreach ($rawMatrix['stages'] as $catId => $stageData) {
                if ($stageData['has_scores'] && $stageData['stage_stats']['average'] !== null) {
                    $scoresByYear[$cYear][$catId][$cohortCircle->id] = (float) ($stageData['cumulative_weighted_score'] ?? $stageData['stage_contribution']);
                }
            }
        }

        return $scoresByYear;
    }

    /**
     * Ambil & cache peta skor rata-rata seluruh circle pada tahun tertentu untuk evaluasi Top N.
     *
     * @return array<int, array<int, float>>
     */
    private function getCohortStageScoresForYear(int $year, $categories, float $maxDeviationThreshold): array
    {
        if (isset($this->cohortStageScoresCache[$year])) {
            return $this->cohortStageScoresCache[$year];
        }

        $yearCircles = Circle::where('year', $year)
            ->whereHas('assessments.scores')
            ->with(['assessments.judge', 'assessments.scores'])
            ->get();

        $cohortScores = [];
        foreach ($yearCircles as $cohortCircle) {
            $rawMatrix = $this->buildAssessmentMatrix($cohortCircle, $categories, $maxDeviationThreshold, false, []);
            foreach ($rawMatrix['stages'] as $catId => $stageData) {
                if ($stageData['has_scores'] && $stageData['stage_stats']['average'] !== null) {
                    $cohortScores[$catId][$cohortCircle->id] = (float) ($stageData['cumulative_weighted_score'] ?? $stageData['stage_contribution']);
                }
            }
        }

        $this->cohortStageScoresCache[$year] = $cohortScores;

        return $cohortScores;
    }

    /**
     * Load active criteria categories grouped by year with natural criteria ordering.
     */
    private function getCategoriesByYear()
    {
        return CriteriaCategory::with(['criteria' => function ($q) {
            $q->where('is_active', true)
                ->orderBy('code', 'asc')
                ->orderBy('display_order', 'asc')
                ->orderBy('id', 'asc');
        }])
            ->orderBy('display_order', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->groupBy('year')
            ->map(fn ($group) => CriteriaCategory::sortCriteriaNaturally($group));
    }

    /**
     * Build statistical matrix per stage and judge evaluation
     */
    public function buildAssessmentMatrix(
        Circle $circle,
        $categories,
        ?float $maxDeviationThreshold = null,
        ?bool $sequentialStageEnabled = null,
        ?array $stageCohortScores = null
    ): array {
        $assessments = $circle->relationLoaded('assessments')
            ? $circle->assessments
            : $circle->assessments()
                ->with(['judge.department', 'scores.criterion', 'stageFeedbacks'])
                ->get();

        $allEvaluatingJudges = $assessments->map(fn ($a) => $a->judge)->filter()->unique('id')->values();

        $maxDeviationThreshold = $maxDeviationThreshold ?? (float) AppSetting::getValue('max_deviation_percentage', 15.0);
        $sequentialStageEnabled = $sequentialStageEnabled ?? (AppSetting::getValue('sequential_stage_assessment', '1') === '1');

        $hasTopNStage = collect($categories)->contains(fn ($cat) => $cat->usesTopNPassing());
        if ($stageCohortScores === null && $hasTopNStage) {
            $circleYear = (int) ($circle->year ?? 2026);
            $stageCohortScores = $this->getCohortStageScoresForYear($circleYear, $categories, $maxDeviationThreshold);
        }

        $previousStagePassed = true;
        $previousLockReason = null;

        $stagesMatrix = [];
        $overallWeightedSum = 0.0;
        $totalWeightSum = 0.0;

        foreach ($categories as $cat) {
            $catCriteria = $cat->criteria;
            $catWeight = (float) $cat->weight_percentage;
            $totalWeightSum += $catWeight;

            // 1. Hitung bobot relatif setiap butir penilaian aktif dalam tahap ini (basis 100%)
            $catCriteriaEffSum = (float) $catCriteria->sum(fn ($c) => (float) $c->effective_weight);
            $critCount = $catCriteria->count();
            $criteriaRelWeights = [];
            foreach ($catCriteria as $crit) {
                if ($catCriteriaEffSum > 0) {
                    $criteriaRelWeights[$crit->id] = ((float) $crit->effective_weight / $catCriteriaEffSum) * 100;
                } else {
                    $criteriaRelWeights[$crit->id] = $critCount > 0 ? (100 / $critCount) : 0;
                }
            }

            // 2. Cari juri yang secara spesifik telah menilai tahap ini
            $catCriteriaIds = $catCriteria->pluck('id')->toArray();
            $stageAssessments = $assessments->filter(function ($a) use ($catCriteriaIds) {
                return $a->scores->whereIn('assessment_criterion_id', $catCriteriaIds)->isNotEmpty();
            });

            $stageJudges = $stageAssessments->map(fn ($a) => $a->judge)->filter()->unique('id')->values();

            // 3. Hitung skor tahap (skala 0 - 100) untuk masing-masing juri pada tahap ini
            $judgeStageScores = [];
            $judgeFeedback = [];

            foreach ($stageJudges as $judge) {
                $judgeAss = $stageAssessments->firstWhere('judge_id', $judge->id);
                if (! $judgeAss) {
                    continue;
                }

                $judgeScoresMap = $judgeAss->scores->keyBy('assessment_criterion_id');
                $weightedSum = 0.0;
                $evaluatedRelWeightSum = 0.0;

                foreach ($catCriteria as $crit) {
                    if ($judgeScoresMap->has($crit->id)) {
                        $rawScore = (float) $judgeScoresMap->get($crit->id)->score;
                        $relW = $criteriaRelWeights[$crit->id] ?? 0;
                        $weightedSum += ($rawScore * $relW);
                        $evaluatedRelWeightSum += $relW;
                    }
                }

                if ($evaluatedRelWeightSum > 0) {
                    $judgeStageScore = $weightedSum / $evaluatedRelWeightSum;
                    $judgeStageScores[$judge->id] = round($judgeStageScore, 2);
                    $stageFb = $judgeAss->relationLoaded('stageFeedbacks')
                        ? $judgeAss->stageFeedbacks->firstWhere('criteria_category_id', $cat->id)
                        : null;
                    $judgeFeedback[$judge->id] = [
                        'judge' => $judge,
                        'status' => $judgeAss->status,
                        'strengths' => $stageFb?->feedback_strengths,
                        'improvements' => $stageFb?->feedback_improvements,
                    ];
                }
            }

            // Sertakan pula juri yang baru mengisi Catatan & Saran draft pada tahap ini walau belum mengisi skor butir
            foreach ($assessments as $ass) {
                $judge = $ass->judge;
                if (! $judge || isset($judgeFeedback[$judge->id]) || ! $ass->relationLoaded('stageFeedbacks')) {
                    continue;
                }

                $stageFb = $ass->stageFeedbacks->firstWhere('criteria_category_id', $cat->id);
                if ($stageFb && (trim((string) $stageFb->feedback_strengths) !== '' || trim((string) $stageFb->feedback_improvements) !== '')) {
                    $judgeFeedback[$judge->id] = [
                        'judge' => $judge,
                        'status' => $ass->status,
                        'strengths' => $stageFb->feedback_strengths,
                        'improvements' => $stageFb->feedback_improvements,
                    ];
                }
            }

            // 4. Hitung statistik tahap untuk baris "Nilai Tertimbang"
            $stageScoresList = array_values($judgeStageScores);
            $stageScoresCount = count($stageScoresList);
            $stageMax = $stageScoresCount > 0 ? max($stageScoresList) : null;
            $stageMin = $stageScoresCount > 0 ? min($stageScoresList) : null;
            $stageRange = ($stageMax !== null && $stageMin !== null) ? round($stageMax - $stageMin, 2) : null;
            $stageAverage = $stageScoresCount > 0 ? round(array_sum($stageScoresList) / $stageScoresCount, 2) : null;

            // Deviasi = (Range / Average) dalam percentage (%)
            $stageDeviasi = ($stageAverage !== null && $stageAverage > 0 && $stageRange !== null)
                ? round(($stageRange / $stageAverage) * 100, 2)
                : ($stageScoresCount === 1 ? 0.0 : null);

            $stageStats = [
                'max' => $stageMax,
                'min' => $stageMin,
                'range' => $stageRange,
                'average' => $stageAverage,
                'deviasi_max' => ($stageMax !== null && $stageAverage !== null) ? round($stageMax - $stageAverage, 2) : null,
                'deviasi_min' => ($stageMin !== null && $stageAverage !== null) ? round($stageAverage - $stageMin, 2) : null,
                'deviasi' => $stageDeviasi,
            ];

            // 4b. Auto-Adjustment jika deviasi > batas maksimum (default: 15%)
            $adjustments = [];

            if ($stageStats['deviasi'] !== null && $stageStats['deviasi'] > $maxDeviationThreshold && $stageScoresCount > 1) {
                $currScores = $judgeStageScores;
                $currStats = $stageStats;
                $iteration = 1;
                $maxIterations = 10;

                while ($currStats['deviasi'] !== null && $currStats['deviasi'] > $maxDeviationThreshold && $iteration <= $maxIterations) {
                    $prevAvg = $currStats['average'];
                    $devMax = $currStats['deviasi_max'] ?? 0;
                    $devMin = $currStats['deviasi_min'] ?? 0;

                    $targetJudgeId = null;
                    $actionType = '';

                    if ($devMax >= $devMin) {
                        // Deviasi max lebih besar dari deviasi min: nilai juri terbesar diganti dengan average kalkulasi sebelumnya
                        $highestScore = max($currScores);
                        foreach ($currScores as $jId => $val) {
                            if (abs($val - $highestScore) < 0.0001) {
                                $targetJudgeId = $jId;
                                $actionType = 'max';
                                break;
                            }
                        }
                    } else {
                        // Deviasi min lebih besar dari deviasi max: nilai juri terkecil diganti dengan average kalkulasi sebelumnya
                        $lowestScore = min($currScores);
                        foreach ($currScores as $jId => $val) {
                            if (abs($val - $lowestScore) < 0.0001) {
                                $targetJudgeId = $jId;
                                $actionType = 'min';
                                break;
                            }
                        }
                    }

                    if ($targetJudgeId === null) {
                        break;
                    }

                    $oldScore = $currScores[$targetJudgeId];
                    $currScores[$targetJudgeId] = round($prevAvg, 2);

                    $adjList = array_values($currScores);
                    $adjCount = count($adjList);
                    $adjMax = max($adjList);
                    $adjMin = min($adjList);
                    $adjRange = round($adjMax - $adjMin, 2);
                    $adjAvg = round(array_sum($adjList) / $adjCount, 2);
                    $adjDevMax = round($adjMax - $adjAvg, 2);
                    $adjDevMin = round($adjAvg - $adjMin, 2);
                    $adjDeviasi = ($adjAvg > 0) ? round(($adjRange / $adjAvg) * 100, 2) : 0.0;

                    $currStats = [
                        'max' => $adjMax,
                        'min' => $adjMin,
                        'range' => $adjRange,
                        'average' => $adjAvg,
                        'deviasi_max' => $adjDevMax,
                        'deviasi_min' => $adjDevMin,
                        'deviasi' => $adjDeviasi,
                    ];

                    $isFinal = ($adjDeviasi <= $maxDeviationThreshold || $iteration === $maxIterations);

                    $adjustments[] = [
                        'iteration' => $iteration,
                        'name' => "Adjustment {$iteration}",
                        'judge_scores' => $currScores,
                        'target_judge_id' => $targetJudgeId,
                        'replaced_score' => $oldScore,
                        'new_score' => round($prevAvg, 2),
                        'action_type' => $actionType,
                        'stats' => $currStats,
                        'is_final' => $isFinal,
                    ];

                    $iteration++;
                }
            }

            $isAdjusted = ! empty($adjustments);
            $finalStats = $isAdjusted ? end($adjustments)['stats'] : $stageStats;

            $stageContribution = 0.0;
            if ($finalStats['average'] !== null) {
                $stageContribution = ($finalStats['average'] * $catWeight) / 100;
                $overallWeightedSum += $stageContribution;
            }
            $cumulativeWeightedScore = round($overallWeightedSum, 4);

            // 5. Hitung baris skor setiap butir kriteria khusus dewan juri di tahap ini
            $criteriaRows = [];
            foreach ($catCriteria as $crit) {
                $critScoresByJudge = [];
                foreach ($stageJudges as $judge) {
                    $judgeAss = $stageAssessments->firstWhere('judge_id', $judge->id);
                    $scoreObj = $judgeAss?->scores->firstWhere('assessment_criterion_id', $crit->id);
                    $critScoresByJudge[$judge->id] = $scoreObj !== null ? (float) $scoreObj->score : null;
                }

                $validCritScores = array_values(array_filter($critScoresByJudge, fn ($v) => $v !== null));
                $vCount = count($validCritScores);

                $critMax = $vCount > 0 ? max($validCritScores) : null;
                $critMin = $vCount > 0 ? min($validCritScores) : null;
                $critRange = ($critMax !== null && $critMin !== null) ? round($critMax - $critMin, 2) : null;
                $critAverage = $vCount > 0 ? round(array_sum($validCritScores) / $vCount, 2) : null;

                // Deviasi = (Range / Average) dalam percentage (%)
                $critDeviasi = ($critAverage !== null && $critAverage > 0 && $critRange !== null)
                    ? round(($critRange / $critAverage) * 100, 2)
                    : ($vCount === 1 ? 0.0 : null);

                $critStats = [
                    'max' => $critMax,
                    'min' => $critMin,
                    'range' => $critRange,
                    'average' => $critAverage,
                    'deviasi_max' => ($critMax !== null && $critAverage !== null) ? round($critMax - $critAverage, 2) : null,
                    'deviasi_min' => ($critMin !== null && $critAverage !== null) ? round($critAverage - $critMin, 2) : null,
                    'deviasi' => $critDeviasi,
                ];

                $criteriaRows[] = [
                    'criterion' => $crit,
                    'rel_weight' => round($criteriaRelWeights[$crit->id] ?? 0, 1),
                    'scores_by_judge' => $critScoresByJudge,
                    'stats' => $critStats,
                ];
            }

            $hasStageScores = $stageScoresCount > 0;
            $passingType = $cat->usesTopNPassing() ? 'top_n' : 'score';
            $passingTopN = $passingType === 'top_n' ? (int) $cat->passing_top_n : null;
            $minPassingScore = ($passingType === 'score' && $cat->min_passing_score !== null && (float) $cat->min_passing_score > 0)
                ? (float) $cat->min_passing_score
                : null;
            $hasPassingRule = ($passingType === 'top_n' && $passingTopN !== null) || $minPassingScore !== null;

            $isUnlocked = $sequentialStageEnabled ? $previousStagePassed : true;
            $lockReason = $isUnlocked ? null : $previousLockReason;

            $stageRank = null;
            $stageCohortTotal = null;

            if (! $hasStageScores) {
                $passingStatus = 'not_assessed';
                $isStagePassed = false;
            } elseif ($passingType === 'top_n' && $passingTopN !== null) {
                $scoresMap = $stageCohortScores[$cat->id] ?? [];
                if ($circle->id) {
                    $scoresMap[$circle->id] = $cumulativeWeightedScore;
                } else {
                    $scoresMap['current'] = $cumulativeWeightedScore;
                }

                $currentTotal = round((float) $cumulativeWeightedScore, 4);
                $strictlyHigherCount = 0;
                foreach ($scoresMap as $otherScore) {
                    if (round((float) $otherScore, 4) > $currentTotal) {
                        $strictlyHigherCount++;
                    }
                }

                $stageRank = $strictlyHigherCount + 1;
                $stageCohortTotal = count($scoresMap);

                if ($strictlyHigherCount < $passingTopN) {
                    $passingStatus = 'passed';
                    $isStagePassed = true;
                } else {
                    $passingStatus = 'failed';
                    $isStagePassed = false;
                }
            } elseif ($minPassingScore !== null && (float) $finalStats['average'] < $minPassingScore) {
                $passingStatus = 'failed';
                $isStagePassed = false;
            } else {
                $passingStatus = 'passed';
                $isStagePassed = true;
            }

            $stagesMatrix[$cat->id] = [
                'category' => $cat,
                'weight' => $catWeight,
                'judges' => $stageJudges,
                'judge_stage_scores' => $judgeStageScores,
                'judge_feedback' => $judgeFeedback,
                'raw_stage_stats' => $stageStats,
                'stage_stats' => $finalStats,
                'adjustments' => $adjustments,
                'is_adjusted' => $isAdjusted,
                'max_deviation_threshold' => $maxDeviationThreshold,
                'stage_contribution' => round($stageContribution, 4),
                'cumulative_weighted_score' => $cumulativeWeightedScore,
                'criteria_rows' => $criteriaRows,
                'has_scores' => $hasStageScores,
                'passing_type' => $passingType,
                'passing_top_n' => $passingTopN,
                'min_passing_score' => $minPassingScore,
                'has_passing_rule' => $hasPassingRule,
                'stage_rank' => $stageRank,
                'stage_cohort_total' => $stageCohortTotal,
                'passing_status' => $passingStatus,
                'is_passed' => $isStagePassed,
                'is_unlocked' => $isUnlocked,
                'lock_reason' => $lockReason,
            ];

            if (! $previousStagePassed) {
                // Pertahankan lock reason tahap sebelumnya yang belum memenuhi syarat
            } elseif (! $hasStageScores) {
                $previousStagePassed = false;
                $previousLockReason = "Tahap {$cat->name} belum dinilai.";
            } elseif (! $isStagePassed) {
                $previousStagePassed = false;
                if ($passingType === 'top_n' && $passingTopN !== null) {
                    $totalFormatted = number_format((float) $cumulativeWeightedScore, 2);
                    $rankText = $stageRank !== null ? "#{$stageRank} dari {$stageCohortTotal}, " : '';
                    $previousLockReason = "Peringkat total nilai tertimbang s/d {$cat->name} ({$rankText}total {$totalFormatted}) belum masuk {$passingTopN} tertinggi (Top {$passingTopN}).";
                } else {
                    $avgFormatted = number_format((float) $finalStats['average'], 2);
                    $minFormatted = number_format((float) $minPassingScore, 2);
                    $previousLockReason = "Nilai tahap {$cat->name} ({$avgFormatted}) belum memenuhi batas minimal lolos ({$minFormatted}).";
                }
            } else {
                $previousStagePassed = true;
                $previousLockReason = null;
            }
        }

        $calculatedFinalScore = round($overallWeightedSum, 4);

        return [
            'stages' => $stagesMatrix,
            'all_evaluating_judges' => $allEvaluatingJudges,
            'final_score' => $calculatedFinalScore,
        ];
    }

    /**
     * Calculate Sample Standard Deviation
     */
    private function calculateStandardDeviation(array $values): ?float
    {
        $count = count($values);
        if ($count <= 1) {
            return $count === 1 ? 0.0 : null;
        }

        $mean = array_sum($values) / $count;
        $variance = 0.0;
        foreach ($values as $val) {
            $variance += pow($val - $mean, 2);
        }

        return round(sqrt($variance / ($count - 1)), 2);
    }

    /**
     * Export Assessment Summary Matrix to CSV (Excel compatible)
     */
    public function exportAssessmentCsv(Circle $circle): StreamedResponse|RedirectResponse
    {
        if (! Auth::check()) {
            return redirect()->route('login')->with('error', 'Silakan masuk/login terlebih dahulu untuk mengunduh rekap penilaian.');
        }

        $circleYear = (int) ($circle->year ?? 2026);
        $categories = CriteriaCategory::getOrderedForYear($circleYear);

        $matrixData = $this->buildAssessmentMatrix($circle, $categories);
        $stages = $matrixData['stages'];
        $finalScore = $circle->final_score ?? $matrixData['final_score'];

        $filename = 'Rekap_Penilaian_'.str_replace(' ', '_', $circle->circle_name).'_'.date('Ymd_His').'.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ];

        return response()->stream(function () use ($circle, $stages, $finalScore) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            foreach ($stages as $stageData) {
                $cat = $stageData['category'];
                $stageJudges = $stageData['judges'];
                $jCount = count($stageJudges);

                // Top Header Row: Team Permata, Score 7.426667
                $headerRow1 = ['Team', $circle->circle_name];
                for ($i = 0; $i < max(1, $jCount) + 3; $i++) {
                    $headerRow1[] = '';
                }
                $headerRow1[] = 'Score';
                $headerRow1[] = $finalScore;
                fputcsv($handle, $headerRow1);

                // Stage Info
                fputcsv($handle, ['Tahap Penilaian', $cat->name.' (Bobot: '.number_format($stageData['weight'], 0).'%)']);

                if ($jCount === 0) {
                    fputcsv($handle, ['Status', 'Belum ada dewan juri yang memberikan penilaian untuk tahap ini.']);
                    fputcsv($handle, []);
                    fputcsv($handle, []);

                    continue;
                }

                // Table Column Header Row: Item | Judges | Max | Min | Range | Average | Deviasi Max | Deviasi Min | Deviasi (%)
                $showRealNames = (bool) session('admin_unlocked_judges', false);
                $itemHeader = ['Item'];
                foreach ($stageJudges as $idx => $judge) {
                    $itemHeader[] = $showRealNames ? $judge->name : ('Juri '.($idx + 1));
                }
                $itemHeader = array_merge($itemHeader, ['Max', 'Min', 'Range', 'Average', 'Deviasi Max', 'Deviasi Min', 'Deviasi (%)']);
                fputcsv($handle, $itemHeader);

                // Jika ada adjustment, tulis baris Adjustment di atas Nilai Tertimbang (Final di atas)
                if (! empty($stageData['adjustments'])) {
                    foreach (array_reverse($stageData['adjustments']) as $adj) {
                        $adjRow = [$adj['name'].($adj['is_final'] ? ' (Final)' : '')];
                        foreach ($stageJudges as $judge) {
                            $adjRow[] = $adj['judge_scores'][$judge->id] ?? '-';
                        }
                        $adjRow[] = $adj['stats']['max'] !== null ? number_format($adj['stats']['max'], 2) : '-';
                        $adjRow[] = $adj['stats']['min'] !== null ? number_format($adj['stats']['min'], 2) : '-';
                        $adjRow[] = $adj['stats']['range'] !== null ? number_format($adj['stats']['range'], 2) : '-';
                        $adjRow[] = $adj['stats']['average'] !== null ? number_format($adj['stats']['average'], 2) : '-';
                        $adjRow[] = $adj['stats']['deviasi_max'] !== null ? number_format($adj['stats']['deviasi_max'], 2) : '-';
                        $adjRow[] = $adj['stats']['deviasi_min'] !== null ? number_format($adj['stats']['deviasi_min'], 2) : '-';
                        $adjRow[] = $adj['stats']['deviasi'] !== null ? number_format($adj['stats']['deviasi'], 2).'%' : '-';
                        fputcsv($handle, $adjRow);
                    }
                }

                // Nilai Tertimbang Row (Awal)
                $rawStats = $stageData['raw_stage_stats'] ?? $stageData['stage_stats'];
                $tertimbangRow = ['Nilai Tertimbang'.(! empty($stageData['adjustments']) ? ' (Awal)' : '')];
                foreach ($stageJudges as $judge) {
                    $tertimbangRow[] = $stageData['judge_stage_scores'][$judge->id] ?? '-';
                }
                $tertimbangRow[] = $rawStats['max'] !== null ? number_format($rawStats['max'], 2) : '-';
                $tertimbangRow[] = $rawStats['min'] !== null ? number_format($rawStats['min'], 2) : '-';
                $tertimbangRow[] = $rawStats['range'] !== null ? number_format($rawStats['range'], 2) : '-';
                $tertimbangRow[] = $rawStats['average'] !== null ? number_format($rawStats['average'], 2) : '-';
                $tertimbangRow[] = $rawStats['deviasi_max'] !== null ? number_format($rawStats['deviasi_max'], 2) : '-';
                $tertimbangRow[] = $rawStats['deviasi_min'] !== null ? number_format($rawStats['deviasi_min'], 2) : '-';
                $tertimbangRow[] = $rawStats['deviasi'] !== null ? number_format($rawStats['deviasi'], 2).'%' : '-';
                fputcsv($handle, $tertimbangRow);

                // Criteria Rows
                foreach ($stageData['criteria_rows'] as $row) {
                    $crit = $row['criterion'];
                    $stats = $row['stats'];
                    $critRow = [($crit->code ? $crit->code.' - ' : '').$crit->title];

                    foreach ($stageJudges as $judge) {
                        $s = $row['scores_by_judge'][$judge->id] ?? null;
                        $critRow[] = $s !== null ? $s : '-';
                    }

                    $critRow[] = $stats['max'] !== null ? number_format($stats['max'], 2) : '-';
                    $critRow[] = $stats['min'] !== null ? number_format($stats['min'], 2) : '-';
                    $critRow[] = $stats['range'] !== null ? number_format($stats['range'], 2) : '-';
                    $critRow[] = $stats['average'] !== null ? number_format($stats['average'], 2) : '-';
                    $critRow[] = $stats['deviasi_max'] !== null ? number_format($stats['deviasi_max'], 2) : '-';
                    $critRow[] = $stats['deviasi_min'] !== null ? number_format($stats['deviasi_min'], 2) : '-';
                    $critRow[] = $stats['deviasi'] !== null ? number_format($stats['deviasi'], 2).'%' : '-';

                    fputcsv($handle, $critRow);
                }

                // Catatan & Saran Evaluator untuk tahap ini
                $nonEmptyFeedbacks = [];
                foreach ($stageJudges as $idx => $judge) {
                    $fb = $stageData['judge_feedback'][$judge->id] ?? null;
                    if ($fb && (trim((string) ($fb['strengths'] ?? '')) !== '' || trim((string) ($fb['improvements'] ?? '')) !== '')) {
                        $nonEmptyFeedbacks[] = [
                            'label' => $showRealNames ? $judge->name : ('Juri '.($idx + 1)),
                            'strengths' => $fb['strengths'] ?? '',
                            'improvements' => $fb['improvements'] ?? '',
                        ];
                    }
                }

                if (! empty($nonEmptyFeedbacks)) {
                    fputcsv($handle, []);
                    fputcsv($handle, ['Catatan & Saran Evaluator - '.$cat->name, 'Kelebihan & Nilai Unggul (Strengths)', 'Area Perbaikan & Rekomendasi (Opportunities for Improvement)']);
                    foreach ($nonEmptyFeedbacks as $fbRow) {
                        fputcsv($handle, [$fbRow['label'], $fbRow['strengths'], $fbRow['improvements']]);
                    }
                }

                // Empty space between stages
                fputcsv($handle, []);
                fputcsv($handle, []);
            }

            fclose($handle);
        }, 200, $headers);
    }

    /**
     * Verify Admin Password to unlock real judge names
     */
    public function verifyAdminPassword(Request $request): JsonResponse
    {
        $request->validate([
            'password' => 'required|string',
        ]);

        $password = $request->input('password');
        $sessionKey = match ($request->input('scope')) {
            'leaderboard_circles' => 'admin_unlocked_leaderboard_circles',
            'spider_scores' => 'admin_unlocked_spider_scores',
            default => 'admin_unlocked_judges',
        };

        // Jika user sedang login dan merupakan admin
        if (Auth::check() && Auth::user()->isAdmin()) {
            if (Hash::check($password, Auth::user()->password)) {
                session([$sessionKey => true]);

                return response()->json([
                    'success' => true,
                    'message' => 'Identitas Administrator terverifikasi.',
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Password Administrator tidak cocok.',
            ], 422);
        }

        // Cari semua akun admin di database untuk verifikasi password
        $adminUsers = User::role('admin')->get();
        foreach ($adminUsers as $admin) {
            if (Hash::check($password, $admin->password)) {
                session([$sessionKey => true]);

                return response()->json([
                    'success' => true,
                    'message' => 'Identitas Administrator terverifikasi.',
                ]);
            }
        }

        return response()->json([
            'success' => false,
            'message' => 'Password Administrator tidak cocok atau Anda tidak memiliki akses admin.',
        ], 422);
    }

    /**
     * Re-hide judge names or leaderboard circle identities and remove unlock from session
     */
    public function hideJudgeNames(Request $request): JsonResponse
    {
        $sessionKey = match ($request->input('scope')) {
            'leaderboard_circles' => 'admin_unlocked_leaderboard_circles',
            'spider_scores' => 'admin_unlocked_spider_scores',
            default => 'admin_unlocked_judges',
        };
        session()->forget($sessionKey);

        return response()->json([
            'success' => true,
            'revealed' => false,
        ]);
    }

    /**
     * Hapus penilaian dewan juri berdasarkan tahap dan/atau juri tertentu dengan verifikasi password admin.
     */
    public function deleteAssessments(Request $request, Circle $circle): RedirectResponse
    {
        $request->validate([
            'stage_id' => 'required',
            'judge_id' => 'required',
            'admin_password' => 'required|string',
        ]);

        $password = $request->input('admin_password');

        // Verifikasi password admin
        $isAdminValid = false;
        if (Auth::check() && Auth::user()->isAdmin()) {
            $isAdminValid = Hash::check($password, Auth::user()->password);
        } else {
            $adminUsers = User::role('admin')->get();
            foreach ($adminUsers as $admin) {
                if (Hash::check($password, $admin->password)) {
                    $isAdminValid = true;
                    break;
                }
            }
        }

        if (! $isAdminValid) {
            return back()->with('error', 'Password Administrator salah. Tindakan penghapusan penilaian dibatalkan.');
        }

        $stageId = $request->input('stage_id');
        $judgeId = $request->input('judge_id');

        DB::beginTransaction();
        try {
            $deletedDescription = '';

            // 1. Semua Tahap & Semua Juri
            if ($stageId === 'all' && $judgeId === 'all') {
                $assessmentIds = Assessment::where('circle_id', $circle->id)->pluck('id');
                AssessmentScore::whereIn('assessment_id', $assessmentIds)->delete();
                Assessment::where('circle_id', $circle->id)->delete();
                $deletedDescription = "seluruh penilaian (semua tahapan dan seluruh dewan juri) pada circle {$circle->circle_name}";
            }
            // 2. Semua Tahap, tapi Juri Tertentu
            elseif ($stageId === 'all' && $judgeId !== 'all') {
                $judge = User::find($judgeId);
                $judgeName = $judge?->name ?? "Juri (ID: {$judgeId})";
                $assessmentIds = Assessment::where('circle_id', $circle->id)
                    ->where('judge_id', $judgeId)
                    ->pluck('id');
                AssessmentScore::whereIn('assessment_id', $assessmentIds)->delete();
                Assessment::where('circle_id', $circle->id)
                    ->where('judge_id', $judgeId)
                    ->delete();
                $deletedDescription = "seluruh penilaian dari {$judgeName} di semua tahapan pada circle {$circle->circle_name}";
            }
            // 3. Tahap Tertentu, Semua Juri
            elseif ($stageId !== 'all' && $judgeId === 'all') {
                $category = CriteriaCategory::with('criteria')->findOrFail($stageId);
                $criteriaIds = $category->criteria->pluck('id');

                $assessments = Assessment::where('circle_id', $circle->id)->get();
                foreach ($assessments as $ass) {
                    AssessmentScore::where('assessment_id', $ass->id)
                        ->whereIn('assessment_criterion_id', $criteriaIds)
                        ->delete();
                    AssessmentStageFeedback::where('assessment_id', $ass->id)
                        ->where('criteria_category_id', $category->id)
                        ->delete();

                    if ($ass->scores()->count() === 0 && $ass->stageFeedbacks()->count() === 0) {
                        $ass->delete();
                    } else {
                        $this->recalculateSingleAssessment($ass);
                    }
                }
                $deletedDescription = "penilaian pada tahap {$category->name} untuk seluruh dewan juri pada circle {$circle->circle_name}";
            }
            // 4. Tahap Tertentu & Juri Tertentu
            else {
                $category = CriteriaCategory::with('criteria')->findOrFail($stageId);
                $criteriaIds = $category->criteria->pluck('id');
                $judge = User::find($judgeId);
                $judgeName = $judge?->name ?? "Juri (ID: {$judgeId})";

                $ass = Assessment::where('circle_id', $circle->id)
                    ->where('judge_id', $judgeId)
                    ->first();

                if ($ass) {
                    AssessmentScore::where('assessment_id', $ass->id)
                        ->whereIn('assessment_criterion_id', $criteriaIds)
                        ->delete();
                    AssessmentStageFeedback::where('assessment_id', $ass->id)
                        ->where('criteria_category_id', $category->id)
                        ->delete();

                    if ($ass->scores()->count() === 0 && $ass->stageFeedbacks()->count() === 0) {
                        $ass->delete();
                    } else {
                        $this->recalculateSingleAssessment($ass);
                    }
                }
                $deletedDescription = "penilaian tahap {$category->name} dari {$judgeName} pada circle {$circle->circle_name}";
            }

            // Hitung ulang nilai akhir gugus dan perbarui status
            $this->recalculateCircleScoreAndStatus($circle);

            DB::commit();

            return back()->with('success', "Berhasil menghapus {$deletedDescription}.");
        } catch (\Throwable $e) {
            DB::rollBack();

            return back()->with('error', 'Terjadi kesalahan sistem saat menghapus penilaian: '.$e->getMessage());
        }
    }

    /**
     * Hitung ulang skor total dan skor tertimbang untuk satu baris assessment (hanya dari kriteria aktif)
     */
    protected function recalculateSingleAssessment(Assessment $assessment, bool $deleteIfEmpty = true): void
    {
        $scores = AssessmentScore::with('criterion.category.criteria')->where('assessment_id', $assessment->id)->get();
        if ($scores->isEmpty() && $deleteIfEmpty) {
            $assessment->delete();

            return;
        }

        $activeScores = $scores->filter(fn ($item) => $item->criterion && $item->criterion->is_active);
        $totalScoreRaw = 0.0;
        $totalWeightedScore = 0.0;
        $countScored = $activeScores->count();

        foreach ($activeScores as $item) {
            $crit = $item->criterion;
            $score = (float) $item->score;
            $weightInParent = (float) $crit->effective_weight;
            $catWeight = $crit->category ? (float) $crit->category->weight_percentage : 100.0;

            $subtotalInParent = ($score * $weightInParent) / 100;
            if (round((float) $item->weighted_score, 2) !== round($subtotalInParent, 2)) {
                $item->update(['weighted_score' => round($subtotalInParent, 2)]);
            }

            $totalScoreRaw += $score;
            $globalContribution = $subtotalInParent * ($catWeight / 100);
            $totalWeightedScore += $globalContribution;
        }

        $averageRawScore = $countScored > 0 ? ($totalScoreRaw / $countScored) : 0.0;

        $assessment->update([
            'total_score' => round($averageRawScore, 2),
            'weighted_score' => round($totalWeightedScore, 2),
        ]);
    }

    /**
     * Hitung ulang seluruh nilai assessment & final score circle untuk tahun tertentu (misal saat kriteria di-enable/disable).
     */
    public function recalculateForYear(int $year): void
    {
        $categories = CriteriaCategory::getOrderedForYear($year);
        $maxDeviationSetting = (float) AppSetting::getValue('max_deviation_percentage', 15.0);

        $activeCriteriaLookup = [];
        foreach ($categories as $cat) {
            $catWeight = (float) $cat->weight_percentage;
            foreach ($cat->criteria as $crit) {
                if (! $crit->is_active) {
                    continue;
                }
                $activeCriteriaLookup[$crit->id] = [
                    'effective_weight' => (float) $crit->effective_weight,
                    'cat_weight' => $catWeight,
                ];
            }
        }

        $circles = Circle::where('year', $year)
            ->whereHas('assessments')
            ->with(['assessments.judge', 'assessments.scores'])
            ->get();

        DB::transaction(function () use ($circles, $categories, $activeCriteriaLookup, $maxDeviationSetting) {
            foreach ($circles as $circle) {
                foreach ($circle->assessments as $assessment) {
                    $activeScores = $assessment->scores->filter(
                        fn ($item) => isset($activeCriteriaLookup[$item->assessment_criterion_id])
                    );

                    $totalScoreRaw = 0.0;
                    $totalWeightedScore = 0.0;
                    $countScored = $activeScores->count();

                    foreach ($activeScores as $item) {
                        $meta = $activeCriteriaLookup[$item->assessment_criterion_id];
                        $score = (float) $item->score;
                        $subtotalInParent = round(($score * $meta['effective_weight']) / 100, 2);

                        if (round((float) $item->weighted_score, 2) !== $subtotalInParent) {
                            $item->weighted_score = $subtotalInParent;
                            $item->saveQuietly();
                        }

                        $totalScoreRaw += $score;
                        $totalWeightedScore += (($score * $meta['effective_weight']) / 100) * ($meta['cat_weight'] / 100);
                    }

                    $newTotal = $countScored > 0 ? round($totalScoreRaw / $countScored, 2) : 0.0;
                    $newWeighted = round($totalWeightedScore, 2);
                    if (round((float) $assessment->total_score, 2) !== $newTotal
                        || round((float) $assessment->weighted_score, 2) !== $newWeighted) {
                        $assessment->total_score = $newTotal;
                        $assessment->weighted_score = $newWeighted;
                        $assessment->saveQuietly();
                    }
                }

                $this->recalculateCircleScoreAndStatus($circle, $categories, $maxDeviationSetting);
            }
        });
    }

    /**
     * Hitung ulang skor akhir (final score), peringkat/award level, dan status gugus
     * Alur status gugus:
     * - submitted: terdaftar awal
     * - verified: diverifikasi oleh admin
     * - evaluating: ketika ada penilaian di salah satu tahap (belum semua tahap selesai)
     * - evaluated: ketika semua tahap penilaian telah selesai dinilai
     */
    protected function recalculateCircleScoreAndStatus(
        Circle $circle,
        $preloadedCategories = null,
        ?float $maxDeviationThreshold = null
    ): void {
        $this->cohortStageScoresCache = [];
        $circleYear = (int) ($circle->year ?? 2026);
        $categories = $preloadedCategories ?? CriteriaCategory::getOrderedForYear($circleYear);

        $matrixData = $this->buildAssessmentMatrix($circle, $categories, $maxDeviationThreshold, false, []);
        $finalScore = $matrixData['final_score'];
        $circle->final_score = $finalScore;

        if ($finalScore >= 90.0) {
            $circle->award_level = 'Diamond';
        } elseif ($finalScore >= 85.0) {
            $circle->award_level = 'Platinum';
        } elseif ($finalScore >= 80.0) {
            $circle->award_level = 'Gold';
        } elseif ($finalScore >= 75.0) {
            $circle->award_level = 'Silver';
        } else {
            $circle->award_level = null;
        }

        $totalStagesCount = $categories->count();
        $assessedStagesCount = 0;
        foreach ($matrixData['stages'] as $stage) {
            if (! empty($stage['judge_stage_scores'])) {
                $assessedStagesCount++;
            }
        }

        if ($totalStagesCount > 0 && $assessedStagesCount >= $totalStagesCount) {
            $circle->status = 'evaluated';
        } elseif ($assessedStagesCount > 0) {
            $circle->status = 'evaluating';
        } else {
            // Belum ada penilaian sama sekali
            if ($circle->status !== 'verified') {
                $circle->status = 'submitted';
            }
        }
        $circle->save();
    }

    /**
     * Update status circle secara cepat dari tabel dashboard oleh admin (misal: submitted -> verified)
     */
    public function updateQuickStatus(Request $request, Circle $circle): JsonResponse|RedirectResponse
    {
        if (! Auth::check() || (Auth::user()->role !== 'admin' && ! Auth::user()->hasRole('admin'))) {
            abort(403, 'Aksi ini hanya dapat dilakukan oleh Administrator.');
        }

        $validated = $request->validate([
            'status' => ['required', 'in:submitted,verified,evaluating,evaluated'],
        ]);

        $circle->update(['status' => $validated['status']]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Status circle {$circle->circle_code} berhasil diubah ke ".ucfirst($validated['status']),
                'status' => $circle->status,
            ]);
        }

        return back()->with('success', "Status circle {$circle->circle_code} berhasil diubah ke ".ucfirst($validated['status']));
    }

    /**
     * Perbarui atau tambahkan Catatan & Saran Evaluator per tahap oleh Admin dari halaman detail circle.
     */
    public function updateStageFeedback(Request $request, Circle $circle): RedirectResponse
    {
        if (! Auth::check() || ! Auth::user()->isAdmin()) {
            abort(403, 'Aksi ini hanya dapat dilakukan oleh Administrator.');
        }

        $validated = $request->validate([
            'criteria_category_id' => ['required', 'integer', 'exists:criteria_categories,id'],
            'judge_id' => ['required', 'integer', 'exists:users,id'],
            'feedback_strengths' => ['nullable', 'string'],
            'feedback_improvements' => ['nullable', 'string'],
        ]);

        $category = CriteriaCategory::findOrFail((int) $validated['criteria_category_id']);
        $judge = User::findOrFail((int) $validated['judge_id']);

        $strengths = trim((string) ($validated['feedback_strengths'] ?? '')) !== ''
            ? trim((string) $validated['feedback_strengths'])
            : null;
        $improvements = trim((string) ($validated['feedback_improvements'] ?? '')) !== ''
            ? trim((string) $validated['feedback_improvements'])
            : null;

        $assessment = Assessment::firstOrCreate(
            [
                'circle_id' => $circle->id,
                'judge_id' => $judge->id,
            ],
            [
                'assessment_period_id' => $circle->assessment_period_id,
                'total_score' => 0,
                'weighted_score' => 0,
                'status' => 'draft',
            ]
        );

        if ($strengths === null && $improvements === null) {
            AssessmentStageFeedback::where('assessment_id', $assessment->id)
                ->where('criteria_category_id', $category->id)
                ->delete();
        } else {
            AssessmentStageFeedback::updateOrCreate(
                [
                    'assessment_id' => $assessment->id,
                    'criteria_category_id' => $category->id,
                ],
                [
                    'feedback_strengths' => $strengths,
                    'feedback_improvements' => $improvements,
                ]
            );
        }

        $circleYear = (int) ($circle->year ?? 2026);
        $stageOneCategoryId = CriteriaCategory::where('year', $circleYear)
            ->orderBy('display_order', 'asc')
            ->orderBy('id', 'asc')
            ->value('id')
            ?? CriteriaCategory::orderBy('display_order', 'asc')->orderBy('id', 'asc')->value('id');

        if ($stageOneCategoryId && (int) $category->id === (int) $stageOneCategoryId) {
            $assessment->update([
                'feedback_strengths' => $strengths,
                'feedback_improvements' => $improvements,
            ]);
        }

        return back()->with('success', "Catatan & saran evaluator untuk tahap {$category->name} berhasil diperbarui.");
    }
}
