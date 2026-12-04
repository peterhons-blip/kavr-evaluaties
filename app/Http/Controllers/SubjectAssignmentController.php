<?php

namespace App\Http\Controllers;

use App\Models\{School,SchoolLocation,EducationDomain,EducationSubject,StudentSchoolYear,StudentSubjectAssignment};
use App\Support\{AccessAudit,SchoolAccess,SubjectAssignmentManager};
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SubjectAssignmentController extends Controller
{
    private function platform(Request $r): bool
    {
        return $r->routeIs('platform.assignments.*');
    }

    private function school(Request $r): School
    {
        if ($this->platform($r)) {
            abort_unless($r->user()?->is_active && $r->user()->isPlatformAdmin(),403);
            return $r->filled('school_id') ? School::findOrFail($r->input('school_id'))
                : School::orderByDesc('is_active')->orderBy('name')->firstOrFail();
        }
        $school=School::findOrFail($r->session()->get('active_school_id'));
        // Academy-wide list is for administration, not the future teacher's own-class view.
        abort_unless(SchoolAccess::allows($r->user(),$school,'students.manage') &&
            (SchoolAccess::allows($r->user(),$school,'groups.manage') || SchoolAccess::allows($r->user(),$school,'school.settings')),403);
        return $school;
    }

    private function filters(Request $r,School $school): array
    {
        $f=$r->validate([
            'q'=>['nullable','string','max:120'],
            'school_year'=>['nullable','regex:/^20[0-9]{2}-20[0-9]{2}$/D'],
            'domain_id'=>['nullable','integer','min:1'],
            'subject_id'=>['nullable','integer','min:1'],
            'teacher_id'=>['nullable','integer','min:1'],
            'location_id'=>['nullable','integer','min:1'],
            'grade_code'=>['nullable','string','max:20'],
            'type'=>['nullable',Rule::in(['icj','kcj'])],
            'status'=>['nullable',Rule::in(['all','active','attention','ended','current'])],
            'sort'=>['nullable',Rule::in(['student','domain','subject','grade','teacher','location','type','year'])],
            'direction'=>['nullable',Rule::in(['asc','desc'])],
            'per_page'=>['nullable',Rule::in([25,50,100])],
        ]);
        $schoolId=$school->id;
        foreach (['domain_id'=>EducationDomain::class,'subject_id'=>EducationSubject::class,'location_id'=>SchoolLocation::class] as $key=>$class) {
            if (!empty($f[$key])) $class::where('school_id',$schoolId)->findOrFail($f[$key]);
        }
        if (!empty($f['teacher_id'])) abort_unless($school->users()->where('users.id',$f['teacher_id'])->exists(),404);
        // Missing year means default to the most recent registered year; "all" is explicit via separate reset.
        if (!$r->has('school_year')) $f['school_year']=StudentSchoolYear::where('school_id',$schoolId)->max('school_year')??'';
        return array_replace(['q'=>'','school_year'=>'','domain_id'=>'','subject_id'=>'','teacher_id'=>'','location_id'=>'',
            'grade_code'=>'','type'=>'','status'=>'current','sort'=>'student','direction'=>'asc','per_page'=>50],array_filter($f,fn ($v)=>$v!==null));
    }

    private function baseQuery(School $school): Builder
    {
        return DB::table('student_subject_assignments as a')
            ->join('student_subject_enrollments as e',fn ($j)=>$j->on('e.id','=','a.student_subject_enrollment_id')->on('e.school_id','=','a.school_id'))
            ->join('student_school_years as y',fn ($j)=>$j->on('y.id','=','e.student_school_year_id')->on('y.school_id','=','a.school_id'))
            ->join('students as s',fn ($j)=>$j->on('s.id','=','y.student_id')->on('s.school_id','=','a.school_id'))
            ->join('education_subjects as v',fn ($j)=>$j->on('v.id','=','e.education_subject_id')->on('v.school_id','=','a.school_id'))
            ->join('education_domains as d',fn ($j)=>$j->on('d.id','=','v.education_domain_id')->on('d.school_id','=','a.school_id'))
            ->leftJoin('school_locations as l',fn ($j)=>$j->on('l.id','=','a.school_location_id')->on('l.school_id','=','a.school_id'))
            ->leftJoin('school_user as m',fn ($j)=>$j->on('m.user_id','=','a.teacher_user_id')->on('m.school_id','=','a.school_id'))
            ->leftJoin('users as t','t.id','=','m.user_id')
            ->where('a.school_id',$school->id);
    }

    private function active(Builder $q): Builder
    {
        return $q->whereNull('a.ended_at')->whereNull('s.deleted_at')->where('s.is_active',true)->where('y.status','enrolled')
            ->where('e.is_active',true)->where('v.is_active',true)->where('d.is_active',true)
            ->where('l.is_active',true)->where('m.is_active',true)->whereNull('m.dko3_hidden_at')->where('t.is_active',true);
    }

    private function query(School $school,array $f): Builder
    {
        $q=$this->baseQuery($school);
        foreach (['school_year'=>'y.school_year','domain_id'=>'d.id','subject_id'=>'v.id','teacher_id'=>'m.user_id',
            'location_id'=>'l.id','grade_code'=>'a.grade_code','type'=>'v.evaluation_type'] as $key=>$column) {
            if ($f[$key]!=='') $q->where($column,$f[$key]);
        }
        $terms=preg_split('/[\s,]+/u',trim($f['q']),-1,PREG_SPLIT_NO_EMPTY);
        foreach ($terms as $term) {
            $like='%'.addcslashes($term,'%_\\').'%';
            $q->where(fn ($n)=>$n->where('s.first_name','like',$like)->orWhere('s.last_name','like',$like)
                ->orWhere('s.dko3_stamnummer','like',$like)->orWhere('v.name','like',$like)
                ->orWhere('v.discipline','like',$like)->orWhere('d.name','like',$like)
                ->orWhere('t.first_name','like',$like)->orWhere('t.last_name','like',$like)->orWhere('l.name','like',$like));
        }
        if ($f['status']==='ended') $q->whereNotNull('a.ended_at');
        if (in_array($f['status'],['current','attention'],true)) $q->whereNull('a.ended_at');
        if ($f['status']==='active') $this->active($q);
        if ($f['status']==='attention') {
            $q->where(fn ($n)=>$n->whereNotNull('s.deleted_at')->orWhere('s.is_active',false)
                ->orWhere('y.status','!=','enrolled')->orWhere('e.is_active',false)->orWhere('v.is_active',false)
                ->orWhere('d.is_active',false)->orWhereNull('l.id')->orWhere('l.is_active',false)
                ->orWhereNull('m.user_id')->orWhere('m.is_active',false)->orWhereNotNull('m.dko3_hidden_at')
                ->orWhereNull('t.id')->orWhere('t.is_active',false));
        }
        return $q;
    }

    private function rows(Builder $q,array $f): Builder
    {
        $sorts=['student'=>['s.last_name','s.first_name'],'domain'=>['d.name'],'subject'=>['v.name','v.discipline'],
            'grade'=>['a.grade_code'],'teacher'=>['t.last_name','t.first_name'],'location'=>['l.name'],
            'type'=>['v.evaluation_type'],'year'=>['y.school_year']];
        foreach ($sorts[$f['sort']] as $column) $q->orderBy($column,$f['direction']);
        return $q->orderBy('s.last_name')->orderBy('s.first_name')->orderBy('a.id')->select([
            'a.id','a.grade_code','a.ended_at','a.manually_managed','a.teacher_user_id','a.school_location_id','v.id as subject_id','y.id as student_school_year_id','y.school_year','y.status as year_status','s.id as student_id','s.dko3_stamnummer',
            's.last_name as student_last','s.first_name as student_first','s.deleted_at as student_deleted','s.is_active as student_active',
            'e.is_active as enrollment_active','v.name as subject_name','v.discipline','v.evaluation_type','v.is_active as subject_active',
            'd.name as domain_name','d.is_active as domain_active','l.name as location_name','l.is_active as location_active',
            't.last_name as teacher_last','t.first_name as teacher_first','t.is_active as teacher_active',
            'm.is_active as member_active','m.dko3_hidden_at as member_hidden',
        ]);
    }

    public static function issue(object $row): string
    {
        $issues=[];
        if ($row->ended_at) return 'Beëindigd';
        if ($row->student_deleted || !$row->student_active) $issues[]='Leerling inactief/verwijderd';
        if ($row->year_status!=='enrolled') $issues[]='Schooljaar afgesloten';
        if (!$row->enrollment_active) $issues[]='Vakinschrijving inactief';
        if (!$row->subject_active || !$row->domain_active) $issues[]='Vak/domein inactief';
        if (!$row->teacher_active || !$row->member_active || $row->member_hidden) $issues[]='Leerkracht niet actief/beschikbaar';
        if (!$row->location_active) $issues[]='Vestiging niet actief/beschikbaar';
        return implode(' · ',$issues);
    }

    public function index(Request $r)
    {
        $school=$this->school($r);$f=$this->filters($r,$school);$query=$this->query($school,$f);
        $stats=[
            'assignments'=>(clone $query)->count(),
            'students'=>(clone $query)->distinct()->count('s.id'),
            'teachers'=>(clone $query)->distinct()->count('t.id'),
            'locations'=>(clone $query)->distinct()->count('l.id'),
        ];
        $rows=$this->rows(clone $query,$f)->paginate((int)$f['per_page'])->withQueryString();
        $platform=$this->platform($r);
        $schools=$platform?School::orderByDesc('is_active')->orderBy('name')->get():collect();
        $years=StudentSchoolYear::where('school_id',$school->id)->distinct()->orderByDesc('school_year')->pluck('school_year');
        $domains=EducationDomain::where('school_id',$school->id)->orderBy('name')->get();
        $subjects=EducationSubject::where('school_id',$school->id)->orderBy('name')->get();
        $locations=SchoolLocation::where('school_id',$school->id)->orderBy('name')->get();
        $teachers=$school->users()->whereIn('users.id',$this->baseQuery($school)->select('a.teacher_user_id'))->orderBy('last_name')->orderBy('first_name')->get();
        $grades=$this->baseQuery($school)->distinct()->orderBy('a.grade_code')->pluck('a.grade_code')->filter()->values();
        $activeTeachers=$school->users()->where('users.is_active',true)->wherePivot('is_active',true)->wherePivotNull('dko3_hidden_at')->orderBy('last_name')->orderBy('first_name')->get();
        $canExport=$platform||SchoolAccess::allows($r->user(),$school,'reports.export');
        return response()->view('students.assignments',compact('school','platform','schools','f','stats','rows','years','domains','subjects','locations','teachers','grades','canExport','activeTeachers')+
            ['layout'=>$platform?'layouts.platform':'layouts.school','prefix'=>$platform?'platform.assignments.':'school.assignments.'])
            ->header('Cache-Control','private, no-store');
    }

    private function redirectList(Request $r,School $school,string $message)
    {
        return redirect()->route(($this->platform($r)?'platform':'school').'.assignments.index',
            $this->platform($r)?['school_id'=>$school->id]:[])->with('success',$message);
    }

    private function writeSchool(Request $r): School
    {
        if ($this->platform($r)) abort_unless($r->filled('school_id'),404);
        $school=$this->school($r);abort_unless($school->is_active,403);
        return $school;
    }

    private function validated(Request $r,bool $creating): array
    {
        return $r->validate([
            'student_school_year_id'=>[$creating?'required':'nullable','integer','min:1'],
            'subject_id'=>['required','integer','min:1'],'teacher_id'=>['required','integer','min:1'],
            'location_id'=>['required','integer','min:1'],
            'grade_code'=>['required','regex:/^[1-4CS]\.[1-9]$/iD'],
            'restore_ended'=>['nullable','boolean'],
            'confirm'=>['required','accepted'],
        ]);
    }

    public function form(Request $r,?int $assignment=null)
    {
        $school=$this->writeSchool($r);
        $row=$assignment?$this->rows($this->baseQuery($school)->where('a.id',$assignment),['sort'=>'student','direction'=>'asc'])->first():null;
        if ($assignment && !$row) abort(404);
        $duplicate=$r->boolean('duplicate');
        $platform=$this->platform($r);
        $prefix=($platform?'platform':'school').'.assignments.';
        $students=DB::table('student_school_years as y')->join('students as s',fn($j)=>$j->on('s.id','=','y.student_id')->on('s.school_id','=','y.school_id'))
            ->where('y.school_id',$school->id)->where('y.status','enrolled')->whereNull('s.deleted_at')->where('s.is_active',true)
            ->orderByDesc('y.school_year')->orderBy('s.last_name')->orderBy('s.first_name')
            ->get(['y.id','y.school_year','s.last_name','s.first_name','s.dko3_stamnummer']);
        $subjects=EducationSubject::where('school_id',$school->id)->where('is_active',true)
            ->whereHas('domain',fn($q)=>$q->where('school_id',$school->id)->where('is_active',true))->with('domain')->orderBy('name')->get();
        $teachers=$school->users()->where('users.is_active',true)->wherePivot('is_active',true)->wherePivotNull('dko3_hidden_at')->orderBy('last_name')->orderBy('first_name')->get();
        $locations=SchoolLocation::where('school_id',$school->id)->where('is_active',true)->orderBy('name')->get();
        $events=$row?DB::table('student_subject_assignment_events as ev')->leftJoin('users as u','u.id','=','ev.actor_id')
            ->where('ev.school_id',$school->id)->where('ev.assignment_id',$row->id)->orderByDesc('ev.id')
            ->get(['ev.*','u.name as actor_name']):collect();
        return response()->view('students.assignment-form',compact('school','row','duplicate','platform','prefix','students','subjects','teachers','locations','events')+
            ['layout'=>$platform?'layouts.platform':'layouts.school'])->header('Cache-Control','private, no-store');
    }

    public function store(Request $r,SubjectAssignmentManager $manager)
    {
        $school=$this->writeSchool($r);$data=$this->validated($r,true);
        DB::transaction(function()use($school,$data,$manager){
            DB::table('schools')->where('id',$school->id)->lockForUpdate()->first();
            $manager->save($school,$data);
        });
        return $this->redirectList($r,$school,'Vaktoewijzing opgeslagen.');
    }

    public function update(Request $r,int $assignment,SubjectAssignmentManager $manager)
    {
        $school=$this->writeSchool($r);$data=$this->validated($r,false);
        DB::transaction(function()use($school,$assignment,$data,$manager){
            DB::table('schools')->where('id',$school->id)->lockForUpdate()->first();
            $record=StudentSubjectAssignment::where('school_id',$school->id)->lockForUpdate()->findOrFail($assignment);
            $manager->save($school,$data,$record);
        });
        return $this->redirectList($r,$school,'Vaktoewijzing bijgewerkt. De vorige koppeling blijft in de historiek.');
    }

    public function bulk(Request $r,SubjectAssignmentManager $manager)
    {
        $school=$this->writeSchool($r);
        $data=$r->validate([
            'assignment_ids'=>['required','array','min:1','max:100'],
            'assignment_ids.*'=>['required','integer','distinct','min:1'],
            'action'=>['required','in:end,teacher,location'],
            'teacher_id'=>['required_if:action,teacher','nullable','integer','min:1'],
            'location_id'=>['required_if:action,location','nullable','integer','min:1'],
            'confirm'=>['required','accepted'],
        ]);
        DB::transaction(function()use($school,$data,$manager){
            DB::table('schools')->where('id',$school->id)->lockForUpdate()->first();
            $records=StudentSubjectAssignment::where('school_id',$school->id)->whereIn('id',$data['assignment_ids'])->lockForUpdate()->get();
            abort_unless($records->count()===count($data['assignment_ids']),404);
            foreach($records as $record){
                if ($data['action']==='end') {$manager->end($school,$record);continue;}
                $enrollment=\App\Models\StudentSubjectEnrollment::where('school_id',$school->id)->findOrFail($record->student_subject_enrollment_id);
                $manager->save($school,[
                    'subject_id'=>$enrollment->education_subject_id,'grade_code'=>$record->grade_code,
                    'teacher_id'=>$data['action']==='teacher'?$data['teacher_id']:$record->teacher_user_id,
                    'location_id'=>$data['action']==='location'?$data['location_id']:$record->school_location_id,
                ],$record);
            }
        });
        return $this->redirectList($r,$school,count($data['assignment_ids']).' vaktoewijzingen verwerkt.');
    }

    public function export(Request $r)
    {
        $school=$this->school($r);
        abort_unless($this->platform($r)||SchoolAccess::allows($r->user(),$school,'reports.export'),403);
        $f=$this->filters($r,$school);
        $query=$this->rows($this->query($school,$f),$f);
        AccessAudit::record('student.assignments.exported',$school,null,['school_year'=>$f['school_year']?:'all']);
        return response()->streamDownload(function () use ($query) {
            $out=fopen('php://output','wb');
            fwrite($out,"\xEF\xBB\xBF");
            $safe=fn ($v)=>preg_match('/^[\s]*[=+\-@]|\A[\t\r\n]/u',(string)$v)?"'".$v:(string)$v;
            fputcsv($out,['Schooljaar','Stamnummer','Familienaam','Voornaam','Domein','Vak','Discipline','Graad','Leerkracht','Vestiging','Type','Controle'],';','"','');
            foreach ($query->cursor() as $row) {
                fputcsv($out,array_map($safe,[$row->school_year,$row->dko3_stamnummer,$row->student_last,$row->student_first,$row->domain_name,$row->subject_name,$row->discipline,$row->grade_code,
                    trim(($row->teacher_last??'').' '.($row->teacher_first??'')),$row->location_name,strtoupper($row->evaluation_type),self::issue($row)?:'In orde']),';','"','');
            }
            fclose($out);
        },'vaktoewijzingen-'.$school->id.'-'.now()->format('Ymd').'.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
    }
}
