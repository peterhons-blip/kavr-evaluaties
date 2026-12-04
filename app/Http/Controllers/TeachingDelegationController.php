<?php

namespace App\Http\Controllers;

use App\Models\{School,StudentSchoolYear};
use App\Support\{AccessAudit,SchoolAccess,TeachingAssignments,TeachingDelegations};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TeachingDelegationController extends Controller
{
    private function context(Request $r,bool $write=false): array
    {
        $platform=$r->routeIs('platform.delegations.*');
        $actor=$r->user();
        abort_unless($actor?->is_active,403);
        if ($platform) {
            abort_unless($actor->isPlatformAdmin(),403);
            $f=$r->validate(['school_id'=>[$write?'required':'nullable','integer','min:1']]);
            $schools=School::where('is_active',true)->orderBy('name')->get();
            $school=isset($f['school_id'])?$schools->firstWhere('id',(int)$f['school_id']):$schools->first();
            abort_if(isset($f['school_id'])&&!$school,404);
        } else {
            $school=School::findOrFail($r->session()->get('active_school_id'));
            if ($r->filled('school_id')) abort_unless((string)$r->input('school_id')===(string)$school->id,404);
            $schools=collect();
        }
        if ($school) abort_unless(TeachingDelegations::canManage($actor,$school,$platform),403);
        if ($write) abort_unless($school,404);
        return [$school,$schools,$platform,$platform?'platform':'school',$platform?'layouts.platform':'layouts.school'];
    }

    private function years(School $school)
    {
        return StudentSchoolYear::where('school_id',$school->id)->distinct()->pluck('school_year')
            ->merge(DB::table('lesson_groups')->where('school_id',$school->id)->distinct()->pluck('school_year'))
            ->merge(DB::table('teaching_delegations')->where('school_id',$school->id)->distinct()->pluck('school_year'))
            ->unique()->sortDesc()->values();
    }

    public function index(Request $r)
    {
        [$school,$schools,$platform,$prefix,$layout]=$this->context($r);
        $f=$r->validate(['school_year'=>['nullable','regex:/^20[0-9]{2}-20[0-9]{2}$/D'],
            'status'=>['nullable','in:all,active,planned,expired,revoked,blocked'],'kind'=>['nullable','in:replacement,co_teaching'],
            'q'=>['nullable','string','max:120'],'person_id'=>['nullable','integer','min:1'],
            'group_id'=>['nullable','integer','min:1'],'assignment_id'=>['nullable','integer','min:1'],'page'=>['nullable','integer','min:1']]);
        $years=$school?$this->years($school):collect();
        $year=$f['school_year']??$years->first()??'';
        abort_if($year!==''&&!$years->contains($year),404);
        $params=($platform&&$school?['school_id'=>$school->id]:[])+($year?['school_year'=>$year]:[]);
        $today=TeachingDelegations::today();
        $status=$f['status']??'all';$kind=$f['kind']??'';$search=trim($f['q']??'');
        $rows=collect();
        if ($school && $year) {
            $id=$school->id;
            $members=$school->users()->get()->keyBy('id');
            $assignments=TeachingAssignments::base($school)->where('y.school_year',$year)
                ->get(['a.id','a.teacher_user_id','v.name as subject_name','v.discipline','s.first_name','s.last_name','l.name as location_name'])->keyBy('id');
            $validAssignments=TeachingAssignments::active(TeachingAssignments::base($school))->where('y.school_year',$year)
                ->where('v.evaluation_type','icj')->pluck('a.id')->flip();
            $groups=DB::table('lesson_groups as lg')->leftJoin('education_subjects as v',fn($j)=>$j->on('v.id','=','lg.education_subject_id')->on('v.school_id','=','lg.school_id'))
                ->leftJoin('school_locations as l',fn($j)=>$j->on('l.id','=','lg.school_location_id')->on('l.school_id','=','lg.school_id'))
                ->where('lg.school_id',$id)->where('lg.school_year',$year)->get(['lg.id','lg.teacher_user_id','lg.name','v.name as subject_name','l.name as location_name'])->keyBy('id');
            $validGroups=TeachingDelegations::groups($school)->where('lg.school_year',$year)->pluck('lg.id')->flip();
            $rows=DB::table('teaching_delegations')->where('school_id',$id)->where('school_year',$year)->orderByDesc('starts_on')->orderByDesc('id')->get()->map(function($row)use($school,$members,$assignments,$validAssignments,$groups,$validGroups,$today){
                $row->original=$members->get($row->original_user_id);
                $row->delegate=$members->get($row->delegate_user_id);
                $row->scope=$row->group_id?$groups->get($row->group_id):$assignments->get($row->assignment_id);
                $row->scope_label=$row->group_id?($row->scope?->name??'Lesgroep niet beschikbaar'):($row->scope?trim($row->scope->last_name.', '.$row->scope->first_name,', '):'Toewijzing niet beschikbaar');
                $valid=$row->scope && (int)$row->scope->teacher_user_id===(int)$row->original_user_id &&
                    ($row->group_id?$validGroups->has($row->group_id):$validAssignments->has($row->assignment_id)) &&
                    SchoolAccess::allows($row->delegate,$school,'students.view') &&
                    (!$row->group_id||SchoolAccess::allows($row->delegate,$school,'groups.view'));
                $row->state=$row->revoked_at?'revoked':($row->ends_on<$today?'expired':(!$valid?'blocked':($row->starts_on>$today?'planned':'active')));
                return $row;
            });
        }
        $scopeParams=array_intersect_key($f,array_flip(['person_id','group_id','assignment_id']));
        if ($scopeParams) {
            abort_unless($school,404);
            if (isset($f['person_id'])) abort_unless($school->users()->where('users.id',$f['person_id'])->exists(),404);
            if (isset($f['group_id'])) abort_unless(DB::table('lesson_groups')->where('school_id',$school->id)->where('id',$f['group_id'])->exists(),404);
            if (isset($f['assignment_id'])) abort_unless(DB::table('student_subject_assignments')->where('school_id',$school->id)->where('id',$f['assignment_id'])->exists(),404);
            $rows=$rows->filter(fn($row)=>
                (!isset($f['person_id']) || (int)$row->original_user_id===(int)$f['person_id'] || (int)$row->delegate_user_id===(int)$f['person_id']) &&
                (!isset($f['group_id']) || (int)$row->group_id===(int)$f['group_id']) &&
                (!isset($f['assignment_id']) || (int)$row->assignment_id===(int)$f['assignment_id']));
        }
        $counts=$rows->countBy('state');
        $terms=preg_split('/\s+/u',mb_strtolower($search),-1,PREG_SPLIT_NO_EMPTY);
        $rows=$rows->filter(function($row)use($status,$kind,$terms){
            if($status!=='all'&&$row->state!==$status)return false;
            if($kind&&$row->kind!==$kind)return false;
            $haystack=mb_strtolower(($row->original?->full_name??'').' '.($row->delegate?->full_name??'').' '.$row->scope_label.' '.($row->scope?->subject_name??'').' '.($row->scope?->location_name??''));
            foreach($terms as $term)if(!str_contains($haystack,$term))return false;
            return true;
        })->values();
        $page=(int)($f['page']??1);
        $rows=new \Illuminate\Pagination\LengthAwarePaginator($rows->forPage($page,50),$rows->count(),50,$page,['path'=>$r->url(),'query'=>$r->except('page')]);
        return response()->view('students.delegations-index',compact('layout','prefix','platform','school','schools','years','year','params','rows','counts','status','kind','search','scopeParams'))->header('Cache-Control','private, no-store');
    }

    public function create(Request $r)
    {
        [$school,$schools,$platform,$prefix,$layout]=$this->context($r);
        abort_unless($school,404);
        $f=$r->validate(['school_year'=>['nullable','regex:/^20[0-9]{2}-20[0-9]{2}$/D'],
            'original_user_id'=>['nullable','integer','min:1'],'group_id'=>['nullable','integer','min:1'],'assignment_id'=>['nullable','integer','min:1']]);
        $years=$this->years($school);$year=$f['school_year']??$years->first()??'';
        abort_if($year!==''&&!$years->contains($year),404);
        $originalId=$f['original_user_id']??null;
        $params=($platform?['school_id'=>$school->id]:[])+($year?['school_year'=>$year]:[]);
        $members=$school->users()->where('users.is_active',true)->wherePivot('is_active',true)->wherePivotNull('dko3_hidden_at')->orderBy('last_name')->orderBy('first_name')->get();
        $assignments=TeachingAssignments::active(TeachingAssignments::base($school))->where('y.school_year',$year)->where('v.evaluation_type','icj');
        $groups=TeachingDelegations::groups($school)->where('lg.school_year',$year);
        if(isset($f['group_id'])){
            $source=(clone $groups)->where('lg.id',$f['group_id'])->first(['lg.teacher_user_id']);
            abort_unless($source,404);$originalId=$source->teacher_user_id;
        }
        if(isset($f['assignment_id'])){
            $source=(clone $assignments)->where('a.id',$f['assignment_id'])->first(['a.teacher_user_id']);
            abort_unless($source,404);$originalId=$source->teacher_user_id;
        }
        $ownerIds=(clone $assignments)->distinct()->pluck('a.teacher_user_id')->merge((clone $groups)->distinct()->pluck('lg.teacher_user_id'))->unique();
        $owners=$members->whereIn('id',$ownerIds)->values();
        if($originalId)abort_unless($owners->contains('id',(int)$originalId),404);
        $assignments=$originalId?$assignments->where('a.teacher_user_id',$originalId)->orderBy('s.last_name')->orderBy('s.first_name')
            ->get(['a.id','s.first_name','s.last_name','v.name as subject_name','v.discipline','a.grade_code','l.name as location_name']):collect();
        $groups=$originalId?$groups->where('lg.teacher_user_id',$originalId)->orderBy('lg.name')->get(['lg.id','lg.name','v.name as subject_name','l.name as location_name']):collect();
        $recipients=$members->filter(fn($p)=>(int)$p->id!==(int)$originalId && SchoolAccess::allows($p,$school,'students.view'))->values();
        return response()->view('students.delegations-form',compact('layout','prefix','platform','school','years','year','params','owners','originalId','assignments','groups','recipients','f'))->header('Cache-Control','private, no-store');
    }

    public function store(Request $r)
    {
        [$school,,$platform,$prefix]=$this->context($r,true);
        $f=$r->validate([
            'school_year'=>['required','regex:/^20[0-9]{2}-20[0-9]{2}$/D'],
            'original_user_id'=>['required','integer','min:1'],'delegate_user_id'=>['required','integer','different:original_user_id','min:1'],
            'kind'=>['required','in:replacement,co_teaching'],
            'scope'=>['required','in:assignments,groups'],
            'assignment_ids'=>['required_if:scope,assignments','prohibited_if:scope,groups','array','min:1','max:100'],
            'assignment_ids.*'=>['required','integer','distinct','min:1'],
            'group_ids'=>['required_if:scope,groups','prohibited_if:scope,assignments','array','min:1','max:100'],
            'group_ids.*'=>['required','integer','distinct','min:1'],
            'starts_on'=>['required','date_format:Y-m-d'],'ends_on'=>['required','date_format:Y-m-d','after_or_equal:starts_on','after_or_equal:'.TeachingDelegations::today()],
            'confirm'=>['required','accepted'],
        ]);
        $year=$f['school_year'];$startYear=(int)substr($year,0,4);$endYear=(int)substr($year,5);
        if($endYear!==$startYear+1||$f['starts_on']<$startYear.'-09-01'||$f['ends_on']>$endYear.'-08-31')
            throw ValidationException::withMessages(['starts_on'=>'Kies een periode binnen het gekozen schooljaar (1 september tot en met 31 augustus).']);
        $column=$f['scope']==='groups'?'group_id':'assignment_id';
        $ids=array_map('intval',$f[$column==='group_id'?'group_ids':'assignment_ids']);
        DB::transaction(function()use($school,$f,$year,$column,$ids){
            DB::table('schools')->where('id',$school->id)->lockForUpdate()->first();
            $delegate=$school->users()->where('users.id',$f['delegate_user_id'])->firstOrFail();
            abort_unless(SchoolAccess::allows($delegate,$school,'students.view'),403);
            if($column==='group_id')abort_unless(SchoolAccess::allows($delegate,$school,'groups.view'),403);
            if($column==='group_id'){
                $valid=TeachingDelegations::groups($school)->where('lg.school_year',$year)->where('lg.teacher_user_id',$f['original_user_id'])->whereIn('lg.id',$ids)->count();
            }else{
                $valid=TeachingAssignments::active(TeachingAssignments::base($school))->where('y.school_year',$year)->where('a.teacher_user_id',$f['original_user_id'])->where('v.evaluation_type','icj')->whereIn('a.id',$ids)->count();
            }
            abort_unless($valid===count($ids),404);
            $conflict=DB::table('teaching_delegations')->where('school_id',$school->id)->whereIn($column,$ids)->whereNull('revoked_at')
                ->where('starts_on','<=',$f['ends_on'])->where('ends_on','>=',$f['starts_on'])
                ->where(fn($q)=>$q->where('delegate_user_id',$delegate->id)
                    ->when($f['kind']==='replacement',fn($q)=>$q->orWhere('kind','replacement')))->exists();
            if($conflict)throw ValidationException::withMessages(['starts_on'=>'Een geselecteerde les heeft al een overlappende koppeling voor deze leerkracht of een andere vervanger. Beëindig die eerst of kies andere datums.']);
            foreach($ids as $id){
                $grant=DB::table('teaching_delegations')->insertGetId([
                    'school_id'=>$school->id,'school_year'=>$year,'original_user_id'=>$f['original_user_id'],'delegate_user_id'=>$delegate->id,
                    'kind'=>$f['kind'],$column=>$id,'starts_on'=>$f['starts_on'],'ends_on'=>$f['ends_on'],'created_by'=>auth()->id(),'created_at'=>now(),'updated_at'=>now(),
                ]);
                AccessAudit::record('teaching.delegation.created',$school,$delegate,['delegation_id'=>$grant,'kind'=>$f['kind']]);
            }
        });
        return redirect()->route($prefix.'.delegations.index',($platform?['school_id'=>$school->id]:[])+['school_year'=>$year])->with('success',count($ids).' leskoppeling(en) opgeslagen.');
    }

    public function revoke(Request $r,int $delegation)
    {
        [$school,,$platform,$prefix]=$this->context($r,true);
        $r->validate(['confirm'=>['required','accepted']]);
        $year=DB::transaction(function()use($school,$delegation){
            DB::table('schools')->where('id',$school->id)->lockForUpdate()->first();
            $row=DB::table('teaching_delegations')->where('school_id',$school->id)->where('id',$delegation)->first();
            abort_unless($row,404);abort_if($row->revoked_at,409);
            DB::table('teaching_delegations')->where('school_id',$school->id)->where('id',$delegation)
                ->update(['revoked_at'=>now(),'revoked_by'=>auth()->id(),'revoke_reason'=>'manual','updated_at'=>now()]);
            AccessAudit::record('teaching.delegation.revoked',$school,$row->delegate_user_id,['delegation_id'=>$delegation,'reason'=>'manual']);
            return $row->school_year;
        });
        return redirect()->route($prefix.'.delegations.index',($platform?['school_id'=>$school->id]:[])+['school_year'=>$year])->with('success','Leskoppeling beëindigd. De historiek blijft bewaard.');
    }
}
