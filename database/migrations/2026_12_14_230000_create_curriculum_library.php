<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('curriculum_versions',function(Blueprint $t){
            $t->id();$t->foreignId('school_id')->constrained()->restrictOnDelete();
            $t->foreignId('education_domain_id')->constrained()->restrictOnDelete();
            $t->string('framework',100);$t->string('version_label',80);$t->text('source')->nullable();
            $t->timestamp('published_at')->nullable();$t->timestamps();
            $t->unique(['school_id','education_domain_id','framework','version_label'],'curriculum_version_unique');
        });
        Schema::create('curriculum_tracks',function(Blueprint $t){
            $t->id();$t->foreignId('school_id')->constrained()->restrictOnDelete();
            $t->foreignId('curriculum_version_id')->constrained()->restrictOnDelete();
            $t->string('grade_code',3);$t->string('name',120);$t->unsignedSmallInteger('expected_objectives')->nullable();$t->timestamps();
            $t->unique(['curriculum_version_id','grade_code','name'],'curriculum_track_unique');
        });
        Schema::create('curriculum_objectives',function(Blueprint $t){
            $t->id();$t->foreignId('school_id')->constrained()->restrictOnDelete();
            $t->foreignId('curriculum_track_id')->constrained()->restrictOnDelete();
            $t->foreignId('core_competency_id')->constrained()->restrictOnDelete();$t->string('competency_label',200);
            $t->unsignedSmallInteger('number');$t->text('description');$t->timestamps();
            $t->unique(['curriculum_track_id','number'],'curriculum_objective_number_unique');
        });
        Schema::create('curriculum_sentences',function(Blueprint $t){
            $t->id();$t->foreignId('school_id')->constrained()->restrictOnDelete();
            $t->foreignId('curriculum_track_id')->constrained()->restrictOnDelete();
            $t->foreignId('core_competency_id')->constrained()->restrictOnDelete();$t->string('competency_label',200);
            $t->unsignedSmallInteger('number');$t->text('description');$t->string('evaluation_type',3)->nullable();$t->timestamps();
            $t->unique(['curriculum_track_id','core_competency_id','number'],'curriculum_sentence_number_unique');
        });
        Schema::create('curriculum_sentence_objectives',function(Blueprint $t){
            $t->foreignId('school_id')->constrained()->restrictOnDelete();
            $t->foreignId('curriculum_sentence_id')->constrained()->restrictOnDelete();
            $t->foreignId('curriculum_objective_id')->constrained()->restrictOnDelete();
            $t->primary(['curriculum_sentence_id','curriculum_objective_id'],'curriculum_sentence_objective_pk');
        });
        Schema::create('curriculum_school_years',function(Blueprint $t){
            $t->id();$t->foreignId('school_id')->constrained()->restrictOnDelete();
            $t->foreignId('education_domain_id')->constrained()->restrictOnDelete();
            $t->foreignId('curriculum_version_id')->constrained()->restrictOnDelete();
            $t->string('school_year',9);$t->timestamps();
            $t->unique(['school_id','education_domain_id','school_year'],'curriculum_year_unique');
        });
    }
    public function down(): void {
        foreach(['curriculum_school_years','curriculum_sentence_objectives','curriculum_sentences','curriculum_objectives','curriculum_tracks','curriculum_versions'] as $name)Schema::dropIfExists($name);
    }
};
