<?php

namespace App\Models;

use Database\Factories\CriteriaCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

#[Fillable(['year', 'name', 'stage', 'weight_percentage', 'min_passing_score', 'passing_type', 'passing_top_n', 'display_order', 'description'])]
class CriteriaCategory extends Model
{
    /** @use HasFactory<CriteriaCategoryFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (CriteriaCategory $category) {
            if (empty($category->year)) {
                $category->year = 2026;
            }
            if (empty($category->passing_type)) {
                $category->passing_type = 'score';
            }
        });
    }

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'weight_percentage' => 'decimal:2',
            'min_passing_score' => 'decimal:2',
            'passing_top_n' => 'integer',
            'display_order' => 'integer',
        ];
    }

    /**
     * Pastikan kolom pengaturan kelulusan tahap tersedia secara idempoten.
     */
    public static function ensurePassingScoreColumn(): void
    {
        if (! Schema::hasTable('criteria_categories')) {
            return;
        }

        if (! Schema::hasColumn('criteria_categories', 'min_passing_score')) {
            Schema::table('criteria_categories', function (Blueprint $table) {
                $table->decimal('min_passing_score', 5, 2)->nullable()->after('weight_percentage');
            });
        }

        if (! Schema::hasColumn('criteria_categories', 'passing_type')) {
            Schema::table('criteria_categories', function (Blueprint $table) {
                $table->string('passing_type', 20)->default('score')->after('min_passing_score');
            });
        }

        if (! Schema::hasColumn('criteria_categories', 'passing_top_n')) {
            Schema::table('criteria_categories', function (Blueprint $table) {
                $table->unsignedInteger('passing_top_n')->nullable()->after('passing_type');
            });
        }
    }

    public function usesTopNPassing(): bool
    {
        return $this->passing_type === 'top_n'
            && $this->passing_top_n !== null
            && (int) $this->passing_top_n > 0;
    }

    public function usesScorePassing(): bool
    {
        return $this->passing_type !== 'top_n'
            && $this->min_passing_score !== null
            && (float) $this->min_passing_score > 0;
    }

    public function hasPassingRule(): bool
    {
        return $this->usesTopNPassing() || $this->usesScorePassing();
    }

    public function passingRuleLabel(): string
    {
        if ($this->usesTopNPassing()) {
            return 'Top '.(int) $this->passing_top_n.' Tertinggi';
        }

        if ($this->usesScorePassing()) {
            return 'Min. '.rtrim(rtrim(number_format((float) $this->min_passing_score, 2), '0'), '.');
        }

        return 'Tanpa Batas';
    }

    public function criteria(): HasMany
    {
        return $this->hasMany(AssessmentCriterion::class)
            ->orderBy('code', 'asc')
            ->orderBy('display_order', 'asc')
            ->orderBy('id', 'asc');
    }

    /**
     * Ambil daftar kategori beserta butir kriterianya yang diurutkan alami berdasarkan kode.
     *
     * @return Collection<int, CriteriaCategory>
     */
    public static function getOrderedForYear(int $year, bool $activeOnly = true, ?int $fallbackYear = 2026): Collection
    {
        $query = function (int $targetYear) use ($activeOnly): Collection {
            return static::where('year', $targetYear)
                ->with(['criteria' => function ($q) use ($activeOnly) {
                    if ($activeOnly) {
                        $q->where('is_active', true);
                    }
                    $q->orderBy('code', 'asc')
                        ->orderBy('display_order', 'asc')
                        ->orderBy('id', 'asc');
                }])
                ->orderBy('display_order', 'asc')
                ->orderBy('id', 'asc')
                ->get();
        };

        $categories = $query($year);
        if ($categories->isEmpty() && $fallbackYear !== null && $fallbackYear !== $year) {
            $categories = $query($fallbackYear);
        }

        return static::sortCriteriaNaturally($categories);
    }

    /**
     * Urutkan koleksi butir kriteria pada tiap kategori berdasarkan kode secara natural (PL01, PL02, ..., PL26, PL27).
     *
     * @param  Collection<int, CriteriaCategory>  $categories
     * @return Collection<int, CriteriaCategory>
     */
    public static function sortCriteriaNaturally(Collection $categories): Collection
    {
        foreach ($categories as $cat) {
            $sorted = $cat->criteria
                ->sortBy(fn ($crit) => ($crit->code ?? '').'|'.str_pad((string) ($crit->display_order ?? 0), 6, '0', STR_PAD_LEFT).'|'.str_pad((string) $crit->id, 8, '0', STR_PAD_LEFT), SORT_NATURAL | SORT_FLAG_CASE)
                ->values();

            foreach ($sorted as $crit) {
                $crit->setRelation('category', $cat);
            }

            $cat->setRelation('criteria', $sorted);
        }

        return $categories;
    }

    public function stageFeedbacks(): HasMany
    {
        return $this->hasMany(AssessmentStageFeedback::class);
    }

    /**
     * Hitung bobot proporsional untuk butir aktif yang bobotnya dikosongkan (blank / null)
     * Bobot ini adalah bobot terhadap parent (kategori/tahap) dengan basis 100%
     */
    public function getProportionalWeightForNulls(): float
    {
        $criteria = $this->criteria->where('is_active', true);
        if ($criteria->isEmpty()) {
            return 0.0;
        }

        $explicitSum = $criteria->whereNotNull('weight')->sum(fn ($c) => (float) $c->weight);
        $nullCount = $criteria->whereNull('weight')->count();

        if ($nullCount === 0) {
            return 0.0;
        }

        $remainingWeight = max(0, 100.0 - $explicitSum);

        return round($remainingWeight / $nullCount, 2);
    }
}
