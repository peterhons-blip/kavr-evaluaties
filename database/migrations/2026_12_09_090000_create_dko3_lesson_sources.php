<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('students',function(Blueprint $t){
            $t->string('dko3_person_id',32)->nullable();
            $t->string('preferred_name',150)->nullable();
            $t->unique(['school_id','dko3_person_id'],'students_school_person_unique');
        });
        Schema::create('dko3_lessons',function(Blueprint $t){
            $t->id();
            $t->foreignId('school_id')->constrained()->restrictOnDelete();
            $t->string('school_year',9);
            $t->string('source_id',32);
            $t->foreignId('school_location_id')->constrained()->restrictOnDelete();
            $t->foreignId('teacher_user_id')->constrained('users')->restrictOnDelete();
            $t->string('name',255)->nullable();
            $t->string('room',255)->nullable();
            $t->text('schedule');
            $t->text('teachers_regular')->nullable();
            $t->text('teachers_current')->nullable();
            $t->timestamps();
            $t->unique(['school_id','school_year','source_id'],'dko3_lessons_identity');
        });
        Schema::create('dko3_lesson_assignments',function(Blueprint $t){
            $t->id();
            $t->foreignId('school_id')->constrained()->restrictOnDelete();
            $t->foreignId('dko3_lesson_id')->constrained('dko3_lessons')->restrictOnDelete();
            $t->foreignId('assignment_id')->constrained('student_subject_assignments')->cascadeOnDelete();
            $t->json('source_metadata')->nullable();
            $t->timestamps();
            $t->unique(['dko3_lesson_id','assignment_id'],'dko3_lesson_assignment_unique');
        });
        Schema::table('lesson_groups',function(Blueprint $t){
            $t->foreignId('dko3_lesson_id')->nullable()->constrained('dko3_lessons')->restrictOnDelete();
            $t->unique(['dko3_lesson_id','education_subject_id'],'lesson_group_dko3_subject_unique');
        });
    }

    public function down(): void
    {
        Schema::table('lesson_groups',function(Blueprint $t){
            $t->dropUnique('lesson_group_dko3_subject_unique');
            $t->dropConstrainedForeignId('dko3_lesson_id');
        });
        Schema::dropIfExists('dko3_lesson_assignments');
        Schema::dropIfExists('dko3_lessons');
        Schema::table('students',function(Blueprint $t){
            $t->dropUnique('students_school_person_unique');
            $t->dropColumn(['dko3_person_id','preferred_name']);
        });
    }
};
