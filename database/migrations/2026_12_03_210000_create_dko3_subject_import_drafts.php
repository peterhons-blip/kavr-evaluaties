<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('dko3_subject_import_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('school_year', 9);
            $table->unsignedTinyInteger('stage')->default(1);
            $table->unsignedInteger('revision')->default(0);
            $table->longText('payload')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamps();
            $table->index(['school_id','user_id','status']);
        });
        Schema::create('dko3_subject_import_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('source_hash', 64);
            $table->unsignedBigInteger('target_id');
            $table->timestamps();
            $table->unique(['school_id','kind','source_hash'],'dko3_subject_alias_identity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dko3_subject_import_aliases');
        Schema::dropIfExists('dko3_subject_import_drafts');
    }
};
