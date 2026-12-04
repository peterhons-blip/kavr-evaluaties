<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('student_subject_assignments',function(Blueprint $table){
            $table->timestamp('ended_at')->nullable();
            $table->boolean('manually_managed')->default(false);
            $table->index(['school_id','ended_at'],'ssa_school_ended_idx');
        });
        Schema::create('student_subject_assignment_events',function(Blueprint $table){
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('assignment_id')->constrained('student_subject_assignments')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action',24);
            $table->unsignedBigInteger('related_assignment_id')->nullable();
            $table->timestamp('created_at');
            $table->index(['school_id','assignment_id','created_at'],'ssa_event_history_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_subject_assignment_events');
        Schema::table('student_subject_assignments',function(Blueprint $table){
            $table->dropIndex('ssa_school_ended_idx');
            $table->dropColumn(['ended_at','manually_managed']);
        });
    }
};
