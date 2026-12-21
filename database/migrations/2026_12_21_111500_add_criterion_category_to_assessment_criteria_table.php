<?php

use App\Models\AssessmentCriterion;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        AssessmentCriterion::ensureCriterionCategoryColumn();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('assessment_criteria') && Schema::hasColumn('assessment_criteria', 'criterion_category')) {
            Schema::table('assessment_criteria', function (Blueprint $table) {
                $table->dropColumn('criterion_category');
            });
        }
    }
};
