<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('lesson_group_source_aliases',function(Blueprint $t){
            $t->id();
            $t->foreignId('school_id')->constrained()->restrictOnDelete();
            $t->foreignId('lesson_group_id')->constrained('lesson_groups')->restrictOnDelete();
            $t->foreignId('dko3_lesson_id')->constrained('dko3_lessons')->restrictOnDelete();
            $t->foreignId('education_subject_id')->constrained('education_subjects')->restrictOnDelete();
            $t->timestamps();
            $t->unique(['dko3_lesson_id','education_subject_id'],'lgsa_source_subject_unique');
            $t->index(['school_id','lesson_group_id'],'lgsa_school_group_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_group_source_aliases');
    }
};
