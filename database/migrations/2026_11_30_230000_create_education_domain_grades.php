<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('education_domain_grades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('education_domain_id')->constrained('education_domains', indexName: 'edg_domain_fk')->restrictOnDelete();
            $table->string('grade_code', 12); // 1, 2, 3, 4, C, S
            $table->string('label', 100);
            $table->unsignedTinyInteger('years_youth')->nullable();
            $table->unsignedTinyInteger('years_adult')->nullable();
            $table->boolean('can_combine_with_fourth')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['school_id', 'education_domain_id','grade_code'], 'domain_grade_unique');
        });
    }
    public function down(): void { Schema::dropIfExists('education_domain_grades'); }
};
