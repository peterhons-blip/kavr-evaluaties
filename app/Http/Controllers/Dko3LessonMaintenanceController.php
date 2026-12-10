<?php

namespace App\Http\Controllers;

use App\Models\{School,StudentSchoolYear};
use App\Support\{SchoolAccess,Dko3GroupRepair,SchoolLessonReset};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Dko3LessonMaintenanceController extends Controller
{
    private function context(Request $r,bool $reset=false): array
    {
        $platform=$r->routeIs('platform.*');$actor=$r->user();
        abort_unless($actor?->is_active,403);
        $input=$r->validate(['school_id'=>[$platform?'required':'nullable','integer','min:1'],'school_year'=>['nullable','regex:/^20[0-9]{2}-20[0-9]{2}$/D']]);
        if($platform){abort_unless($actor->isPlatformAdmin(),403);$school=School::findOrFail($input['school_id']);}
        else {
            $school=School::findOrFail($r->session()->get('active_school_id'));
            abort_if(isset($input['school_id'])&&(int)$input['school_id']!==(int)$school->id,404);
            abort_unless(SchoolAccess::allows($actor,$school,'students.manage') && (SchoolAccess::allows($actor,$school,'groups.manage') || SchoolAccess::allows($actor,$school,'school.settings')),403);
            if($reset)abort_unless(SchoolAccess::allows($actor,$school,'school.settings'),403);
        }
        abort_unless($school->is_active,403);
        $years=StudentSchoolYear::where('school_id',$school->id)->distinct()->pluck('school_year')
            ->merge(DB::table('lesson_groups')->where('school_id',$school->id)->distinct()->pluck('school_year'))
            ->merge(DB::table('dko3_lessons')->where('school_id',$school->id)->distinct()->pluck('school_year'))->unique()->sortDesc()->values();
        $year=$input['school_year']??$years->first();
        abort_if(isset($input['school_year'])&&!$years->contains($year),404);
        $prefix=$platform?'platform':'school';$layout=$platform?'layouts.platform':'layouts.school';
        $scope=$platform?['school_id'=>$school->id]:[];$params=$scope+($year?['school_year'=>$year]:[]);
        return compact('school','platform','years','year','prefix','layout','scope','params');
    }

    public function repair(Request $r,Dko3GroupRepair $repair)
    {
        $context=$this->context($r);$plan=$context['year']?$repair->inspect($context['school'],$context['year']):null;
        return response()->view('school.dko3-group-repair',$context+compact('plan'))->header('Cache-Control','private, no-store');
    }

    public function apply(Request $r,Dko3GroupRepair $repair)
    {
        $context=$this->context($r);$school=$context['school'];
        $input=$r->validate(['school_year'=>['required'],'hash'=>['required','string','size:64'],'key'=>['nullable','regex:/^[0-9]+\|[0-9]+$/D'],'confirm'=>['required','accepted']]);
        $result=DB::transaction(function()use($school,$context,$input,$repair){
            $locked=School::whereKey($school->id)->lockForUpdate()->firstOrFail();abort_unless($locked->is_active,403);
            $plan=$repair->inspect($locked,$context['year']);
            if(!hash_equals($plan['hash'],$input['hash']))throw ValidationException::withMessages(['repair'=>'De gegevens zijn gewijzigd. Controleer de voorstellen opnieuw.']);
            return $repair->apply($locked,$context['year'],$plan,$input['key']??null);
        });
        return redirect()->route($context['prefix'].'.data-quality.repair',$context['params'])->with('success',$result['added'].' vaktoewijzingen gekoppeld; '.$result['created'].' nieuwe groepen.');
    }

    public function reset(Request $r,SchoolLessonReset $reset)
    {
        $context=$this->context($r,true);$preview=$context['year']?$reset->preview($context['school'],$context['year']):null;
        return response()->view('school.dko3-lesson-reset',$context+compact('preview'))->header('Cache-Control','private, no-store');
    }

    public function executeReset(Request $r,SchoolLessonReset $reset)
    {
        $context=$this->context($r,true);$school=$context['school'];
        $input=$r->validate(['school_year'=>['required'],'hash'=>['required','string','size:64'],'backup'=>['required','accepted'],'confirm'=>['required','in:RESET']]);
        DB::transaction(function()use($school,$context,$input,$reset){
            $locked=School::whereKey($school->id)->lockForUpdate()->firstOrFail();abort_unless($locked->is_active,403);
            $preview=$reset->preview($locked,$context['year']);
            if(!hash_equals($preview['hash'],$input['hash']))throw ValidationException::withMessages(['reset'=>'Het schooljaar is gewijzigd. Controleer de aantallen opnieuw.']);
            $reset->execute($locked,$context['year'],$preview);
        });
        return redirect()->route($context['prefix'].'.education.wizard.index',$context['scope'])->with('success','Lesgegevens van '.$context['year'].' zijn gereset. Start een nieuwe lessenimport.');
    }
}
