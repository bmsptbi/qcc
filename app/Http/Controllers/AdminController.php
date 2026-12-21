<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\AssessmentCriterion;
use App\Models\AssessmentPeriod;
use App\Models\AssessmentScore;
use App\Models\Circle;
use App\Models\CircleCategory;
use App\Models\CircleMember;
use App\Models\CriteriaCategory;
use App\Models\Department;
use App\Models\JudgeAssignment;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminController extends Controller
{
    /**
     * Halaman manajemen daftar gugus QCC (Tabel, Filter, Edit, Hapus)
     */
    public function circlesIndex(Request $request): View
    {
        $periods = AssessmentPeriod::orderByDesc('year')->get();
        $categories = CircleCategory::where('is_active', true)->get();
        $departments = Department::where('is_active', true)->orderBy('display_order', 'asc')->get();

        $currentYear = (int) date('Y');

        // Sinkronisasi filter tahun dari query param atau default ke tahun sekarang
        if ($request->has('year') && $request->query('year') !== null && $request->query('year') !== '') {
            $selectedYear = $request->query('year');
            if ($selectedYear === 'all' || is_numeric($selectedYear)) {
                session(['active_year' => $selectedYear === 'all' ? 'all' : (int) $selectedYear]);
            }
        } else {
            $selectedYear = $currentYear;
            session(['active_year' => $currentYear]);
        }

        $query = Circle::with(['period', 'category', 'department', 'leader', 'facilitator', 'members'])
            ->withCount(['members', 'assessments']);

        if ($selectedYear !== 'all' && ! empty($selectedYear)) {
            $query->where('year', (int) $selectedYear);
        }

        if ($request->filled('period_id')) {
            $query->where('assessment_period_id', $request->period_id);
        }

        if ($request->filled('department_id')) {
            $query->where('department_id', $request->department_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('circle_name', 'like', "%{$s}%")
                    ->orWhere('circle_code', 'like', "%{$s}%")
                    ->orWhere('theme_title', 'like', "%{$s}%");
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
            case 'members':
            case 'members_count':
                $query->orderBy('members_count', $direction)->orderBy('id', 'asc');
                break;
            case 'schedule':
            case 'presentation_schedule':
                $query->orderByRaw("presentation_schedule IS NULL, presentation_schedule {$direction}")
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

        $circles = $query->paginate(15)->withQueryString();

        $statsQuery = Circle::query();
        if ($selectedYear !== 'all' && ! empty($selectedYear)) {
            $statsQuery->where('year', (int) $selectedYear);
        }

        $stats = [
            'total' => (clone $statsQuery)->count(),
            'submitted' => (clone $statsQuery)->where('status', 'submitted')->count(),
            'verified' => (clone $statsQuery)->where('status', 'verified')->count(),
            'evaluating' => (clone $statsQuery)->where('status', 'evaluating')->count(),
            'evaluated' => (clone $statsQuery)->whereIn('status', ['evaluated', 'awarded'])->count(),
        ];

        // Statistik circle per departemen untuk visualisasi bar chart
        $departmentStats = Department::where('is_active', true)
            ->withCount(['circles' => function ($q) use ($selectedYear) {
                if ($selectedYear !== 'all' && ! empty($selectedYear)) {
                    $q->where('year', (int) $selectedYear);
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

        return view('admin.circles.index', compact('circles', 'periods', 'categories', 'departments', 'stats', 'departmentStats', 'selectedYear'));
    }

    /**
     * Tampilkan form pendaftaran circle baru (Hanya Data Utama & Susunan Anggota)
     */
    public function createCircle(): View
    {
        $departments = Department::where('is_active', true)->orderBy('display_order', 'asc')->get();
        $facilitators = User::orderBy('name', 'asc')->get();
        $periods = AssessmentPeriod::orderByDesc('year')->get();

        $activeYear = session('active_year', (int) date('Y'));
        if ($activeYear === 'all') {
            $activeYear = (int) date('Y');
        }

        return view('admin.circles.create', compact('departments', 'facilitators', 'periods', 'activeYear'));
    }

    /**
     * Simpan pendaftaran circle dan anggota timnya (Kode otomatis di-generate unik di backend)
     */
    public function storeCircle(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'circle_code' => ['nullable', 'string', 'max:50'],
            'circle_name' => ['required', 'string', 'max:150'],
            'theme_title' => ['required', 'string', 'max:255'],
            'sharepoint_url' => ['nullable', 'string', 'max:2000'],
            'department_id' => ['required', 'exists:departments,id'],
            'facilitator_id' => ['nullable', 'exists:users,id'],
            'status' => ['nullable', 'in:submitted,verified,evaluating,evaluated,draft,scheduled,awarded'],
            'year' => ['nullable', 'integer', 'min:2000', 'max:2099'],
            'circle_category_id' => ['nullable', 'exists:circle_categories,id'],
            'assessment_period_id' => ['nullable', 'exists:assessment_periods,id'],
            'members' => ['nullable', 'array'],
            'members.*.name' => ['required_with:members.*.nik', 'string', 'max:150'],
            'members.*.nik' => ['required_with:members.*.name', 'string', 'max:50'],
            'members.*.role' => ['required_with:members.*.name', 'in:leader,secretary,facilitator,member'],
            'members.*.email' => ['nullable', 'email'],
        ]);

        $year = (int) ($validated['year'] ?? session('active_year', date('Y')));
        $periodId = $validated['assessment_period_id'] ?? null;
        if (! $periodId) {
            $period = AssessmentPeriod::firstOrCreate(
                ['year' => $year],
                [
                    'name' => "Konvensi Mutu & QCC {$year}",
                    'theme' => "Continuous Improvement & Innovation {$year}",
                    'status' => 'active',
                    'start_date' => "{$year}-01-01",
                    'end_date' => "{$year}-12-31",
                ]
            );
            $periodId = $period->id;
        }

        $categoryId = $validated['circle_category_id'] ?? CircleCategory::first()?->id;

        $circle = DB::transaction(function () use ($validated, $year, $periodId, $categoryId) {
            // Auto-generate kode gugus secara unik jika tidak diisi manual
            $circleCode = ! empty($validated['circle_code']) ? strtoupper(trim($validated['circle_code'])) : null;

            if (! $circleCode) {
                // Lock row tahun terkait agar tidak ada tabrakan nomor saat user mendaftar bersamaan
                $count = Circle::where('year', $year)->lockForUpdate()->count();
                $seq = $count + 1;
                do {
                    $candidate = sprintf('QCC-%d-%03d', $year, $seq);
                    if (! Circle::where('circle_code', $candidate)->exists()) {
                        $circleCode = $candidate;
                        break;
                    }
                    $seq++;
                } while (true);
            }

            $newCircle = Circle::create([
                'assessment_period_id' => $periodId,
                'year' => $year,
                'circle_category_id' => $categoryId,
                'department_id' => $validated['department_id'],
                'facilitator_id' => $validated['facilitator_id'] ?? null,
                'circle_code' => $circleCode,
                'circle_name' => $validated['circle_name'],
                'theme_title' => $validated['theme_title'],
                'sharepoint_url' => $validated['sharepoint_url'] ?? null,
                'status' => $validated['status'] ?? 'submitted',
            ]);

            // Simpan anggota tim
            if (! empty($validated['members'])) {
                foreach ($validated['members'] as $m) {
                    if (! empty($m['name']) && ! empty($m['nik'])) {
                        CircleMember::create([
                            'circle_id' => $newCircle->id,
                            'name' => $m['name'],
                            'nik' => $m['nik'],
                            'role' => $m['role'] ?? 'member',
                            'email' => $m['email'] ?? null,
                        ]);
                    }
                }
            }

            return $newCircle;
        });

        return redirect()->route('admin.circles.index')
            ->with('success', "Circle {$circle->circle_name} ({$circle->circle_code}) periode {$circle->year} berhasil didaftarkan!");
    }

    /**
     * Tampilkan form edit circle
     */
    public function editCircle(Circle $circle): View
    {
        $circle->load(['members', 'department', 'facilitator']);
        $periods = AssessmentPeriod::orderByDesc('year')->get();
        $departments = Department::where('is_active', true)->orderBy('display_order', 'asc')->get();
        $facilitators = User::orderBy('name', 'asc')->get();

        return view('admin.circles.edit', compact('circle', 'periods', 'departments', 'facilitators'));
    }

    /**
     * Update data gugus QCC beserta anggota timnya
     */
    public function updateCircle(Request $request, Circle $circle): RedirectResponse
    {
        $validated = $request->validate([
            'circle_code' => ['required', 'string', 'max:50', 'unique:circles,circle_code,'.$circle->id],
            'circle_name' => ['required', 'string', 'max:150'],
            'theme_title' => ['required', 'string', 'max:255'],
            'sharepoint_url' => ['nullable', 'string', 'max:2000'],
            'year' => ['required', 'integer', 'min:2000', 'max:2099'],
            'assessment_period_id' => ['nullable', 'exists:assessment_periods,id'],
            'circle_category_id' => ['nullable', 'exists:circle_categories,id'],
            'department_id' => ['required', 'exists:departments,id'],
            'facilitator_id' => ['nullable', 'exists:users,id'],
            'problem_statement' => ['nullable', 'string'],
            'target_statement' => ['nullable', 'string'],
            'presentation_schedule' => ['nullable', 'date'],
            'presentation_room' => ['nullable', 'string', 'max:150'],
            'status' => ['required', 'in:submitted,verified,evaluating,evaluated,draft,scheduled,awarded'],
            'members' => ['nullable', 'array'],
            'members.*.name' => ['required_with:members.*.nik', 'string', 'max:150'],
            'members.*.nik' => ['required_with:members.*.name', 'string', 'max:50'],
            'members.*.role' => ['required_with:members.*.name', 'in:leader,secretary,facilitator,member'],
            'members.*.email' => ['nullable', 'email'],
        ]);

        $year = (int) $validated['year'];
        $periodId = $validated['assessment_period_id'] ?? null;
        if (! $periodId) {
            $period = AssessmentPeriod::firstOrCreate(
                ['year' => $year],
                [
                    'name' => "Konvensi Mutu & QCC {$year}",
                    'theme' => "Continuous Improvement & Innovation {$year}",
                    'status' => 'active',
                    'start_date' => "{$year}-01-01",
                    'end_date' => "{$year}-12-31",
                ]
            );
            $periodId = $period->id;
        }

        $circle->update([
            'assessment_period_id' => $periodId,
            'year' => $year,
            'circle_category_id' => $validated['circle_category_id'] ?? $circle->circle_category_id ?? CircleCategory::first()?->id,
            'department_id' => $validated['department_id'],
            'facilitator_id' => $validated['facilitator_id'] ?? null,
            'circle_code' => strtoupper($validated['circle_code']),
            'circle_name' => $validated['circle_name'],
            'theme_title' => $validated['theme_title'],
            'sharepoint_url' => $validated['sharepoint_url'] ?? null,
            'problem_statement' => $validated['problem_statement'] ?? null,
            'target_statement' => $validated['target_statement'] ?? null,
            'presentation_schedule' => $validated['presentation_schedule'] ?? null,
            'presentation_room' => $validated['presentation_room'] ?? null,
            'status' => $validated['status'],
        ]);

        // Perbarui anggota tim jika diberikan
        if (isset($validated['members'])) {
            $circle->members()->delete();
            foreach ($validated['members'] as $m) {
                if (! empty($m['name']) && ! empty($m['nik'])) {
                    CircleMember::create([
                        'circle_id' => $circle->id,
                        'name' => $m['name'],
                        'nik' => $m['nik'],
                        'role' => $m['role'] ?? 'member',
                        'email' => $m['email'] ?? null,
                    ]);
                }
            }
        }

        return redirect()->route('admin.circles.index')
            ->with('success', "Data circle {$circle->circle_name} ({$circle->circle_code}) berhasil diperbarui!");
    }

    /**
     * Hapus gugus QCC beserta anggota dan skor penilaiannya
     */
    public function destroyCircle(Circle $circle): RedirectResponse
    {
        $name = $circle->circle_name;
        $code = $circle->circle_code;

        foreach ($circle->assessments as $assessment) {
            $assessment->scores()->delete();
            $assessment->delete();
        }

        $circle->members()->delete();
        $circle->delete();

        return redirect()->route('admin.circles.index')
            ->with('success', "Circle {$name} ({$code}) beserta seluruh data penilaiannya telah dihapus!");
    }

    /**
     * Export data seluruh gugus ke format Excel / CSV
     */
    public function exportCircles(Request $request): StreamedResponse
    {
        // Sinkronisasi filter tahun dari query param atau fallback ke session active_year
        if ($request->has('year')) {
            $selectedYear = $request->query('year');
        } else {
            $selectedYear = session('active_year', date('Y'));
        }

        $query = Circle::with(['department', 'facilitator', 'members'])->orderBy('year', 'desc')->orderBy('circle_code', 'asc');

        if ($selectedYear !== 'all' && ! empty($selectedYear)) {
            $query->where('year', (int) $selectedYear);
        }
        if ($request->filled('period_id')) {
            $query->where('assessment_period_id', $request->period_id);
        }
        if ($request->filled('department_id')) {
            $query->where('department_id', $request->department_id);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('circle_name', 'like', "%{$s}%")
                    ->orWhere('circle_code', 'like', "%{$s}%")
                    ->orWhere('theme_title', 'like', "%{$s}%");
            });
        }

        $circles = $query->get();
        $yearSuffix = ($selectedYear && $selectedYear !== 'all') ? "_{$selectedYear}" : '_SemuaTahun';
        $filename = 'Data_Circle_QCC'.$yearSuffix.'_'.date('Ymd_His').'.csv';

        return response()->stream(function () use ($circles) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF"); // UTF-8 BOM agar terbaca sempurna di Excel

            // Header kolom
            fputcsv($handle, [
                'Kode Circle',
                'Nama Circle',
                'Judul Tema',
                'Departemen',
                'Tahun',
                'Email Fasilitator',
                'Link SharePoint',
                'Status',
                'Susunan Anggota',
            ]);

            foreach ($circles as $c) {
                // Urutkan anggota: Leader urutan 1, Secretary urutan 2, Member urutan 3 dst
                $roleOrder = ['leader' => 1, 'secretary' => 2, 'member' => 3];
                $sortedMembers = $c->members->sort(function ($a, $b) use ($roleOrder) {
                    $orderA = $roleOrder[$a->role] ?? 4;
                    $orderB = $roleOrder[$b->role] ?? 4;

                    return $orderA <=> $orderB ?: $a->id <=> $b->id;
                });

                // Format: Nama*NIK
                $membersFormatted = $sortedMembers->map(function ($m) {
                    return "{$m->name}*{$m->nik}";
                })->implode('; ');

                fputcsv($handle, [
                    $c->circle_code,
                    $c->circle_name,
                    $c->theme_title,
                    $c->department?->name ?? '',
                    $c->year,
                    $c->facilitator?->email ?? '',
                    $c->sharepoint_url ?? '',
                    $c->status,
                    $membersFormatted,
                ]);
            }

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Export data anggota seluruh circle ke format CSV (1 baris per anggota)
     */
    public function exportCircleMembers(Request $request): StreamedResponse
    {
        // Sinkronisasi filter tahun dari query param atau fallback ke session active_year
        if ($request->has('year')) {
            $selectedYear = $request->query('year');
        } else {
            $selectedYear = session('active_year', date('Y'));
        }

        $query = Circle::with(['department', 'facilitator', 'members'])->orderBy('year', 'desc')->orderBy('circle_code', 'asc');

        if ($selectedYear !== 'all' && ! empty($selectedYear)) {
            $query->where('year', (int) $selectedYear);
        }
        if ($request->filled('period_id')) {
            $query->where('assessment_period_id', $request->period_id);
        }
        if ($request->filled('department_id')) {
            $query->where('department_id', $request->department_id);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('circle_name', 'like', "%{$s}%")
                    ->orWhere('circle_code', 'like', "%{$s}%")
                    ->orWhere('theme_title', 'like', "%{$s}%");
            });
        }

        $circles = $query->get();
        $yearSuffix = ($selectedYear && $selectedYear !== 'all') ? "_{$selectedYear}" : '_SemuaTahun';
        $filename = 'Data_Anggota_Circle_QCC'.$yearSuffix.'_'.date('Ymd_His').'.csv';

        return response()->stream(function () use ($circles) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF"); // UTF-8 BOM agar terbaca sempurna di Excel

            // Header kolom
            fputcsv($handle, [
                'Kode Circle',
                'Nama Circle',
                'Nama Anggota',
                'NIK',
                'Peran',
                'Email',
                'Departemen',
                'Tahun',
            ]);

            $roleLabels = [
                'leader' => 'Leader',
                'secretary' => 'Secretary',
                'facilitator' => 'Facilitator',
                'member' => 'Member',
            ];
            $roleOrder = ['leader' => 1, 'secretary' => 2, 'facilitator' => 3, 'member' => 4];

            foreach ($circles as $c) {
                $sortedMembers = $c->members->sort(function ($a, $b) use ($roleOrder) {
                    $orderA = $roleOrder[$a->role] ?? 5;
                    $orderB = $roleOrder[$b->role] ?? 5;

                    return $orderA <=> $orderB ?: $a->id <=> $b->id;
                });

                if ($sortedMembers->isEmpty()) {
                    // Tulis 1 baris untuk circle ini meski belum ada anggota, agar circle tetap muncul
                    fputcsv($handle, [
                        $c->circle_code,
                        $c->circle_name,
                        '',
                        '',
                        '',
                        '',
                        $c->department?->name ?? '',
                        $c->year,
                    ]);
                } else {
                    foreach ($sortedMembers as $m) {
                        fputcsv($handle, [
                            $c->circle_code,
                            $c->circle_name,
                            $m->name,
                            $m->nik,
                            $roleLabels[$m->role] ?? ucfirst($m->role),
                            $m->email ?? '',
                            $c->department?->name ?? '',
                            $c->year,
                        ]);
                    }
                }
            }

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Unduh template contoh format Excel / CSV untuk import circle
     */
    public function downloadCircleTemplate(): StreamedResponse
    {
        $filename = 'Template_Import_Circle_QCC.csv';

        return response()->stream(function () {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Kode Circle',
                'Nama Circle',
                'Judul Tema',
                'Departemen',
                'Tahun',
                'Email Fasilitator',
                'Link SharePoint',
                'Status',
                'Susunan Anggota',
            ]);

            // Contoh 1: Edit gugus lama (menggunakan Kode Gugus yang sudah ada)
            // Susunan Anggota format: Nama*NIK (urutan 1 = Leader, urutan 2 = Secretary, urutan 3 dst = Anggota)
            fputcsv($handle, [
                'QCC-2026-001',
                'TES CIRCLE EDIT',
                'Optimalisasi Efisiensi Mesin Drawing Line 2',
                'Manufacturing & Operations',
                '2026',
                'iman.sugih@bekaert.com',
                'https://bekaert.sharepoint.com/:f:/r/teams/qcc-tes',
                'scheduled',
                'Budi Santoso*10001; Siti Aminah*10002; Joko Widodo*10003',
            ]);

            // Contoh 2: Tambah circle baru (Kode Circle dikosongkan agar otomatis di-generate)
            fputcsv($handle, [
                '',
                'CIRCLE INOVASI BARU',
                'Pengurangan Scrap Wire Melalui Kaizen 5S',
                'Engineering',
                '2026',
                'antonius.aswin@bekaert.com',
                '',
                'scheduled',
                'Ahmad Dahlan*10004; Dewi Sartika*10005',
            ]);

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Unduh template per anggota untuk import / update anggota circle
     */
    public function downloadMemberTemplate(): StreamedResponse
    {
        $filename = 'Template_Import_Anggota_Circle_QCC.csv';

        return response()->stream(function () {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Kode Circle',
                'Nama Circle',
                'Nama Anggota',
                'NIK',
                'Peran',
                'Email',
                'Departemen',
                'Tahun',
            ]);

            // Contoh Data Circle 1: 3 anggota
            fputcsv($handle, [
                'QCC-2026-001',
                'Captain WWD',
                'Budi Santoso',
                '10001',
                'Leader',
                'budi.santoso@bekaert.com',
                'WWD',
                '2026',
            ]);
            fputcsv($handle, [
                'QCC-2026-001',
                'Captain WWD',
                'Siti Aminah',
                '10002',
                'Secretary',
                'siti.aminah@bekaert.com',
                'WWD',
                '2026',
            ]);
            fputcsv($handle, [
                'QCC-2026-001',
                'Captain WWD',
                'Joko Widodo',
                '10003',
                'Member',
                'joko.widodo@bekaert.com',
                'WWD',
                '2026',
            ]);

            // Contoh Data Circle 2: 2 anggota
            fputcsv($handle, [
                'QCC-2026-002',
                'Spider Web',
                'Ahmad Dahlan',
                '10004',
                'Leader',
                'ahmad.dahlan@bekaert.com',
                'QORD',
                '2026',
            ]);
            fputcsv($handle, [
                'QCC-2026-002',
                'Spider Web',
                'Dewi Sartika',
                '10005',
                'Member',
                'dewi.sartika@bekaert.com',
                'QORD',
                '2026',
            ]);

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Import data gugus dari file Excel / CSV (Bulk Create & Update)
     */
    public function importCircles(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
        ], [
            'file.required' => 'Silakan pilih file CSV yang ingin diimpor.',
            'file.max' => 'Ukuran file maksimal adalah 10 MB.',
        ]);

        $file = $request->file('file');
        $filePath = $file->getRealPath();

        // Buka file dan deteksi delimiter
        $content = file_get_contents($filePath);
        if ($content === false || trim($content) === '') {
            return back()->with('error', 'File yang diunggah kosong.');
        }

        // Hapus BOM jika ada
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }

        $lines = preg_split('/\r\n|\r|\n/', trim($content));
        if (empty($lines)) {
            return back()->with('error', 'File tidak memiliki baris data.');
        }

        // Deteksi delimiter (koma, titik koma, tab)
        $firstLine = $lines[0];
        $semicolonCount = substr_count($firstLine, ';');
        $commaCount = substr_count($firstLine, ',');
        $tabCount = substr_count($firstLine, "\t");

        $delimiter = ',';
        if ($semicolonCount > $commaCount && $semicolonCount > $tabCount) {
            $delimiter = ';';
        } elseif ($tabCount > $commaCount && $tabCount > $semicolonCount) {
            $delimiter = "\t";
        }

        $handle = fopen($filePath, 'r');
        // Lewati BOM jika ada
        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        $header = fgetcsv($handle, 0, $delimiter);
        if (! $header) {
            fclose($handle);

            return back()->with('error', 'Gagal membaca baris header CSV.');
        }

        // Cek jika file yang diunggah sebenarnya adalah format Template Per Anggota
        $hasMemberColumn = false;
        $hasSusunanAnggota = false;
        foreach ($header as $col) {
            $colClean = strtolower(trim(preg_replace('/[^a-zA-Z0-9]/', '', $col)));
            if (str_contains($colClean, 'namaanggota') || str_contains($colClean, 'namalengkap') || $colClean === 'membername') {
                $hasMemberColumn = true;
            }
            if (str_contains($colClean, 'susunananggota')) {
                $hasSusunanAnggota = true;
            }
        }

        if ($hasMemberColumn && ! $hasSusunanAnggota) {
            fclose($handle);

            return $this->importCircleMembers($request);
        }

        // Petakan kolom
        $colMap = [
            'code' => null,
            'name' => null,
            'theme' => null,
            'dept' => null,
            'year' => null,
            'fac' => null,
            'sharepoint' => null,
            'status' => null,
            'members' => null,
        ];

        foreach ($header as $idx => $col) {
            $colClean = strtolower(trim(preg_replace('/[^a-zA-Z0-9]/', '', $col)));
            if (str_contains($colClean, 'kodegugus') || str_contains($colClean, 'kodecircle') || $colClean === 'code' || $colClean === 'circlecode') {
                $colMap['code'] = $idx;
            } elseif (str_contains($colClean, 'namagugus') || str_contains($colClean, 'namacircle') || $colClean === 'name' || $colClean === 'circlename') {
                $colMap['name'] = $idx;
            } elseif (str_contains($colClean, 'tema') || $colClean === 'themetitle' || $colClean === 'judul') {
                $colMap['theme'] = $idx;
            } elseif (str_contains($colClean, 'departemen') || $colClean === 'department' || $colClean === 'dept') {
                $colMap['dept'] = $idx;
            } elseif (str_contains($colClean, 'tahun') || $colClean === 'year') {
                $colMap['year'] = $idx;
            } elseif (str_contains($colClean, 'fasilitator') || str_contains($colClean, 'facilitator') || str_contains($colClean, 'emailfasilitator')) {
                $colMap['fac'] = $idx;
            } elseif (str_contains($colClean, 'sharepoint') || str_contains($colClean, 'link')) {
                $colMap['sharepoint'] = $idx;
            } elseif (str_contains($colClean, 'status')) {
                $colMap['status'] = $idx;
            } elseif (str_contains($colClean, 'anggota') || str_contains($colClean, 'member')) {
                $colMap['members'] = $idx;
            }
        }

        if ($colMap['name'] === null && $colMap['theme'] === null) {
            fclose($handle);

            return back()->with('error', 'Format header CSV tidak sesuai. Minimal kolom "Nama Circle" dan "Judul Tema" harus tersedia.');
        }

        $createdCount = 0;
        $updatedCount = 0;
        $activeYearDefault = (int) session('active_year', date('Y'));

        DB::beginTransaction();
        try {
            while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                if (empty($row) || (count($row) === 1 && trim($row[0]) === '')) {
                    continue;
                }

                $codeVal = $colMap['code'] !== null && isset($row[$colMap['code']]) ? strtoupper(trim($row[$colMap['code']])) : '';
                $nameVal = $colMap['name'] !== null && isset($row[$colMap['name']]) ? trim($row[$colMap['name']]) : '';
                $themeVal = $colMap['theme'] !== null && isset($row[$colMap['theme']]) ? trim($row[$colMap['theme']]) : '';
                $deptVal = $colMap['dept'] !== null && isset($row[$colMap['dept']]) ? trim($row[$colMap['dept']]) : '';
                $yearVal = $colMap['year'] !== null && isset($row[$colMap['year']]) && is_numeric(trim($row[$colMap['year']])) ? (int) trim($row[$colMap['year']]) : $activeYearDefault;
                $facVal = $colMap['fac'] !== null && isset($row[$colMap['fac']]) ? trim($row[$colMap['fac']]) : '';
                $spVal = $colMap['sharepoint'] !== null && isset($row[$colMap['sharepoint']]) ? trim($row[$colMap['sharepoint']]) : '';
                $statusVal = $colMap['status'] !== null && isset($row[$colMap['status']]) ? strtolower(trim($row[$colMap['status']])) : 'submitted';
                $membersVal = $colMap['members'] !== null && isset($row[$colMap['members']]) ? trim($row[$colMap['members']]) : '';

                if (empty($nameVal)) {
                    continue;
                }

                if (! in_array($statusVal, ['submitted', 'verified', 'evaluating', 'evaluated', 'draft', 'scheduled', 'awarded'])) {
                    $statusVal = 'submitted';
                }

                // Cari atau pasangkan Departemen
                $department = null;
                if (! empty($deptVal)) {
                    $department = Department::where('name', 'like', "%{$deptVal}%")->first();
                }
                if (! $department) {
                    $department = Department::first();
                }

                // Cari Fasilitator berdasarkan Email (atau fallback NIK / Nama)
                $facilitator = null;
                if (! empty($facVal)) {
                    $facilitator = User::where('email', $facVal)->first()
                        ?? User::where('nik', $facVal)->first()
                        ?? User::where('name', 'like', "%{$facVal}%")->first();
                }

                // Periode
                $period = AssessmentPeriod::firstOrCreate(
                    ['year' => $yearVal],
                    [
                        'name' => "Konvensi Mutu & QCC {$yearVal}",
                        'theme' => "Continuous Improvement & Innovation {$yearVal}",
                        'status' => 'active',
                        'start_date' => "{$yearVal}-01-01",
                        'end_date' => "{$yearVal}-12-31",
                    ]
                );

                // Cek apakah gugus sudah ada berdasarkan Kode Gugus
                $circle = null;
                if (! empty($codeVal)) {
                    $circle = Circle::where('circle_code', $codeVal)->first();
                }

                if ($circle) {
                    // Update gugus yang sudah ada
                    $circle->update([
                        'circle_name' => $nameVal,
                        'theme_title' => $themeVal ?: $circle->theme_title,
                        'department_id' => $department->id,
                        'year' => $yearVal,
                        'assessment_period_id' => $period->id,
                        'facilitator_id' => $facilitator ? $facilitator->id : $circle->facilitator_id,
                        'sharepoint_url' => $spVal ?: $circle->sharepoint_url,
                        'status' => $statusVal,
                    ]);
                    $updatedCount++;
                } else {
                    // Buat kode jika kosong
                    if (empty($codeVal)) {
                        $count = Circle::where('year', $yearVal)->count();
                        $seq = $count + 1;
                        do {
                            $candidate = sprintf('QCC-%d-%03d', $yearVal, $seq);
                            if (! Circle::where('circle_code', $candidate)->exists()) {
                                $codeVal = $candidate;
                                break;
                            }
                            $seq++;
                        } while (true);
                    }

                    $circle = Circle::create([
                        'circle_code' => $codeVal,
                        'circle_name' => $nameVal,
                        'theme_title' => $themeVal ?: $nameVal,
                        'department_id' => $department->id,
                        'year' => $yearVal,
                        'assessment_period_id' => $period->id,
                        'circle_category_id' => CircleCategory::first()?->id,
                        'facilitator_id' => $facilitator?->id,
                        'sharepoint_url' => $spVal ?: null,
                        'status' => $statusVal,
                    ]);
                    $createdCount++;
                }

                // Sinkronisasi Anggota jika kolom anggota terisi
                // Format yang didukung: Nama*NIK dipisahkan ';'
                // Posisi otomatis: Urutan ke-1 = Leader, Urutan ke-2 = Secretary, Urutan ke-3 dst = Member
                if (! empty($membersVal)) {
                    $circle->members()->delete();
                    $memberItems = preg_split('/[;\n]+/', $membersVal);
                    $memberIndex = 0;

                    foreach ($memberItems as $mItem) {
                        $mItem = trim($mItem);
                        if (empty($mItem)) {
                            continue;
                        }

                        // Parse Nama*NIK (atau fallback : atau (NIK))
                        $mName = $mItem;
                        $mNik = '';

                        if (str_contains($mItem, '*')) {
                            $parts = explode('*', $mItem);
                            $mName = trim($parts[0] ?? '');
                            $mNik = trim($parts[1] ?? '');
                        } elseif (str_contains($mItem, ':')) {
                            $parts = explode(':', $mItem);
                            $mName = trim($parts[0] ?? '');
                            $mNik = trim($parts[1] ?? '');
                        } elseif (preg_match('/^(.*?)\s*\((.*?)\)$/', $mItem, $matches)) {
                            $mName = trim($matches[1]);
                            $mNik = trim($matches[2]);
                        }

                        if (empty($mNik)) {
                            $mNik = 'EMP-'.rand(1000, 9999);
                        }

                        // Penentuan peran otomatis sesuai urutan:
                        // 1 = Leader, 2 = Secretary, 3 dst = Member
                        if ($memberIndex === 0) {
                            $mRole = 'leader';
                        } elseif ($memberIndex === 1) {
                            $mRole = 'secretary';
                        } else {
                            $mRole = 'member';
                        }

                        if (! empty($mName)) {
                            CircleMember::create([
                                'circle_id' => $circle->id,
                                'name' => $mName,
                                'nik' => $mNik,
                                'role' => $mRole,
                            ]);
                            $memberIndex++;
                        }
                    }
                }
            }

            DB::commit();
            fclose($handle);

            return redirect()->route('admin.circles.index')
                ->with('success', "Proses import berhasil! {$createdCount} circle baru ditambahkan dan {$updatedCount} circle berhasil diperbarui.");
        } catch (\Throwable $e) {
            DB::rollBack();
            fclose($handle);

            return back()->with('error', 'Gagal memproses file import: '.$e->getMessage());
        }
    }

    /**
     * Import / bulk update anggota circle dari file CSV format per-anggota.
     * Mengizinkan penambahan anggota baru (tambah baris) atau penghapusan anggota (hapus baris).
     */
    public function importCircleMembers(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
        ], [
            'file.required' => 'Silakan pilih file CSV yang ingin diimpor.',
            'file.max' => 'Ukuran file maksimal adalah 10 MB.',
        ]);

        $file = $request->file('file');
        $filePath = $file->getRealPath();

        $content = file_get_contents($filePath);
        if ($content === false || trim($content) === '') {
            return back()->with('error', 'File yang diunggah kosong.');
        }

        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }

        $lines = preg_split('/\r\n|\r|\n/', trim($content));
        if (empty($lines)) {
            return back()->with('error', 'File tidak memiliki baris data.');
        }

        $firstLine = $lines[0];
        $semicolonCount = substr_count($firstLine, ';');
        $commaCount = substr_count($firstLine, ',');
        $tabCount = substr_count($firstLine, "\t");

        $delimiter = ',';
        if ($semicolonCount > $commaCount && $semicolonCount > $tabCount) {
            $delimiter = ';';
        } elseif ($tabCount > $commaCount && $tabCount > $semicolonCount) {
            $delimiter = "\t";
        }

        $handle = fopen($filePath, 'r');
        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        $header = fgetcsv($handle, 0, $delimiter);
        if (! $header) {
            fclose($handle);

            return back()->with('error', 'Gagal membaca baris header CSV.');
        }

        // Cek jika pengguna mengunggah template circle (1 baris per circle) ke form ini
        $hasSusunanAnggota = false;
        foreach ($header as $col) {
            $cClean = strtolower(trim(preg_replace('/[^a-zA-Z0-9]/', '', $col)));
            if (str_contains($cClean, 'susunananggota')) {
                $hasSusunanAnggota = true;
                break;
            }
        }
        if ($hasSusunanAnggota) {
            fclose($handle);

            return $this->importCircles($request);
        }

        // Petakan kolom
        $colMap = [
            'circle_code' => null,
            'circle_name' => null,
            'member_name' => null,
            'nik' => null,
            'role' => null,
            'email' => null,
            'dept' => null,
            'year' => null,
        ];

        foreach ($header as $idx => $col) {
            $colClean = strtolower(trim(preg_replace('/[^a-zA-Z0-9]/', '', $col)));
            if (str_contains($colClean, 'kodegugus') || str_contains($colClean, 'kodecircle') || $colClean === 'code' || $colClean === 'circlecode' || $colClean === 'kode') {
                $colMap['circle_code'] = $idx;
            } elseif (str_contains($colClean, 'namaanggota') || str_contains($colClean, 'namalengkap') || $colClean === 'membername' || str_contains($colClean, 'namamember')) {
                $colMap['member_name'] = $idx;
            } elseif (str_contains($colClean, 'namagugus') || str_contains($colClean, 'namacircle') || $colClean === 'circlename' || $colClean === 'circle') {
                $colMap['circle_name'] = $idx;
            } elseif ($colClean === 'nik' || str_contains($colClean, 'nomorinduk') || str_contains($colClean, 'idkaryawan')) {
                $colMap['nik'] = $idx;
            } elseif (str_contains($colClean, 'peran') || str_contains($colClean, 'role') || str_contains($colClean, 'jabatan') || str_contains($colClean, 'posisi')) {
                $colMap['role'] = $idx;
            } elseif (str_contains($colClean, 'email')) {
                $colMap['email'] = $idx;
            } elseif (str_contains($colClean, 'departemen') || str_contains($colClean, 'department') || $colClean === 'dept') {
                $colMap['dept'] = $idx;
            } elseif (str_contains($colClean, 'tahun') || str_contains($colClean, 'year') || str_contains($colClean, 'periode')) {
                $colMap['year'] = $idx;
            } elseif ($colClean === 'name' || $colClean === 'nama') {
                if ($colMap['member_name'] === null) {
                    $colMap['member_name'] = $idx;
                } elseif ($colMap['circle_name'] === null) {
                    $colMap['circle_name'] = $idx;
                }
            }
        }

        if ($colMap['circle_code'] === null && $colMap['circle_name'] === null) {
            fclose($handle);

            return back()->with('error', 'Format header CSV tidak sesuai. Minimal kolom "Kode Circle" atau "Nama Circle" harus tersedia.');
        }

        $activeYearDefault = (int) session('active_year', date('Y'));
        $circlesData = [];

        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            if (empty($row) || (count($row) === 1 && trim($row[0]) === '')) {
                continue;
            }

            $circleCode = $colMap['circle_code'] !== null && isset($row[$colMap['circle_code']]) ? strtoupper(trim($row[$colMap['circle_code']])) : '';
            $circleName = $colMap['circle_name'] !== null && isset($row[$colMap['circle_name']]) ? trim($row[$colMap['circle_name']]) : '';
            $memberName = $colMap['member_name'] !== null && isset($row[$colMap['member_name']]) ? trim($row[$colMap['member_name']]) : '';
            $memberNik = $colMap['nik'] !== null && isset($row[$colMap['nik']]) ? trim($row[$colMap['nik']]) : '';
            $memberRole = $colMap['role'] !== null && isset($row[$colMap['role']]) ? trim($row[$colMap['role']]) : '';
            $memberEmail = $colMap['email'] !== null && isset($row[$colMap['email']]) ? trim($row[$colMap['email']]) : '';
            $deptVal = $colMap['dept'] !== null && isset($row[$colMap['dept']]) ? trim($row[$colMap['dept']]) : '';
            $yearVal = $colMap['year'] !== null && isset($row[$colMap['year']]) && is_numeric(trim($row[$colMap['year']])) ? (int) trim($row[$colMap['year']]) : $activeYearDefault;

            if (empty($circleCode) && empty($circleName)) {
                continue;
            }

            $key = ! empty($circleCode) ? 'CODE:'.$circleCode : 'NAME:'.strtolower($circleName).':'.$yearVal;

            if (! isset($circlesData[$key])) {
                $circlesData[$key] = [
                    'code' => $circleCode,
                    'name' => $circleName,
                    'year' => $yearVal,
                    'dept' => $deptVal,
                    'members' => [],
                ];
            }

            if (! empty($memberName) || ! empty($memberNik)) {
                $circlesData[$key]['members'][] = [
                    'name' => $memberName,
                    'nik' => $memberNik,
                    'role' => $memberRole,
                    'email' => $memberEmail,
                ];
            }
        }
        fclose($handle);

        if (empty($circlesData)) {
            return back()->with('error', 'Tidak ada data circle atau anggota yang ditemukan dalam file CSV.');
        }

        DB::beginTransaction();
        try {
            $updatedCircleCount = 0;
            $createdCircleCount = 0;
            $totalMembersCount = 0;

            foreach ($circlesData as $data) {
                $circle = null;
                if (! empty($data['code'])) {
                    $circle = Circle::where('circle_code', $data['code'])->first();
                }

                if (! $circle && ! empty($data['name'])) {
                    $circle = Circle::where('circle_name', $data['name'])
                        ->where('year', $data['year'])
                        ->first()
                        ?? Circle::where('circle_name', $data['name'])->first();
                }

                if (! $circle) {
                    if (! empty($data['name'])) {
                        $department = null;
                        if (! empty($data['dept'])) {
                            $department = Department::where('name', 'like', "%{$data['dept']}%")->first();
                        }
                        if (! $department) {
                            $department = Department::first();
                        }

                        $period = AssessmentPeriod::firstOrCreate(
                            ['year' => $data['year']],
                            [
                                'name' => "Konvensi Mutu & QCC {$data['year']}",
                                'theme' => "Continuous Improvement & Innovation {$data['year']}",
                                'status' => 'active',
                                'start_date' => "{$data['year']}-01-01",
                                'end_date' => "{$data['year']}-12-31",
                            ]
                        );

                        $codeVal = $data['code'];
                        if (empty($codeVal)) {
                            $count = Circle::where('year', $data['year'])->count();
                            $seq = $count + 1;
                            do {
                                $candidate = sprintf('QCC-%d-%03d', $data['year'], $seq);
                                if (! Circle::where('circle_code', $candidate)->exists()) {
                                    $codeVal = $candidate;
                                    break;
                                }
                                $seq++;
                            } while (true);
                        }

                        $circle = Circle::create([
                            'circle_code' => $codeVal,
                            'circle_name' => $data['name'],
                            'theme_title' => $data['name'],
                            'department_id' => $department->id,
                            'year' => $data['year'],
                            'assessment_period_id' => $period->id,
                            'circle_category_id' => CircleCategory::first()?->id,
                            'status' => 'submitted',
                        ]);
                        $createdCircleCount++;
                    } else {
                        continue;
                    }
                } else {
                    $updatedCircleCount++;
                }

                // Sinkronisasi Anggota Circle:
                // Hapus anggota yang ada pada circle ini, lalu masukkan anggota yang ada pada file
                $circle->members()->delete();

                foreach ($data['members'] as $idx => $m) {
                    $mRoleRaw = strtolower(trim($m['role']));
                    if (in_array($mRoleRaw, ['leader', 'ketua', 'lead', 'pimpinan', 'ketua tim'])) {
                        $role = 'leader';
                    } elseif (in_array($mRoleRaw, ['secretary', 'sekretaris', 'sekre', 'notulen'])) {
                        $role = 'secretary';
                    } elseif (in_array($mRoleRaw, ['facilitator', 'fasilitator'])) {
                        $role = 'facilitator';
                    } elseif (in_array($mRoleRaw, ['member', 'anggota', 'anggota tim'])) {
                        $role = 'member';
                    } else {
                        if ($idx === 0) {
                            $role = 'leader';
                        } elseif ($idx === 1) {
                            $role = 'secretary';
                        } else {
                            $role = 'member';
                        }
                    }

                    $mNik = trim($m['nik']);
                    if (empty($mNik)) {
                        $mNik = 'EMP-'.rand(1000, 9999);
                    }

                    $mName = trim($m['name']);
                    if (empty($mName)) {
                        $mName = 'Anggota '.$mNik;
                    }

                    CircleMember::create([
                        'circle_id' => $circle->id,
                        'name' => $mName,
                        'nik' => $mNik,
                        'role' => $role,
                        'email' => ! empty($m['email']) ? trim($m['email']) : null,
                        'department' => $circle->department?->name,
                    ]);

                    $totalMembersCount++;
                }
            }

            DB::commit();

            $summaryMessage = 'Proses import anggota berhasil! ';
            if ($createdCircleCount > 0) {
                $summaryMessage .= "{$createdCircleCount} circle baru ditambahkan. ";
            }
            $summaryMessage .= "{$updatedCircleCount} circle disinkronisasi dengan total {$totalMembersCount} data anggota tim diperbarui.";

            return redirect()->route('admin.circles.index')->with('success', $summaryMessage);
        } catch (\Throwable $e) {
            DB::rollBack();

            return back()->with('error', 'Terjadi kesalahan saat memproses data anggota: '.$e->getMessage());
        }
    }

    /**
     * Halaman manajemen juri dan penugasan
     */
    public function judgesIndex(): View
    {
        $judges = User::role('judge')->with(['department', 'judgeAssignments.period', 'judgeAssignments.category'])->get();
        $departments = Department::where('is_active', true)->orderBy('display_order', 'asc')->get();
        $periods = AssessmentPeriod::orderByDesc('year')->get();
        $categories = CircleCategory::where('is_active', true)->get();

        return view('admin.judges.index', compact('judges', 'departments', 'periods', 'categories'));
    }

    /**
     * Simpan pendaftaran juri baru
     */
    public function storeJudge(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'nik' => ['nullable', 'string', 'max:50'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'phone' => ['nullable', 'string', 'max:50'],
            'password' => ['nullable', 'string', 'min:6'],
        ]);

        $judge = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password'] ?? 'password'),
            'role' => 'judge',
            'roles' => ['judge'],
            'nik' => $validated['nik'] ?? null,
            'department_id' => $validated['department_id'] ?? null,
            'phone' => $validated['phone'] ?? null,
        ]);

        return back()->with('success', "Juri {$judge->name} berhasil ditambahkan!");
    }

    /**
     * Buat penugasan juri ke periode & kategori
     */
    public function assignJudge(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'judge_id' => ['required', 'exists:users,id'],
            'assessment_period_id' => ['required', 'exists:assessment_periods,id'],
            'circle_category_id' => ['nullable', 'exists:circle_categories,id'],
            'is_lead_judge' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        JudgeAssignment::create([
            'judge_id' => $validated['judge_id'],
            'assessment_period_id' => $validated['assessment_period_id'],
            'circle_category_id' => $validated['circle_category_id'] ?? null,
            'is_lead_judge' => (bool) ($validated['is_lead_judge'] ?? false),
            'notes' => $validated['notes'] ?? null,
        ]);

        return back()->with('success', 'Penugasan juri berhasil ditambahkan!');
    }

    /**
     * Hapus penugasan juri
     */
    public function destroyAssignment(JudgeAssignment $assignment): RedirectResponse
    {
        $assignment->delete();

        return back()->with('success', 'Penugasan juri telah dihapus.');
    }

    /**
     * Update data dewan juri
     */
    public function updateJudge(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email,'.$user->id],
            'nik' => ['nullable', 'string', 'max:50'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'phone' => ['nullable', 'string', 'max:50'],
            'password' => ['nullable', 'string', 'min:6'],
        ]);

        $data = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'nik' => $validated['nik'] ?? null,
            'department_id' => $validated['department_id'] ?? null,
            'phone' => $validated['phone'] ?? null,
        ];

        if (! empty($validated['password'])) {
            $data['password'] = Hash::make($validated['password']);
        }

        $user->update($data);

        return back()->with('success', "Data juri {$user->name} berhasil diperbarui!");
    }

    /**
     * Hapus dewan juri
     */
    public function destroyJudge(User $user): RedirectResponse
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        $name = $user->name;
        $user->judgeAssignments()->delete();
        $user->delete();

        return back()->with('success', "Juri {$name} berhasil dihapus!");
    }

    /**
     * Halaman kelola kategori & butir kriteria penilaian (versioned per tahun)
     */
    public function criteriaIndex(Request $request): View|RedirectResponse
    {
        $currentYear = (int) date('Y');
        $allYears = [$currentYear, $currentYear + 1, 2026];
        $criteriaYears = [];

        try {
            if (Schema::hasTable('criteria_categories') && Schema::hasColumn('criteria_categories', 'year')) {
                $criteriaYears = CriteriaCategory::distinct()->pluck('year')->filter()->map(fn ($y) => (int) $y)->toArray();
            }
            $periodYears = Schema::hasTable('assessment_periods')
                ? AssessmentPeriod::distinct()->pluck('year')->filter()->map(fn ($y) => (int) $y)->toArray()
                : [];
            $circleYears = Schema::hasTable('circles')
                ? Circle::distinct()->pluck('year')->filter()->map(fn ($y) => (int) $y)->toArray()
                : [];
            $allYears = array_values(array_filter(array_unique(array_merge($criteriaYears, $periodYears, $circleYears, $allYears))));
            rsort($allYears);
        } catch (\Throwable $e) {
            // Ignore during edge cases
        }

        // Jika request tidak memiliki parameter ?year=..., default selalu tahun sekarang
        if (! $request->filled('year')) {
            session(['active_year' => $currentYear]);

            return redirect()->route('admin.criteria.index', ['year' => $currentYear]);
        }

        $selectedYear = (int) $request->query('year');

        // Sinkronkan active_year di session agar konsisten dengan halaman kriteria yang dibuka
        if (session('active_year') !== $selectedYear) {
            session(['active_year' => $selectedYear]);
        }

        if (! in_array($selectedYear, $allYears)) {
            array_unshift($allYears, $selectedYear);
            rsort($allYears);
        }

        $categories = CriteriaCategory::getOrderedForYear($selectedYear, false, null);

        $totalWeight = $categories->sum('weight_percentage');
        $totalCriteria = $categories->sum(fn ($cat) => $cat->criteria->count());
        $totalActiveCriteria = $categories->sum(fn ($cat) => $cat->criteria->where('is_active', true)->count());
        $totalInactiveCriteria = $totalCriteria - $totalActiveCriteria;

        $filterCategoryId = $request->filled('category_id') ? (int) $request->query('category_id') : null;
        $filterStatus = in_array($request->query('status'), ['all', 'active', 'inactive'], true)
            ? $request->query('status')
            : 'all';
        $filterSearch = trim((string) $request->query('search', ''));

        $displayCategories = $categories
            ->when($filterCategoryId, fn ($col) => $col->where('id', $filterCategoryId))
            ->map(function ($cat) use ($filterStatus, $filterSearch) {
                $filtered = $cat->criteria->filter(function ($crit) use ($filterStatus, $filterSearch) {
                    if ($filterStatus === 'active' && ! $crit->is_active) {
                        return false;
                    }
                    if ($filterStatus === 'inactive' && $crit->is_active) {
                        return false;
                    }
                    if ($filterSearch !== '') {
                        $haystack = strtolower(($crit->code ?? '').' '.($crit->title ?? '').' '.($crit->criterion_category ?? '').' '.($crit->guidelines ?? ''));

                        return str_contains($haystack, strtolower($filterSearch));
                    }

                    return true;
                })->values();

                return [
                    'category' => $cat,
                    'criteria' => $filtered,
                    'all_count' => $cat->criteria->count(),
                    'active_count' => $cat->criteria->where('is_active', true)->count(),
                    'inactive_count' => $cat->criteria->where('is_active', false)->count(),
                ];
            })
            ->values();

        // Tahun-tahun yang memiliki kriteria (untuk dropdown sumber salin kriteria)
        $yearsWithCriteria = CriteriaCategory::distinct()->pluck('year')->filter()->map(fn ($y) => (int) $y)->toArray();
        if (empty($yearsWithCriteria)) {
            $yearsWithCriteria = [2026];
        }
        rsort($yearsWithCriteria);

        return view('admin.criteria.index', compact(
            'categories',
            'displayCategories',
            'totalWeight',
            'totalCriteria',
            'totalActiveCriteria',
            'totalInactiveCriteria',
            'filterCategoryId',
            'filterStatus',
            'filterSearch',
            'selectedYear',
            'allYears',
            'yearsWithCriteria'
        ));
    }

    /**
     * Simpan kategori kriteria baru (terikat pada tahun yang dipilih)
     */
    public function storeCategory(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'year' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:150'],
            'stage' => ['required', 'string', 'max:50'],
            'weight_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'display_order' => ['nullable', 'integer'],
            'description' => ['nullable', 'string'],
        ]);

        if (empty($validated['year'])) {
            $validated['year'] = (int) $request->input('year', session('active_year', 2026));
        }

        $category = CriteriaCategory::create($validated);

        return redirect()->route('admin.criteria.index', ['year' => $category->year])
            ->with('success', "Kategori {$validated['name']} berhasil ditambahkan untuk tahun {$category->year}!");
    }

    /**
     * Simpan butir kriteria baru (Kode otomatis jika kosong, bobot proporsional jika blank)
     */
    public function storeCriterion(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'criteria_category_id' => ['required', 'exists:criteria_categories,id'],
            'code' => ['nullable', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:255'],
            'criterion_category' => ['nullable', 'string', 'max:150'],
            'guidelines' => ['nullable', 'string'],
            'weight' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'min_score' => ['nullable', 'numeric', 'min:0'],
            'max_score' => ['nullable', 'numeric', 'min:0'],
            'display_order' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['criterion_category'] = isset($validated['criterion_category']) && trim($validated['criterion_category']) !== ''
            ? trim($validated['criterion_category'])
            : null;

        $category = CriteriaCategory::findOrFail($validated['criteria_category_id']);

        // Generate kode otomatis jika kosong
        if (empty($validated['code'])) {
            $cleanName = trim(preg_replace('/^[0-9\.\s]+/', '', $category->name));
            $words = preg_split('/\s+/', $cleanName);
            $prefix = '';
            if (count($words) >= 2) {
                $prefix = strtoupper(substr($words[0], 0, 1).substr($words[1], 0, 1));
            } else {
                $prefix = strtoupper(substr($words[0] ?? 'K', 0, 2));
            }

            $count = AssessmentCriterion::where('criteria_category_id', $category->id)->count() + 1;
            $validated['code'] = sprintf('%s%02d', $prefix, $count);
        } else {
            $validated['code'] = strtoupper($validated['code']);
        }

        // Bobot: jika dikosongkan simpan null (menandakan proporsional otomatis)
        if ($request->input('weight') === '' || $request->input('weight') === null) {
            $validated['weight'] = null;
        }

        // Urutan tampil: jika dikosongkan otomatis ditempatkan di urutan terakhir kategori
        if (empty($validated['display_order'])) {
            $maxOrder = (int) AssessmentCriterion::where('criteria_category_id', $category->id)->max('display_order');
            $validated['display_order'] = $maxOrder + 1;
        }

        $validated['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : true;

        AssessmentCriterion::create($validated);

        app(QccAssessmentController::class)->recalculateForYear((int) ($category->year ?? 2026));

        return redirect()->route('admin.criteria.index', ['year' => $category->year])
            ->with('success', "Butir kriteria [{$validated['code']}] {$validated['title']} berhasil ditambahkan!");
    }

    /**
     * Salin seluruh tahap & butir kriteria dari tahun sumber ke tahun target
     */
    public function copyCriteria(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'from_year' => ['required', 'integer'],
            'to_year' => ['required', 'integer', 'different:from_year'],
            'overwrite' => ['nullable', 'boolean'],
        ]);

        $fromYear = (int) $validated['from_year'];
        $toYear = (int) $validated['to_year'];
        $overwrite = $request->boolean('overwrite');

        $sourceCategories = CriteriaCategory::getOrderedForYear($fromYear, false, null);

        if ($sourceCategories->isEmpty()) {
            return back()->with('error', "Tidak ada tahap & kriteria di tahun sumber ({$fromYear}) untuk disalin.");
        }

        $existingTargetCount = CriteriaCategory::where('year', $toYear)->count();
        if ($existingTargetCount > 0 && ! $overwrite) {
            return back()->with('error', "Tahun {$toYear} sudah memiliki {$existingTargetCount} tahap kriteria. Centang opsi 'Timpa kriteria yang sudah ada' jika ingin mengganti.");
        }

        try {
            DB::transaction(function () use ($toYear, $sourceCategories, $overwrite) {
                if ($overwrite) {
                    $targetCatIds = CriteriaCategory::where('year', $toYear)->pluck('id');
                    $targetCritIds = AssessmentCriterion::whereIn('criteria_category_id', $targetCatIds)->pluck('id');
                    $hasAssessments = AssessmentScore::whereIn('assessment_criterion_id', $targetCritIds)->exists();

                    if ($hasAssessments) {
                        throw new \Exception("Kriteria tahun {$toYear} tidak dapat ditimpa karena sudah terdapat penilaian juri yang menggunakannya.");
                    }

                    CriteriaCategory::where('year', $toYear)->delete();
                }

                foreach ($sourceCategories as $srcCat) {
                    $newCat = CriteriaCategory::create([
                        'year' => $toYear,
                        'name' => $srcCat->name,
                        'stage' => $srcCat->stage,
                        'weight_percentage' => $srcCat->weight_percentage,
                        'min_passing_score' => $srcCat->min_passing_score,
                        'passing_type' => $srcCat->passing_type ?? 'score',
                        'passing_top_n' => $srcCat->passing_top_n,
                        'display_order' => $srcCat->display_order,
                        'description' => $srcCat->description,
                    ]);

                    foreach ($srcCat->criteria as $srcCrit) {
                        AssessmentCriterion::create([
                            'criteria_category_id' => $newCat->id,
                            'code' => $srcCrit->code,
                            'title' => $srcCrit->title,
                            'criterion_category' => $srcCrit->criterion_category,
                            'guidelines' => $srcCrit->guidelines,
                            'min_score' => $srcCrit->min_score,
                            'max_score' => $srcCrit->max_score,
                            'weight' => $srcCrit->weight,
                            'display_order' => $srcCrit->display_order,
                            'is_active' => $srcCrit->is_active,
                        ]);
                    }
                }
            });
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal menyalin kriteria: '.$e->getMessage());
        }

        return redirect()->route('admin.criteria.index', ['year' => $toYear])
            ->with('success', "Berhasil menyalin {$sourceCategories->count()} tahap beserta seluruh butir kriteria dari tahun {$fromYear} ke tahun {$toYear}!");
    }

    /**
     * Update kategori / tahap yang sudah ada
     */
    public function updateCategory(Request $request, CriteriaCategory $category): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'stage' => ['required', 'string', 'max:50'],
            'weight_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'description' => ['nullable', 'string'],
        ]);

        $category->update($validated);

        return redirect()->route('admin.criteria.index', ['year' => $category->year])
            ->with('success', "Tahap {$category->name} berhasil diperbarui!");
    }

    /**
     * Hapus kategori / tahap beserta kriteria di dalamnya
     */
    public function destroyCategory(CriteriaCategory $category): RedirectResponse
    {
        $year = $category->year ?? 2026;
        $name = $category->name;
        $category->delete();

        return redirect()->route('admin.criteria.index', ['year' => $year])
            ->with('success', "Tahap '{$name}' beserta seluruh kriteria di dalamnya telah dihapus.");
    }

    /**
     * Update butir kriteria yang sudah ada
     */
    public function updateCriterion(Request $request, AssessmentCriterion $criterion): RedirectResponse
    {
        $validated = $request->validate([
            'criteria_category_id' => ['required', 'exists:criteria_categories,id'],
            'code' => ['nullable', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:255'],
            'criterion_category' => ['nullable', 'string', 'max:150'],
            'guidelines' => ['nullable', 'string'],
            'weight' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['criterion_category'] = isset($validated['criterion_category']) && trim($validated['criterion_category']) !== ''
            ? trim($validated['criterion_category'])
            : null;

        if (empty($validated['code'])) {
            $validated['code'] = $criterion->code;
        } else {
            $validated['code'] = strtoupper($validated['code']);
        }

        // Bobot: jika dikosongkan simpan null (proporsional otomatis)
        if ($request->input('weight') === '' || $request->input('weight') === null) {
            $validated['weight'] = null;
        }

        if ($request->has('is_active')) {
            $validated['is_active'] = $request->boolean('is_active');
        }

        $oldYear = (int) ($criterion->category?->year ?? 2026);

        $criterion->update($validated);
        $needsRecalculation = $criterion->wasChanged(['criteria_category_id', 'weight', 'is_active']);

        if ($criterion->wasChanged('criteria_category_id')) {
            $criterion->load('category');
        }
        $year = (int) ($criterion->category?->year ?? $oldYear);

        if ($needsRecalculation) {
            $assessmentController = app(QccAssessmentController::class);
            $assessmentController->recalculateForYear($year);
            if ($year !== $oldYear) {
                $assessmentController->recalculateForYear($oldYear);
            }
        }

        return redirect()->route('admin.criteria.index', ['year' => $year])
            ->with('success', "Butir kriteria [{$criterion->code}] {$criterion->title} berhasil diperbarui!");
    }

    /**
     * Aktifkan atau nonaktifkan butir kriteria (enable / disable) serta hitung ulang bobot & skor
     */
    public function toggleCriterionStatus(AssessmentCriterion $criterion): RedirectResponse
    {
        $criterion->is_active = ! $criterion->is_active;
        $criterion->save();

        $year = (int) ($criterion->category?->year ?? 2026);
        app(QccAssessmentController::class)->recalculateForYear($year);

        $statusLabel = $criterion->is_active ? 'diaktifkan (Enable)' : 'dinonaktifkan (Disable)';

        return back()->with('success', "Butir kriteria [{$criterion->code}] {$criterion->title} berhasil {$statusLabel}. Bobot & skor terkait telah diperbarui.");
    }

    /**
     * Hapus butir kriteria
     */
    public function destroyCriterion(AssessmentCriterion $criterion): RedirectResponse
    {
        $year = (int) ($criterion->category?->year ?? 2026);
        $code = $criterion->code;
        $criterion->delete();

        app(QccAssessmentController::class)->recalculateForYear($year);

        return redirect()->route('admin.criteria.index', ['year' => $year])
            ->with('success', "Kriteria {$code} berhasil dihapus.");
    }

    /**
     * Halaman Manajemen Pengguna (User Management)
     */
    public function usersIndex(Request $request): View
    {
        $query = User::with(['department']);

        if ($request->filled('role')) {
            $query->role($request->role);
        }

        if ($request->filled('department_id')) {
            $query->where('department_id', $request->department_id);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('nik', 'like', "%{$search}%");
            });
        }

        $users = $query->orderBy('name', 'asc')->get();
        $departments = Department::where('is_active', true)->orderBy('display_order', 'asc')->get();

        $stats = [
            'total_users' => User::count(),
            'total_admins' => User::role('admin')->count(),
            'total_judges' => User::role('judge')->count(),
            'total_facilitators' => User::role('facilitator')->count(),
            'total_leaders' => User::role('circle_leader')->count(),
        ];

        return view('admin.users.index', compact('users', 'departments', 'stats'));
    }

    /**
     * Simpan pengguna baru
     */
    public function storeUser(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'nik' => ['nullable', 'string', 'max:50'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string', 'in:admin,judge,facilitator,circle_leader,member'],
            'role' => ['nullable', 'string'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'phone' => ['nullable', 'string', 'max:50'],
            'password' => ['required', 'string', 'min:6'],
        ]);

        $roles = $validated['roles'] ?? [];
        if (empty($roles) && ! empty($validated['role'])) {
            $roles = [$validated['role']];
        }
        if (empty($roles)) {
            $roles = ['member'];
        }

        $roles = array_values(array_unique($roles));
        $primaryRole = in_array('admin', $roles, true) ? 'admin'
            : (in_array('judge', $roles, true) ? 'judge'
            : (in_array('facilitator', $roles, true) ? 'facilitator'
            : (in_array('circle_leader', $roles, true) ? 'leader' : $roles[0])));

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'nik' => $validated['nik'] ?? null,
            'role' => $primaryRole,
            'roles' => $roles,
            'department_id' => $validated['department_id'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'password' => Hash::make($validated['password']),
        ]);

        return back()->with('success', "Pengguna [{$user->name}] berhasil ditambahkan!");
    }

    /**
     * Perbarui data pengguna
     */
    public function updateUser(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email,'.$user->id],
            'nik' => ['nullable', 'string', 'max:50'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string', 'in:admin,judge,facilitator,circle_leader,member'],
            'role' => ['nullable', 'string'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'phone' => ['nullable', 'string', 'max:50'],
            'password' => ['nullable', 'string', 'min:6'],
        ]);

        $roles = $validated['roles'] ?? [];
        if (empty($roles) && ! empty($validated['role'])) {
            $roles = [$validated['role']];
        }
        if (empty($roles)) {
            $roles = $user->roles ?: ['member'];
        }

        $roles = array_values(array_unique($roles));
        $primaryRole = in_array('admin', $roles, true) ? 'admin'
            : (in_array('judge', $roles, true) ? 'judge'
            : (in_array('facilitator', $roles, true) ? 'facilitator'
            : (in_array('circle_leader', $roles, true) ? 'leader' : $roles[0])));

        $updateData = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'nik' => $validated['nik'] ?? null,
            'role' => $primaryRole,
            'roles' => $roles,
            'department_id' => $validated['department_id'] ?? null,
            'phone' => $validated['phone'] ?? null,
        ];

        if (! empty($validated['password'])) {
            $updateData['password'] = Hash::make($validated['password']);
        }

        $user->update($updateData);

        return back()->with('success', "Data pengguna [{$user->name}] berhasil diperbarui!");
    }

    /**
     * Hapus akun pengguna
     */
    public function destroyUser(User $user): RedirectResponse
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri yang sedang aktif digunakan!');
        }

        $name = $user->name;
        $user->delete();

        return back()->with('success', "Akun pengguna [{$name}] telah berhasil dihapus.");
    }

    /**
     * Halaman pengaturan konfigurasi sistem (Batas Deviasi Maksimum & Batas Lolos Per Tahap)
     */
    public function settingsIndex(Request $request): View
    {
        $maxDeviation = (float) AppSetting::getValue('max_deviation_percentage', 15.0);
        $sequentialStageAssessment = AppSetting::getValue('sequential_stage_assessment', '1') === '1';

        $currentYear = (int) date('Y');
        $rawYear = $request->query('year', session('active_year', $currentYear));
        $selectedYear = is_numeric($rawYear) ? (int) $rawYear : $currentYear;

        $availableSettingYears = CriteriaCategory::distinct()->pluck('year')->filter()->map(fn ($y) => (int) $y)->toArray();
        if (! in_array($selectedYear, $availableSettingYears, true)) {
            $availableSettingYears[] = $selectedYear;
        }
        rsort($availableSettingYears);

        $stages = CriteriaCategory::where('year', $selectedYear)
            ->orderBy('display_order', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        return view('admin.settings.index', compact(
            'maxDeviation',
            'sequentialStageAssessment',
            'stages',
            'selectedYear',
            'availableSettingYears'
        ));
    }

    /**
     * Simpan pembaruan pengaturan sistem
     */
    public function settingsUpdate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'max_deviation_percentage' => 'required|numeric|min:1|max:100',
            'sequential_stage_assessment' => 'nullable|boolean',
            'stage_passing_types' => 'nullable|array',
            'stage_passing_types.*' => 'nullable|in:score,top_n',
            'stage_min_passing_scores' => 'nullable|array',
            'stage_min_passing_scores.*' => 'nullable|numeric|min:0|max:100',
            'stage_passing_top_n' => 'nullable|array',
            'stage_passing_top_n.*' => 'nullable|integer|min:1|max:999',
        ], [
            'max_deviation_percentage.required' => 'Nilai batas deviasi maksimum wajib diisi.',
            'max_deviation_percentage.numeric' => 'Nilai batas deviasi harus berupa angka numerik.',
            'max_deviation_percentage.min' => 'Batas deviasi minimal adalah 1%.',
            'max_deviation_percentage.max' => 'Batas deviasi maksimal adalah 100%.',
            'stage_min_passing_scores.*.numeric' => 'Batas nilai lolos tahap harus berupa angka.',
            'stage_min_passing_scores.*.min' => 'Batas nilai lolos minimal adalah 0.',
            'stage_min_passing_scores.*.max' => 'Batas nilai lolos maksimal adalah 100.',
            'stage_passing_top_n.*.integer' => 'Kuota Top N harus berupa bilangan bulat.',
            'stage_passing_top_n.*.min' => 'Kuota Top N minimal adalah 1 circle.',
            'stage_passing_top_n.*.max' => 'Kuota Top N maksimal adalah 999 circle.',
        ]);

        $passingTypeInputs = $request->input('stage_passing_types', []);
        $passingInputs = $request->input('stage_min_passing_scores', []);
        $passingTopNInputs = $request->input('stage_passing_top_n', []);

        $categoryIds = collect(array_merge(
            array_keys(is_array($passingTypeInputs) ? $passingTypeInputs : []),
            array_keys(is_array($passingInputs) ? $passingInputs : []),
            array_keys(is_array($passingTopNInputs) ? $passingTopNInputs : [])
        ))->map(fn ($id) => (int) $id)->unique()->filter()->values();

        $categories = CriteriaCategory::whereIn('id', $categoryIds)->get();

        foreach ($categories as $category) {
            $mode = ($passingTypeInputs[$category->id] ?? 'score') === 'top_n' ? 'top_n' : 'score';
            if ($mode === 'top_n') {
                $topN = $passingTopNInputs[$category->id] ?? null;
                if ($topN === null || $topN === '' || (int) $topN < 1) {
                    return back()
                        ->withInput()
                        ->withErrors([
                            "stage_passing_top_n.{$category->id}" => "Tahap {$category->name}: masukkan jumlah circle lolos (minimal 1) untuk metode Nilai Tertinggi (Top N).",
                        ]);
                }
            }
        }

        $newVal = round((float) $validated['max_deviation_percentage'], 2);

        AppSetting::setValue(
            'max_deviation_percentage',
            (string) $newVal,
            'Batas toleransi maksimum deviasi nilai dewan juri per tahap (persen)'
        );

        AppSetting::setValue(
            'sequential_stage_assessment',
            $request->boolean('sequential_stage_assessment') ? '1' : '0',
            'Aktifkan penilaian bertahap (tahap berikutnya terbuka setelah tahap sebelumnya dinilai dan lolos)'
        );

        foreach ($categories as $category) {
            $mode = ($passingTypeInputs[$category->id] ?? 'score') === 'top_n' ? 'top_n' : 'score';
            $category->passing_type = $mode;

            if ($mode === 'top_n') {
                $category->passing_top_n = (int) $passingTopNInputs[$category->id];
            } else {
                $minVal = $passingInputs[$category->id] ?? null;
                $category->min_passing_score = ($minVal !== null && $minVal !== '')
                    ? round((float) $minVal, 2)
                    : null;
            }
            $category->save();
        }

        return back()->with('success', "Pengaturan berhasil disimpan! Batas deviasi {$newVal}% dan aturan kelolosan tahapan telah diperbarui.");
    }
}
