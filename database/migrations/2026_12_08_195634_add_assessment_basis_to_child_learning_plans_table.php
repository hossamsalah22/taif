<?php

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
        Schema::table('child_learning_plans', function (Blueprint $table) {
            $table->foreignId('assessment_submission_id')->nullable()->after('learning_plan_id')
                ->constrained('assessment_submissions')->nullOnDelete();
            $table->text('plan_rationale')->nullable()->after('assessment_submission_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('child_learning_plans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assessment_submission_id');
            $table->dropColumn('plan_rationale');
        });
    }
};
