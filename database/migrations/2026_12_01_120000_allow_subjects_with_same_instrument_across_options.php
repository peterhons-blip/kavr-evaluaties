<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('education_subjects') || ! Schema::hasColumn('education_subjects', 'option_name')) {
            return;
        }

        // Oude unieke indexen op naam/instrument houden geen rekening met de
        // optie. Daardoor gaf eenzelfde instrument in Klassiek en JPR een 500.
        // De applicatie valideert nu expliciet de combinatie school + domein +
        // vaknaam + instrument + optienaam. Andere indexen blijven behouden.
        foreach (Schema::getIndexes('education_subjects') as $index) {
            if (! ($index['unique'] ?? false) || ($index['primary'] ?? false)) {
                continue;
            }

            $columns = array_map('strtolower', $index['columns'] ?? []);
            if (in_array('name', $columns, true)
                && ! in_array('option_name', $columns, true)
                && (in_array('education_domain_id', $columns, true)
                    || in_array('discipline', $columns, true))) {
                Schema::table('education_subjects', function ($table) use ($index) {
                    $table->dropUnique($index['name']);
                });
            }
        }
    }

    public function down(): void
    {
        // De unieke indexen kunnen niet veilig worden teruggezet zodra een
        // instrument in meerdere opties gebruikt wordt.
    }
};
