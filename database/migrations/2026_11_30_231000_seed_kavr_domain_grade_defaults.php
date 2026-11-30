<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void {
        $schoolIds=DB::table('schools')->where(function ($q) {
            $q->where('name','like','%Voeren%Riemst%')
              ->orWhereIn('code',['KA-VR','KAVR']);
        })->pluck('id');
        // Referentie 2021-2022. Beheer kan duur en status later corrigeren.
        $grades=[
            'Be'=>[['1','1e graad',2,null,false],['2','2e graad',4,null,false],['3','3e graad',6,null,false]],
            'Mu'=>[['1','1e graad',2,null,false],['2','2e graad',4,3,false],
                ['3','3e graad',3,null,false],['4','4e graad',3,null,false],
                ['S','Specialisatie',2,null,true]],
            'Wo'=>[['2','2e graad',4,null,false],['3','3e graad',3,null,false],
                ['4','4e graad',3,null,false],['C','Schrijver (kortlopend)',3,null,false]],
        ];
        foreach($schoolIds as $schoolId) foreach($grades as $code=>$items) {
            $domain=DB::table('education_domains')->where('school_id',$schoolId)->where('code',$code)->first();
            if(!$domain) continue;
            foreach($items as [$gradeCode,$label,$youth,$adult,$combine]) {
                $existing=DB::table('education_domain_grades')->where('school_id',$schoolId)
                    ->where('education_domain_id',$domain->id)->where('grade_code',$gradeCode)->exists();
                if(!$existing) DB::table('education_domain_grades')->insert([
                    'school_id'=>$schoolId,'education_domain_id'=>$domain->id,
                    'grade_code'=>$gradeCode,'label'=>$label,
                    'years_youth'=>$youth,'years_adult'=>$adult,
                    'can_combine_with_fourth'=>$combine,'is_active'=>true,
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
        }
    }
    public function down(): void { /* Preserve school-edited data. */ }
};
