<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

#[Fillable([
    'assessment_id',
    'criteria_category_id',
    'feedback_strengths',
    'feedback_improvements',
])]
class AssessmentStageFeedback extends Model
{
    use HasFactory;

    protected $table = 'assessment_stage_feedbacks';

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CriteriaCategory::class, 'criteria_category_id');
    }

    /**
     * Pastikan tabel assessment_stage_feedbacks tersedia dan migrasikan catatan legacy ke Tahap 1 secara idempoten.
     */
    public static function ensureTableAndMigrateLegacyFeedback(): void
    {
        if (! Schema::hasTable('assessments') || ! Schema::hasTable('criteria_categories')) {
            return;
        }

        if (! Schema::hasTable('assessment_stage_feedbacks')) {
            Schema::create('assessment_stage_feedbacks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('assessment_id')->constrained('assessments')->cascadeOnDelete();
                $table->foreignId('criteria_category_id')->constrained('criteria_categories')->cascadeOnDelete();
                $table->text('feedback_strengths')->nullable();
                $table->text('feedback_improvements')->nullable();
                $table->timestamps();

                $table->unique(['assessment_id', 'criteria_category_id'], 'assessment_stage_feedback_unique');
            });

            self::migrateLegacyStageOneFeedback();
        }
    }

    /**
     * Migrasikan catatan & saran evaluator yang tersimpan di tabel assessments ke Tahap 1 masing-masing circle.
     */
    public static function migrateLegacyStageOneFeedback(): void
    {
        if (! Schema::hasTable('assessment_stage_feedbacks') || ! Schema::hasTable('assessments') || ! Schema::hasTable('criteria_categories')) {
            return;
        }

        $existingAssessments = DB::table('assessments')
            ->leftJoin('circles', 'assessments.circle_id', '=', 'circles.id')
            ->select(
                'assessments.id',
                'assessments.feedback_strengths',
                'assessments.feedback_improvements',
                'assessments.created_at',
                'assessments.updated_at',
                'circles.year as circle_year'
            )
            ->get();

        $stageOneByYear = [];

        foreach ($existingAssessments as $ass) {
            $hasStrengths = trim((string) ($ass->feedback_strengths ?? '')) !== '';
            $hasImprovements = trim((string) ($ass->feedback_improvements ?? '')) !== '';

            if (! $hasStrengths && ! $hasImprovements) {
                continue;
            }

            $year = (int) ($ass->circle_year ?? 2026);
            if (! array_key_exists($year, $stageOneByYear)) {
                $stageOne = DB::table('criteria_categories')
                    ->where('year', $year)
                    ->orderBy('display_order', 'asc')
                    ->orderBy('id', 'asc')
                    ->first();

                if (! $stageOne) {
                    $stageOne = DB::table('criteria_categories')
                        ->where('year', 2026)
                        ->orderBy('display_order', 'asc')
                        ->orderBy('id', 'asc')
                        ->first();
                }

                if (! $stageOne) {
                    $stageOne = DB::table('criteria_categories')
                        ->orderBy('display_order', 'asc')
                        ->orderBy('id', 'asc')
                        ->first();
                }

                $stageOneByYear[$year] = $stageOne?->id;
            }

            $stageOneId = $stageOneByYear[$year];
            if (! $stageOneId) {
                continue;
            }

            $alreadyExists = DB::table('assessment_stage_feedbacks')
                ->where('assessment_id', $ass->id)
                ->where('criteria_category_id', $stageOneId)
                ->exists();

            if (! $alreadyExists) {
                DB::table('assessment_stage_feedbacks')->insert([
                    'assessment_id' => $ass->id,
                    'criteria_category_id' => $stageOneId,
                    'feedback_strengths' => $hasStrengths ? $ass->feedback_strengths : null,
                    'feedback_improvements' => $hasImprovements ? $ass->feedback_improvements : null,
                    'created_at' => $ass->created_at ?? now(),
                    'updated_at' => $ass->updated_at ?? now(),
                ]);
            }
        }
    }
}
