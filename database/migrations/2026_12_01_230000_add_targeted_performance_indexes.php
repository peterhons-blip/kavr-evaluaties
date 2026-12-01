<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->index(['school_id', 'is_active', 'deleted_at'], 'students_school_active_deleted_idx');
        });
        Schema::table('learning_goals', function (Blueprint $table) {
            $table->index(['school_id', 'grade_code', 'core_competency_id'], 'goals_school_grade_comp_idx');
        });
        Schema::table('education_subjects', function (Blueprint $table) {
            $table->index(['school_id', 'education_domain_id'], 'subjects_school_domain_idx');
        });
    }

    public function down(): void
    {
        Schema::table('education_subjects', fn (Blueprint $table) => $table->dropIndex('subjects_school_domain_idx'));
        Schema::table('learning_goals', fn (Blueprint $table) => $table->dropIndex('goals_school_grade_comp_idx'));
        Schema::table('students', fn (Blueprint $table) => $table->dropIndex('students_school_active_deleted_idx'));
    }
};
