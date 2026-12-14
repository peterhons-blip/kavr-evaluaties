<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('school_user',function(Blueprint $table){$table->timestamp('staff_manually_archived_at')->nullable();});
    }
    public function down(): void {
        Schema::table('school_user',function(Blueprint $table){$table->dropColumn('staff_manually_archived_at');});
    }
};
