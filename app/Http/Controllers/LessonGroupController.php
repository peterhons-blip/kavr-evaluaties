<?php

namespace App\Http\Controllers;

use App\Models\{School,SchoolLocation,EducationSubject,StudentSchoolYear};
use App\Support\{AccessAudit,SchoolAccess,TeachingAssignments};
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LessonGroupController extends Controller
{
    private function platform(Request $r): bool { return $r->routeIs('platform.lesson-groups.*'); }

    private function school(Request $r,bool $write=false): School
    {
        if ($this->platform($r)) {
            abort_unless($r->user()?->is_active && $r->user()->isPlatformAdmin(),403);
            if ($write || $r->route('group')) abort_unless($r->filled('school_id'),404);
            $school=$r->filled('school_id')?School::findOrFail($r->input('school_id')):School::orderByDesc('is_active')->orderBy('name')->firstOrFail();
        } else {
            $school=School::findOrFail($r->session()->get('active_school_id'));
            abort_unless(SchoolAccess::allows($r->user(),$school,'students.manage') &&
                (SchoolAccess::allows($r->user(),$school,'groups.manage') || SchoolAccess::allows($r->user(),$school,'school.settings')),403);
        }
        if ($write) abort_unless($school->is_active,403);
        return $school;
    }

    private function base(Request $r,School $school): array
    {
        $platform=$this->platform($r);
        return compact('school','platform')+[
            'layout'=>$platform?'layouts.platform':'layouts.school',
            'prefix'=>($platform?'platform':'school').'.lesson-groups.',
            'params'=>$platform?['school_id'=>$school->id]:[],
        ];
    }

    private function validAssignments(School $school): Builder
    {
        return TeachingAssignments::active(TeachingAssignments::base($school))->where('v.evaluation_type','kcj');
    }

    private function available(School $school,?int $group=null): Builder
    {
        return $this->validAssignments($school)->whereNotExists(function($q)use($school,$group){
            $q->selectRaw('1')->from('lesson_group_members as gm')
                ->join('lesson_groups as lg',fn($j)=>$j->on('lg.id','=','gm.lesson_group_id')->on('lg.school_id','=','gm.school_id'))
                ->whereColumn('gm.student_subject_assignment_id','a.id')->where('gm.school_id',$school->id)
                ->whereNull('gm.ended_at')->whereNull('lg.archived_at');
            if ($group) $q->where('lg.id','!=',$group);
        });
    }

    private function matching(Builder $q,object $g): Builder
    {
        return $q->where('y.school_year',$g->school_year)->where('v.id',$g->education_subject_id)
            ->where('a.school_location_id',$g->school_location_id)
            ->where(fn($q)=>$q->where('a.teacher_user_id',$g->teacher_user_id)->orWhereExists(
                DB::table('lesson_groups as lg')->where('lg.id',$g->id)->where('lg.school_id',$g->school_id)
                    ->whereExists(TeachingAssignments::coSourceMatch('lg.id','lg.dko3_lesson_id','lg.education_subject_id','lg.school_year','lg.school_location_id'))->selectRaw('1')));
    }

    private function record(School $school,int $id,bool $lock=false): object
    {
        $q=DB::table('lesson_groups')->where('school_id',$school->id)->where('id',$id);
        if ($lock) $q->lockForUpdate();
        return $q->first()??abort(404);
    }

    public function index(Request $r)
    {
        $school=$this->school($r);$base=$this->base($r,$school);
        $f=$r->validate(['school_year'=>['nullable','regex:/^20[0-9]{2}-20[0-9]{2}$/D'],
            'q'=>['nullable','string','max:120'],'status'=>['nullable','in:active,archived,all'],
            'teacher_id'=>['nullable','integer','min:1'],'subject_id'=>['nullable','integer','min:1'],'location_id'=>['nullable','integer','min:1'],'sort'=>['nullable','in:subject,name,teacher,location,moment,count,status'],'direction'=>['nullable','in:asc,desc']]);
        $teacherId=$f['teacher_id']??null;$subjectId=$f['subject_id']??null;$locationId=$f['location_id']??null;
        if ($teacherId) abort_unless($school->users()->where('users.id',$teacherId)->exists(),404);
        if ($subjectId) EducationSubject::where('school_id',$school->id)->findOrFail($subjectId);
        if ($locationId) SchoolLocation::where('school_id',$school->id)->findOrFail($locationId);
        $filterTeachers=$school->users()->orderBy('last_name')->orderBy('first_name')->get();
        $filterSubjects=EducationSubject::where('school_id',$school->id)->where('evaluation_type','kcj')->orderBy('name')->get();
        $filterLocations=SchoolLocation::where('school_id',$school->id)->orderBy('name')->get();
        $years=StudentSchoolYear::where('school_id',$school->id)->pluck('school_year')
            ->merge(DB::table('lesson_groups')->where('school_id',$school->id)->pluck('school_year'))->unique()->sortDesc()->values();
        $year=$f['school_year']??$years->first()??'';
        $status=$f['status']??'active';$search=trim($f['q']??'');
        $sort=$f['sort']??'subject';$direction=$f['direction']??'asc';
        $q=DB::table('lesson_groups as g')
            ->join('education_subjects as v',fn($j)=>$j->on('v.id','=','g.education_subject_id')->on('v.school_id','=','g.school_id'))
            ->join('education_domains as d',fn($j)=>$j->on('d.id','=','v.education_domain_id')->on('d.school_id','=','g.school_id'))
            ->join('school_locations as l',fn($j)=>$j->on('l.id','=','g.school_location_id')->on('l.school_id','=','g.school_id'))
            ->leftJoin('school_user as m',fn($j)=>$j->on('m.user_id','=','g.teacher_user_id')->on('m.school_id','=','g.school_id'))
            ->leftJoin('users as t','t.id','=','m.user_id')->where('g.school_id',$school->id)
            ->when($year!=='',fn($q)=>$q->where('g.school_year',$year))
            ->when($teacherId,fn($q)=>$q->where(fn($q)=>$q->where('g.teacher_user_id',$teacherId)->orWhereIn('g.id',TeachingAssignments::memberships($school)->where('a.teacher_user_id',$teacherId)->select('lg.id'))))
            ->when($subjectId,fn($q)=>$q->where('g.education_subject_id',$subjectId))
            ->when($locationId,fn($q)=>$q->where('g.school_location_id',$locationId))
            ->when($status==='active',fn($q)=>$q->whereNull('g.archived_at'))
            ->when($status==='archived',fn($q)=>$q->whereNotNull('g.archived_at'));
        if ($search!=='') {
            $term='%'.addcslashes($search,'%_\\').'%';
            $q->where(fn($q)=>$q->where('g.name','like',$term)->orWhere('v.name','like',$term)
                ->orWhere('l.name','like',$term)->orWhere('t.last_name','like',$term)->orWhere('t.first_name','like',$term));
        }
        $q->select('g.*','v.name as subject_name','d.name as domain_name','l.name as location_name','t.first_name as teacher_first','t.last_name as teacher_last');
        if ($sort==='count') {
            $memberCounts=TeachingAssignments::memberships($school)->groupBy('lg.id')->selectRaw('lg.id as group_id, COUNT(DISTINCT s.id) as n');
            $q->leftJoinSub($memberCounts,'mc','mc.group_id','=','g.id')
                ->orderByRaw('CASE WHEN g.archived_at IS NOT NULL THEN 1 ELSE 0 END')
                ->orderByRaw('COALESCE(mc.n,0) '.$direction);
        } elseif ($sort==='moment') {
            $q->orderByRaw('CASE WHEN g.weekday IS NULL THEN 1 ELSE 0 END')->orderBy('g.weekday',$direction)->orderBy('g.starts_at',$direction);
        } elseif ($sort==='status') {
            $q->orderByRaw('CASE WHEN g.archived_at IS NULL THEN 0 ELSE 1 END '.$direction);
        } else {
            foreach(match($sort){'name'=>['g.name'],'teacher'=>['t.last_name','t.first_name'],'location'=>['l.name'],default=>['v.name','d.name']} as $column)
                $q->orderBy($column,$direction);
        }
        $groups=$q->orderBy('g.name')->orderBy('g.id')->paginate(50)->withQueryString();
        $counts=TeachingAssignments::memberships($school)->whereIn('lg.id',$groups->pluck('id'))
            ->groupBy('lg.id')->selectRaw('lg.id as group_id, COUNT(*) as n')->pluck('n','group_id');
        $pupilCounts=TeachingAssignments::memberships($school)->whereIn('lg.id',$groups->pluck('id'))->groupBy('lg.id')->selectRaw('lg.id as group_id, COUNT(DISTINCT s.id) as n')->pluck('n','group_id');
        $groupTeachers=TeachingAssignments::memberships($school)->whereIn('lg.id',$groups->pluck('id'))->get(['lg.id as group_id','a.teacher_user_id','t.first_name','t.last_name'])->groupBy('group_id');
        $sourceLessons=DB::table('dko3_lessons')->where('school_id',$school->id)->where('school_year',$year)->whereIn('id',$groups->pluck('dko3_lesson_id')->filter())->get()->keyBy('id');
        $recorded=DB::table('lesson_group_members')->where('school_id',$school->id)
            ->whereIn('lesson_group_id',$groups->pluck('id'))->whereNull('ended_at')
            ->groupBy('lesson_group_id')->selectRaw('lesson_group_id, COUNT(*) as n')->pluck('n','lesson_group_id');
        $proposals=$this->available($school)->when($year!=='',fn($q)=>$q->where('y.school_year',$year))
            ->when($teacherId,fn($q)=>$q->where('a.teacher_user_id',$teacherId))
            ->when($subjectId,fn($q)=>$q->where('v.id',$subjectId))
            ->when($locationId,fn($q)=>$q->where('a.school_location_id',$locationId))
            ->select('y.school_year','v.id as subject_id','v.name as subject_name','d.name as domain_name','a.teacher_user_id','a.school_location_id','l.name as location_name','t.first_name as teacher_first','t.last_name as teacher_last')
            ->selectRaw('COUNT(*) as n')
            ->groupBy('y.school_year','v.id','v.name','d.name','a.teacher_user_id','a.school_location_id','l.name','t.first_name','t.last_name')
            ->get();
        $proposalColumns=match($sort){'teacher'=>['teacher_last','teacher_first'],'location'=>['location_name'],'count'=>['n'],default=>['subject_name','domain_name']};
        $proposals=$proposals->sortBy(array_merge(array_map(fn($column)=>[$column,$direction],$proposalColumns),[['teacher_last','asc'],['teacher_first','asc'],['location_name','asc'],['school_year','asc'],['subject_id','asc'],['teacher_user_id','asc'],['school_location_id','asc']]))->values();
        $unassigned=$proposals->sum('n');
        // A stale membership must first be reviewed in its old group; do not
        // offer that assignment for a second group without explicit removal.
        $pending=TeachingAssignments::groupStatus($school,$this->validAssignments($school),'ungrouped')
            ->when($year!=='',fn($q)=>$q->where('y.school_year',$year))
            ->when($teacherId,fn($q)=>$q->where('a.teacher_user_id',$teacherId))
            ->when($subjectId,fn($q)=>$q->where('v.id',$subjectId))
            ->when($locationId,fn($q)=>$q->where('a.school_location_id',$locationId))
            ->count('a.id');
        $blocked=max(0,$pending-$unassigned);
        $schools=$base['platform']?School::orderByDesc('is_active')->orderBy('name')->get():collect();
        return response()->view('students.lesson-groups', $base+compact('groups','counts','recorded','proposals','unassigned','blocked','years','year','status','search','schools','teacherId','subjectId','locationId','filterTeachers','filterSubjects','filterLocations','sort','direction','sourceLessons','pupilCounts','groupTeachers'))
            ->header('Cache-Control','private, no-store');
    }

    private function validateMetadata(Request $r,bool $new): array
    {
        return $r->validate([
            'name'=>['required','string','max:150'],
            'school_year'=>[$new?'required':'nullable','regex:/^20[0-9]{2}-20[0-9]{2}$/D'],
            'education_subject_id'=>[$new?'required':'nullable','integer','min:1'],
            'teacher_user_id'=>[$new?'required':'nullable','integer','min:1'],
            'school_location_id'=>[$new?'required':'nullable','integer','min:1'],
            'weekday'=>['nullable','integer','between:1,7'],
            'starts_at'=>['nullable','required_with:ends_at','date_format:H:i'],
            'ends_at'=>['nullable','required_with:starts_at','date_format:H:i','after:starts_at'],
        ]);
    }

    private function metadata(array $data): array
    {
        return ['name'=>trim($data['name']),'weekday'=>$data['weekday']??null,'starts_at'=>$data['starts_at']??null,'ends_at'=>$data['ends_at']??null];
    }

    public function create(Request $r)
    {
        $school=$this->school($r,true);$base=$this->base($r,$school);
        $subjects=EducationSubject::where('school_id',$school->id)->where('is_active',true)->where('evaluation_type','kcj')
            ->whereHas('domain',fn($q)=>$q->where('school_id',$school->id)->where('is_active',true))->with('domain')->orderBy('name')->get();
        $teachers=$school->users()->where('users.is_active',true)->wherePivot('is_active',true)->wherePivotNull('dko3_hidden_at')->orderBy('last_name')->orderBy('first_name')->get();
        $locations=SchoolLocation::where('school_id',$school->id)->where('is_active',true)->orderBy('name')->get();
        $years=StudentSchoolYear::where('school_id',$school->id)->distinct()->orderByDesc('school_year')->pluck('school_year');
        return response()->view('students.lesson-group-form',$base+compact('subjects','teachers','locations','years'))->header('Cache-Control','private, no-store');
    }

    public function store(Request $r)
    {
        $school=$this->school($r,true);$data=$this->validateMetadata($r,true);
        [$start,$end]=array_map('intval',explode('-',$data['school_year']));
        if ($end!==$start+1) throw ValidationException::withMessages(['school_year'=>'Kies een opeenvolgend schooljaar.']);
        $id=DB::transaction(function()use($school,$data){
            DB::table('schools')->where('id',$school->id)->lockForUpdate()->first();
            EducationSubject::where('school_id',$school->id)->where('is_active',true)->where('evaluation_type','kcj')
                ->whereHas('domain',fn($q)=>$q->where('school_id',$school->id)->where('is_active',true))->findOrFail($data['education_subject_id']);
            SchoolLocation::where('school_id',$school->id)->where('is_active',true)->findOrFail($data['school_location_id']);
            abort_unless($school->users()->where('users.id',$data['teacher_user_id'])->where('users.is_active',true)->wherePivot('is_active',true)->wherePivotNull('dko3_hidden_at')->exists(),404);
            $id=DB::table('lesson_groups')->insertGetId($this->metadata($data)+[
                'school_id'=>$school->id,'school_year'=>$data['school_year'],'education_subject_id'=>$data['education_subject_id'],
                'teacher_user_id'=>$data['teacher_user_id'],'school_location_id'=>$data['school_location_id'],'created_at'=>now(),'updated_at'=>now(),
            ]);
            AccessAudit::record('lesson_group.created',$school,null,['group_id'=>$id]);
            return $id;
        });
        return $this->go($r,$school,$id,'Lesgroep aangemaakt. Selecteer nu de leerlingen die werkelijk samen les volgen.');
    }

    public function show(Request $r,int $group)
    {
        $school=$this->school($r);$base=$this->base($r,$school);$g=$this->record($school,$group);
        $sourceLesson=$g->dko3_lesson_id?DB::table('dko3_lessons')->where('school_id',$school->id)->where('school_year',$g->school_year)->where('id',$g->dko3_lesson_id)->first():null;
        $subject=EducationSubject::where('school_id',$school->id)->findOrFail($g->education_subject_id);
        $location=SchoolLocation::where('school_id',$school->id)->findOrFail($g->school_location_id);
        $teacher=$school->users()->where('users.id',$g->teacher_user_id)->first();
        $coTeachers=TeachingAssignments::memberships($school)->where('lg.id',$group)->get(['a.teacher_user_id','t.first_name','t.last_name'])->unique('teacher_user_id');
        $shared=DB::table('lesson_group_source_aliases')->where('school_id',$school->id)->where('lesson_group_id',$group)->exists();
        $eligible=$this->matching($this->available($school,$group),$g)->orderBy('s.last_name')->orderBy('s.first_name')->orderBy('a.grade_code')
            ->get(['a.id','a.grade_code','s.id as student_id','s.last_name','s.first_name','s.dko3_stamnummer','t.first_name as teacher_first','t.last_name as teacher_last']);
        $members=DB::table('lesson_group_members as gm')
            ->join('student_subject_assignments as a',fn($j)=>$j->on('a.id','=','gm.student_subject_assignment_id')->on('a.school_id','=','gm.school_id'))
            ->join('student_subject_enrollments as e',fn($j)=>$j->on('e.id','=','a.student_subject_enrollment_id')->on('e.school_id','=','gm.school_id'))
            ->join('student_school_years as y',fn($j)=>$j->on('y.id','=','e.student_school_year_id')->on('y.school_id','=','gm.school_id'))
            ->join('students as s',fn($j)=>$j->on('s.id','=','y.student_id')->on('s.school_id','=','gm.school_id'))
            ->where('gm.school_id',$school->id)->where('gm.lesson_group_id',$group)
            ->orderBy('s.last_name')->orderBy('s.first_name')
            ->get(['gm.*','a.grade_code','a.ended_at as assignment_ended','s.last_name','s.first_name','s.dko3_stamnummer','s.id as student_id','s.deleted_at as student_deleted']);
        $selected=$members->whereNull('ended_at')->pluck('student_subject_assignment_id')->map(fn($id)=>(int)$id)->all();
        $rosterHash=$this->rosterHash($selected);
        $addOpen=false;$search='';$pupils=collect();$plan=null;
        if(!$g->archived_at && $school->is_active){
            $f=$r->validate(['add_student'=>['nullable','in:1'],'q'=>['nullable','string','max:120'],'student_id'=>['nullable','integer','min:1']]);
            $addOpen=isset($f['add_student']) || isset($f['q']) || isset($f['student_id']);
            if($addOpen) {
                $search=trim($f['q']??'');
                if(mb_strlen($search)>=2){
                    $q=\App\Models\Student::where('school_id',$school->id)->where('is_active',true);
                    foreach(preg_split('/[\s,]+/u',$search,-1,PREG_SPLIT_NO_EMPTY) as $term){
                        $like='%'.addcslashes($term,'%_\\').'%';
                        $q->where(fn($q)=>$q->where('first_name','like',$like)->orWhere('last_name','like',$like)->orWhere('dko3_stamnummer','like',$like));
                    }
                    $pupils=$q->orderBy('last_name')->orderBy('first_name')->limit(50)->get();
                }
                if(isset($f['student_id']))$plan=$this->addPlan($school,$g,$f['student_id']);
            }
        }
        return response()->view('students.lesson-group-detail',$base+compact('g','subject','location','teacher','eligible','members','selected','sourceLesson','coTeachers','shared','rosterHash','addOpen','search','pupils','plan'))->header('Cache-Control','private, no-store');
    }

    private function addPlan(School $school,object $g,int $studentId): array
    {
        $student=\App\Models\Student::where('school_id',$school->id)->where('is_active',true)->findOrFail($studentId);
        $year=StudentSchoolYear::where('school_id',$school->id)->where('student_id',$studentId)->where('school_year',$g->school_year)->first();
        $matches=$this->matching($this->validAssignments($school),$g)->where('s.id',$studentId)->orderBy('a.id')
            ->get(['a.id','a.grade_code','a.teacher_user_id','t.first_name','t.last_name']);
        $members=DB::table('lesson_group_members as gm')->join('lesson_groups as lg',fn($j)=>$j->on('lg.id','=','gm.lesson_group_id')->on('lg.school_id','=','gm.school_id'))
            ->where('gm.school_id',$school->id)->whereIn('gm.student_subject_assignment_id',$matches->pluck('id'))->whereNull('gm.ended_at')->whereNull('lg.archived_at')
            ->orderBy('gm.id')->get(['gm.id','gm.student_subject_assignment_id','lg.id as group_id','lg.name','lg.school_year','lg.education_subject_id','lg.teacher_user_id','lg.school_location_id']);
        $hash=hash('sha256',json_encode([$g,$student->id,$year?->id,$year?->status,$matches,$members],JSON_THROW_ON_ERROR));
        return compact('student','year','matches','members','hash');
    }

    /** Retain old bookmarks, but always use the inline panel on the group detail. */
    public function addStudent(Request $r,int $group)
    {
        $school=$this->school($r,true);$g=$this->record($school,$group);abort_if($g->archived_at,409);
        $f=$r->validate(['q'=>['nullable','string','max:120'],'student_id'=>['nullable','integer','min:1']]);
        $base=$this->base($r,$school);
        return redirect()->to(route($base['prefix'].'show',$base['params']+['group'=>$group,'add_student'=>1]+$f).'#lg-add-student');
    }

    public function storeStudent(Request $r,int $group,\App\Support\SubjectAssignmentManager $manager)
    {
        $school=$this->school($r,true);
        $f=$r->validate(['student_id'=>['required','integer','min:1'],'hash'=>['required','string','size:64'],'assignment_id'=>['nullable','integer','min:1'],
            'grade_code'=>['nullable','regex:/^[1-4CS]\.[1-9]$/iD'],'confirm'=>['required','accepted'],'move'=>['sometimes','accepted'],'create_assignment'=>['sometimes','accepted']]);
        DB::transaction(function()use($school,$group,$f,$manager){
            $locked=School::whereKey($school->id)->lockForUpdate()->firstOrFail();abort_unless($locked->is_active,403);
            $g=$this->record($locked,$group,true);abort_if($g->archived_at,409);
            $plan=$this->addPlan($locked,$g,$f['student_id']);
            if(!hash_equals($plan['hash'],$f['hash']))throw ValidationException::withMessages(['student_id'=>'De gegevens zijn gewijzigd. Kies de leerling opnieuw.']);
            if(!$plan['year'] || $plan['year']->status!=='enrolled')throw ValidationException::withMessages(['student_id'=>'Deze leerling heeft geen actieve inschrijving voor dit schooljaar.']);
            if(isset($f['assignment_id'])){
                $assignment=$plan['matches']->firstWhere('id',(int)$f['assignment_id']);
                abort_unless($assignment,404);$id=$assignment->id;
            }else{
                if(empty($f['create_assignment']) || empty($f['grade_code']) || $plan['matches']->isNotEmpty())throw ValidationException::withMessages(['grade_code'=>'Kies een bestaande passende toewijzing of bevestig de nieuwe toewijzing met een leerjaar.']);
                abort_unless(EducationSubject::where('school_id',$locked->id)->where('id',$g->education_subject_id)->where('evaluation_type','kcj')->where('is_active',true)->exists(),409);
                $assignment=$manager->save($locked,['student_school_year_id'=>$plan['year']->id,'subject_id'=>$g->education_subject_id,
                    'teacher_id'=>$g->teacher_user_id,'location_id'=>$g->school_location_id,'grade_code'=>$f['grade_code']]);
                $id=$assignment->id;
            }
            $other=$plan['members']->where('student_subject_assignment_id',$id)->where('group_id','!=',$group);
            if($other->isNotEmpty() && empty($f['move']))throw ValidationException::withMessages(['move'=>'Bevestig de verplaatsing uit de getoonde groep.']);
            foreach($other as $member){
                if($member->school_year!==$g->school_year || (int)$member->education_subject_id!==(int)$g->education_subject_id || (int)$member->school_location_id!==(int)$g->school_location_id)
                    throw ValidationException::withMessages(['move'=>'De bestaande groep wijkt af. Controleer eerst de groepsindeling.']);
                DB::table('lesson_group_members')->where('school_id',$locked->id)->where('id',$member->id)->update(['ended_at'=>now(),'updated_at'=>now()]);
                AccessAudit::record('lesson_group.member_ended',$locked,null,['group_id'=>$member->group_id,'assignment_id'=>$id,'moved_to_group_id'=>$group]);
            }
            if(!$this->matching($this->available($locked,$group),$g)->where('a.id',$id)->exists())throw ValidationException::withMessages(['student_id'=>'De vaktoewijzing past niet bij deze lesgroep.']);
            $existing=DB::table('lesson_group_members')->where('school_id',$locked->id)->where('lesson_group_id',$group)->where('student_subject_assignment_id',$id)->first();
            if($existing && !$existing->ended_at)return;
            if($existing)DB::table('lesson_group_members')->where('school_id',$locked->id)->where('id',$existing->id)->update(['ended_at'=>null,'updated_at'=>now()]);
            else DB::table('lesson_group_members')->insert(['school_id'=>$locked->id,'lesson_group_id'=>$group,'student_subject_assignment_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);
            AccessAudit::record('lesson_group.member_added',$locked,null,['group_id'=>$group,'assignment_id'=>$id]);
        });
        return $this->go($r,$school,$group,'Leerling toegevoegd aan de lesgroep.');
    }

    public function update(Request $r,int $group)
    {
        $school=$this->school($r,true);$data=$this->validateMetadata($r,false);
        DB::transaction(function()use($school,$group,$data){
            DB::table('schools')->where('id',$school->id)->lockForUpdate()->first();
            $g=$this->record($school,$group,true);abort_if($g->archived_at,409);
            DB::table('lesson_groups')->where('school_id',$school->id)->where('id',$group)->update($this->metadata($data)+['updated_at'=>now()]);
            AccessAudit::record('lesson_group.updated',$school,null,['group_id'=>$group]);
        });
        return $this->go($r,$school,$group,'Groepsgegevens bijgewerkt.');
    }

    private function rosterHash(array $ids): string
    {
        $ids=array_map('intval',$ids);sort($ids,SORT_NUMERIC);
        return hash('sha256',json_encode($ids,JSON_THROW_ON_ERROR));
    }

    public function roster(Request $r,int $group)
    {
        $school=$this->school($r,true);
        $data=$r->validate(['assignment_ids'=>['nullable','array','max:1000'],'assignment_ids.*'=>['required','integer','min:1','distinct'],'roster_hash'=>['nullable','string','size:64'],'confirm'=>['required','accepted']]);
        $ids=array_map('intval',$data['assignment_ids']??[]);
        DB::transaction(function()use($school,$group,$ids,$data){
            DB::table('schools')->where('id',$school->id)->lockForUpdate()->first();
            $g=$this->record($school,$group,true);abort_if($g->archived_at,409);
            $eligible=$this->matching($this->available($school,$group),$g)->whereIn('a.id',$ids)->pluck('a.id')->map(fn($id)=>(int)$id)->all();
            if (count($eligible)!==count($ids)) throw ValidationException::withMessages(['assignment_ids'=>'Een leerlingtoewijzing is niet meer beschikbaar, hoort niet bij deze groep of zit al in een andere actieve groep. Vernieuw de pagina.']);
            $existing=DB::table('lesson_group_members')->where('school_id',$school->id)->where('lesson_group_id',$group)->get()->keyBy('student_subject_assignment_id');
            if(isset($data['roster_hash']) && !hash_equals($this->rosterHash($existing->whereNull('ended_at')->pluck('student_subject_assignment_id')->all()),$data['roster_hash']))
                throw ValidationException::withMessages(['assignment_ids'=>'De groepssamenstelling is ondertussen gewijzigd. Vernieuw de pagina.']);
            foreach ($existing as $id=>$member) {
                if (!$member->ended_at && !in_array((int)$id,$ids,true)) {
                    DB::table('lesson_group_members')->where('id',$member->id)->update(['ended_at'=>now(),'updated_at'=>now()]);
                    AccessAudit::record('lesson_group.member_ended',$school,null,['group_id'=>$group,'assignment_id'=>$id]);
                }
            }
            foreach ($ids as $id) {
                $member=$existing->get($id);
                if ($member && !$member->ended_at) continue;
                if ($member) DB::table('lesson_group_members')->where('id',$member->id)->update(['ended_at'=>null,'updated_at'=>now()]);
                else DB::table('lesson_group_members')->insert(['school_id'=>$school->id,'lesson_group_id'=>$group,'student_subject_assignment_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);
                AccessAudit::record('lesson_group.member_added',$school,null,['group_id'=>$group,'assignment_id'=>$id]);
            }
        });
        return $this->go($r,$school,$group,'Leerlingen van deze lesgroep opgeslagen.');
    }

    public function archive(Request $r,int $group)
    {
        $school=$this->school($r,true);$r->validate(['confirm'=>['required','accepted']]);
        DB::transaction(function()use($school,$group){
            DB::table('schools')->where('id',$school->id)->lockForUpdate()->first();
            $g=$this->record($school,$group,true);abort_if($g->archived_at,409);
            DB::table('lesson_groups')->where('school_id',$school->id)->where('id',$group)->update(['archived_at'=>now(),'updated_at'=>now()]);
            \App\Support\TeachingDelegations::revokeSource($school,'group_id',$group,'group_archived');
            AccessAudit::record('lesson_group.archived',$school,null,['group_id'=>$group]);
        });
        return $this->go($r,$school,$group,'Lesgroep gearchiveerd. De vaktoewijzingen en groepshistoriek blijven behouden.');
    }

    private function go(Request $r,School $school,int $id,string $message)
    {
        $base=$this->base($r,$school);
        return redirect()->route($base['prefix'].'show',$base['params']+['group'=>$id])->with('success',$message);
    }
}
