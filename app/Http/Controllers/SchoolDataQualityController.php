<?php

namespace App\Http\Controllers;

use App\Models\{School,StudentSchoolYear};
use App\Support\{SchoolAccess,SchoolDataQuality};
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SchoolDataQualityController extends Controller
{
    public function __invoke(Request $request,SchoolDataQuality $quality)
    {
        $platform=$request->routeIs('platform.data-quality.index');
        $actor=$request->user();
        abort_unless($actor?->is_active,403);
        $f=$request->validate([
            'school_id'=>['nullable','integer','min:1'],
            'school_year'=>['nullable','regex:/^20[0-9]{2}-20[0-9]{2}$/D'],
            'check'=>['nullable',Rule::in(array_keys(SchoolDataQuality::CHECKS))],
            'q'=>['nullable','string','max:120'],
            'page'=>['nullable','integer','min:1'],
        ]);
        if ($platform) {
            abort_unless($actor->isPlatformAdmin(),403);
            $schools=School::orderByDesc('is_active')->orderBy('name')->get();
            $school=isset($f['school_id'])?$schools->firstWhere('id',(int)$f['school_id']):$schools->first();
            abort_if(isset($f['school_id'])&&!$school,404);
        } else {
            $school=School::findOrFail($request->session()->get('active_school_id'));
            abort_unless(SchoolAccess::allows($actor,$school,'students.manage') &&
                (SchoolAccess::allows($actor,$school,'groups.manage') || SchoolAccess::allows($actor,$school,'school.settings')),403);
            abort_if(isset($f['school_id'])&&(int)$f['school_id']!==(int)$school->id,404);
            $schools=collect();
        }
        $layout=$platform?'layouts.platform':'layouts.school';
        $prefix=$platform?'platform':'school';
        $routeName=$prefix.'.data-quality.index';
        $years=$school?StudentSchoolYear::where('school_id',$school->id)->distinct()->pluck('school_year')
            ->merge(DB::table('lesson_groups')->where('school_id',$school->id)->distinct()->pluck('school_year'))
            ->unique()->sortDesc()->values():collect();
        $year=$f['school_year']??$years->first()??'';
        abort_if($year!==''&&!$years->contains($year),404);
        $report=$school?$quality->inspect($school,$year):['results'=>array_fill_keys(array_keys(SchoolDataQuality::CHECKS),[]),'students'=>0,'assignments'=>0,'groups'=>0];
        $checks=SchoolDataQuality::CHECKS;
        $check=$f['check']??null;
        $search=trim($f['q']??'');
        $details=collect($report['results'][$check]??[]);
        if ($search!=='') {
            $terms=preg_split('/\s+/u',mb_strtolower($search),-1,PREG_SPLIT_NO_EMPTY);
            $details=$details->filter(function($r)use($terms){
                $haystack=mb_strtolower($r['label'].' '.$r['detail']);
                foreach($terms as $term) if(!str_contains($haystack,$term)) return false;
                return true;
            });
        }
        $page=(int)($f['page']??1);
        $details=new LengthAwarePaginator($details->forPage($page,50)->values(),$details->count(),50,$page,[
            'path'=>$request->url(),'query'=>$request->except('page'),
        ]);
        $params=($platform&&$school?['school_id'=>$school->id]:[])+($year!==''?['school_year'=>$year]:[]);
        return response()->view('school.data-quality',compact('layout','platform','prefix','routeName','school','schools','years','year','report','checks','check','search','details','params'))
            ->header('Cache-Control','private, no-store');
    }
}
