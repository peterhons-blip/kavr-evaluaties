<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('student_program_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_school_year_id')->constrained('student_school_years', indexName: 'spe_student_year_fk')->cascadeOnDelete();
            $table->foreignId('education_grade_year_id')->constrained('education_grade_years', indexName: 'spe_grade_year_fk')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            // Een leerling kan in één schooljaar zowel in 4.1 als in S.1 zitten.
            $table->unique(['student_school_year_id','education_grade_year_id'], 'student_grade_year_unique');
            $table->index(['school_id','is_active']);
        });
    }
    public function down(): void { Schema::dropIfExists('student_program_enrollments'); }
};
