<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('teaching_delegations',function(Blueprint $t){
            $t->id();
            $t->foreignId('school_id')->constrained()->restrictOnDelete();
            $t->string('school_year',9);
            $t->foreignId('original_user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('delegate_user_id')->constrained('users')->restrictOnDelete();
            $t->string('kind',16);
            $t->foreignId('assignment_id')->nullable()->constrained('student_subject_assignments')->restrictOnDelete();
            $t->foreignId('group_id')->nullable()->constrained('lesson_groups')->restrictOnDelete();
            $t->date('starts_on');
            $t->date('ends_on');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('revoked_at')->nullable();
            $t->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('revoke_reason',80)->nullable();
            $t->timestamps();
            $t->index(['school_id','delegate_user_id','revoked_at','starts_on','ends_on'],'td_recipient_dates');
            $t->index(['school_id','assignment_id','revoked_at'],'td_assignment');
            $t->index(['school_id','group_id','revoked_at'],'td_group');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teaching_delegations');
    }
};
