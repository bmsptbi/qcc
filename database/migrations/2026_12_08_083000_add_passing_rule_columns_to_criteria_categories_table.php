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
        if (Schema::hasTable('criteria_categories')) {
            $cols = array_values(array_filter([
                Schema::hasColumn('criteria_categories', 'passing_top_n') ? 'passing_top_n' : null,
                Schema::hasColumn('criteria_categories', 'passing_type') ? 'passing_type' : null,
            ]));

            if (! empty($cols)) {
                Schema::table('criteria_categories', function (Blueprint $table) use ($cols) {
                    $table->dropColumn($cols);
                });
            }
        }
    }
};
