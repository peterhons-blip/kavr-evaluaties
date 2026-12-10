<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('education_subjects',function(Blueprint $t){
            $t->string('dko3_subject_code',32)->nullable();
            $t->text('dko3_official_name')->nullable();
            $t->string('subject_category',150)->nullable();
            $t->string('music_style',150)->nullable();
            $t->string('instrument_name',150)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('education_subjects',function(Blueprint $t){
            $t->dropColumn(['dko3_subject_code','dko3_official_name','subject_category','music_style','instrument_name']);
        });
    }
};
