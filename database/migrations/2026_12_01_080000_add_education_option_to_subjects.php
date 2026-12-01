<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('education_subjects', function (Blueprint $table) {
            $table->foreignId('education_option_id')->nullable()->constrained('education_options')->restrictOnDelete();
        });

        // KA-VR: voeg de drie door de academie opgegeven opties toe aan
        // bestaande muziekopleidingen. Maak geen nieuwe studierichtingen aan.
        $academyIds = DB::table('schools')
            ->where('name', 'Kunstacademie Voeren-Riemst')->pluck('id');
        foreach ($academyIds as $schoolId) {
            $musicDomains = DB::table('education_domains')->where('school_id', $schoolId)
                ->whereRaw('LOWER(name) = ?', ['muziek'])->pluck('id');
            foreach (DB::table('education_programs')->where('school_id', $schoolId)
                ->whereIn('education_domain_id', $musicDomains)
                ->where('kind', 'regular')->pluck('id') as $programId) {
                foreach (['Klassiek', 'Jazz-Pop-Rock', 'Oude muziek'] as $name) {
                    if (! DB::table('education_options')->where('school_id', $schoolId)
                        ->where('education_program_id', $programId)->where('name', $name)->exists()) {
                        DB::table('education_options')->insert([
                            'school_id' => $schoolId,
                            'education_program_id' => $programId,
                            'name' => $name,
                            'is_active' => true,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('education_subjects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('education_option_id');
        });
        // Bestaande opties en eventueel gekoppelde historische gegevens behouden.
    }
};
