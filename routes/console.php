<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


Artisan::command('artelynx:cleanup-default-competencies {school : Exacte academiecode} {--apply : Verwijder de getoonde ongebruikte standaardcompetenties}', function () {
    $school = \App\Models\School::where('code', $this->argument('school'))->first();
    if (!$school || strcasecmp($school->name, 'Kunstacademie Voeren-Riemst') === 0 || in_array(strtoupper($school->code), ['KA-VR','KAVR'], true)) {
        $this->error('Academie onbekend of beschermde Kunstacademie Voeren-Riemst.');
        return 1;
    }
    $defaults = [
        '1.0'=>'Individuele gedrevenheid tonen',
        '2.0'=>'Creëren en innoveren / kunstenaar',
        '3.0'=>'Vakdeskundigheid inzetten',
        '4.0'=>'Onderzoeken',
        '5.0'=>'Relaties bouwen en samenwerken',
        '6.0'=>'Presenteren',
    ];
    $apply = $this->option('apply');
    $count = \Illuminate\Support\Facades\DB::transaction(function () use ($school, $defaults, $apply) {
        $count = 0;
        foreach ($defaults as $code => $name) {
            $row = \App\Models\CoreCompetency::where('school_id', $school->id)
                ->where('code', $code)->where('name', $name)->where('sort_order', (int)$code)
                ->whereNull('description')->where('is_active', true)
                ->whereColumn('created_at', 'updated_at')->whereDoesntHave('goals')
                ->lockForUpdate()->first();
            if (!$row) continue;
            $this->line($row->name);
            if ($apply) $row->delete();
            $count++;
        }
        return $count;
    });
    $this->info($school->name . ': ' . $count . ($apply ? ' verwijderd.' : ' kandidaten; niets verwijderd. Gebruik --apply na controle.'));
    return 0;
})->purpose('Ruim ongebruikte, ongewijzigde standaardcompetenties op voor één gekozen academie');
