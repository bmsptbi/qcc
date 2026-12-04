<?php

use App\Models\CriteriaCategory;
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
        CriteriaCategory::ensurePassingScoreColumn();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('criteria_categories') && Schema::hasColumn('criteria_categories', 'min_passing_score')) {
            Schema::table('criteria_categories', function (Blueprint $table) {
                $table->dropColumn('min_passing_score');
            });
        }
    }
};
