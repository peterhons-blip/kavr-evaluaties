<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('lesson_groups',function(Blueprint $t){
            $t->id();
            $t->foreignId('school_id')->constrained()->restrictOnDelete();
            $t->string('school_year',9);
            $t->foreignId('education_subject_id')->constrained()->restrictOnDelete();
            $t->foreignId('teacher_user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('school_location_id')->constrained()->restrictOnDelete();
            $t->string('name',150);
            $t->unsignedTinyInteger('weekday')->nullable();
            $t->time('starts_at')->nullable();
            $t->time('ends_at')->nullable();
            $t->timestamp('archived_at')->nullable();
            $t->timestamps();
            $t->index(['school_id','school_year','archived_at'],'lg_school_year_idx');
        });
        Schema::create('lesson_group_members',function(Blueprint $t){
            $t->id();
            $t->foreignId('school_id')->constrained()->restrictOnDelete();
            $t->foreignId('lesson_group_id')->constrained()->restrictOnDelete();
            $t->foreignId('student_subject_assignment_id')->constrained()->restrictOnDelete();
            $t->timestamp('ended_at')->nullable();
            $t->timestamps();
            $t->unique(['lesson_group_id','student_subject_assignment_id'],'lg_member_unique');
            $t->index(['school_id','student_subject_assignment_id','ended_at'],'lg_member_assignment_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_group_members');
        Schema::dropIfExists('lesson_groups');
    }
};
