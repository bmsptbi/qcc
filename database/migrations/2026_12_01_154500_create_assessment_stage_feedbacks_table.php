<?php

use App\Models\AssessmentStageFeedback;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        AssessmentStageFeedback::ensureTableAndMigrateLegacyFeedback();
        AssessmentStageFeedback::migrateLegacyStageOneFeedback();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('assessment_stage_feedbacks');
    }
};
