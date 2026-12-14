<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('school_user',function(Blueprint $table){
            $table->string('dko3_staff_number',32)->nullable();
            $table->unique(['school_id','dko3_staff_number'],'school_user_dko3_staff_number_unique');
        });
    }

    public function down(): void
    {
        Schema::table('school_user',function(Blueprint $table){
            $table->dropUnique('school_user_dko3_staff_number_unique');
            $table->dropColumn('dko3_staff_number');
        });
    }
};
