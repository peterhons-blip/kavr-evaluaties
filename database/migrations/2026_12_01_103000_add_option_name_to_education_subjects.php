<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('education_subjects', function (Blueprint $table) {
            $table->string('option_name', 150)->nullable()->index();
        });

        // Preserve the label of options already selected through a study program.
        DB::table('education_subjects')
            ->whereNotNull('education_option_id')
            ->orderBy('id')
            ->select(['id', 'education_option_id'])
            ->chunkById(100, function ($subjects) {
                foreach ($subjects as $subject) {
                    $name = DB::table('education_options')
                        ->where('id', $subject->education_option_id)->value('name');
                    if ($name !== null) {
                        DB::table('education_subjects')->where('id', $subject->id)
                            ->update(['option_name' => $name]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('education_subjects', function (Blueprint $table) {
            $table->dropColumn('option_name');
        });
    }
};
