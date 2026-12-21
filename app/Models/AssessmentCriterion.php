<?php

namespace App\Models;

use Database\Factories\AssessmentCriterionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

#[Fillable([
    'criteria_category_id',
    'code',
    'title',
    'criterion_category',
    'guidelines',
    'min_score',
    'max_score',
    'weight',
    'display_order',
    'is_active',
])]
class AssessmentCriterion extends Model
{
    /** @use HasFactory<AssessmentCriterionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'min_score' => 'decimal:2',
            'max_score' => 'decimal:2',
            'weight' => 'decimal:2',
            'display_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public static function ensureCriterionCategoryColumn(): void
    {
        if (Schema::hasTable('assessment_criteria') && ! Schema::hasColumn('assessment_criteria', 'criterion_category')) {
            Schema::table('assessment_criteria', function (Blueprint $table) {
                $table->string('criterion_category', 150)->nullable()->after('title');
            });
        }
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CriteriaCategory::class, 'criteria_category_id');
    }

    public function scores(): HasMany
    {
        return $this->hasMany(AssessmentScore::class);
    }

    /**
     * Dapatkan bobot efektif kriteria terhadap parent-nya (berbasis 100% per kategori/tahap).
     * Kriteria yang nonaktif memiliki bobot efektif 0.
     * Jika seluruh kriteria aktif memakai bobot manual dan totalnya tidak 100%, dinormalisasi proporsional.
     */
    public function getEffectiveWeightAttribute(): float
    {
        if (! $this->is_active) {
            return 0.0;
        }

        if ($this->weight !== null && (float) $this->weight > 0) {
            if ($this->category) {
                $activeCriteria = $this->category->criteria->where('is_active', true);
                $nullCount = $activeCriteria->whereNull('weight')->count();
                $explicitSum = $activeCriteria->whereNotNull('weight')->sum(fn ($c) => (float) $c->weight);

                if ($nullCount === 0 && $explicitSum > 0 && abs($explicitSum - 100.0) > 0.001) {
                    return round(((float) $this->weight / $explicitSum) * 100, 2);
                }
            }

            return (float) $this->weight;
        }

        if ($this->category) {
            return $this->category->getProportionalWeightForNulls();
        }

        return 1.0;
    }

    /**
     * Dapatkan bobot efektif kriteria secara keseluruhan (global) terhadap total nilai akhir 100%
     */
    public function getEffectiveGlobalWeightAttribute(): float
    {
        $categoryWeight = $this->category ? (float) $this->category->weight_percentage : 100.0;

        return round(($this->effective_weight * $categoryWeight) / 100, 2);
    }
}
