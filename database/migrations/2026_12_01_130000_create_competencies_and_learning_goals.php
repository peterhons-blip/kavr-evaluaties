<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('core_competencies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('name', 200);
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['school_id', 'code']);
        });
        Schema::create('learning_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('core_competency_id')->constrained('core_competencies')->restrictOnDelete();
            $table->text('description');
            // Een blanco toepassingsveld betekent: beschikbaar voor alle
            // domeinen, graden, vakken of evaluatievormen van deze academie.
            $table->foreignId('education_domain_id')->nullable()->constrained('education_domains')->restrictOnDelete();
            $table->string('grade_code', 3)->nullable();
            $table->foreignId('education_subject_id')->nullable()->constrained('education_subjects')->restrictOnDelete();
            $table->string('evaluation_type', 3)->nullable();
            $table->string('source', 255)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['school_id', 'core_competency_id', 'is_active'], 'learning_goals_school_comp_active_idx');
            $table->index(['school_id', 'education_domain_id', 'grade_code', 'evaluation_type'], 'learning_goals_applicability_idx');
        });

        $competencies = [
            ['1.0', 'Individuele gedrevenheid tonen'],
            ['2.0', 'Creëren en innoveren / kunstenaar'],
            ['3.0', 'Vakdeskundigheid inzetten'],
            ['4.0', 'Onderzoeken'],
            ['5.0', 'Relaties bouwen en samenwerken'],
            ['6.0', 'Presenteren'],
        ];
        foreach (DB::table('schools')->pluck('id') as $schoolId) {
            foreach ($competencies as $index => [$code, $name]) {
                DB::table('core_competencies')->insert([
                    'school_id' => $schoolId, 'code' => $code, 'name' => $name,
                    'sort_order' => $index + 1, 'is_active' => true,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_goals');
        Schema::dropIfExists('core_competencies');
    }
};
