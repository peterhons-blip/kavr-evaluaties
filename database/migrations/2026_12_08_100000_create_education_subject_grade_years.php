<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('education_subject_grade_years', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('education_subject_id')->constrained()->restrictOnDelete();
            $table->string('grade_code',3);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['school_id','education_subject_id','grade_code'],'esgy_subject_code_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('education_subject_grade_years');
    }
};
