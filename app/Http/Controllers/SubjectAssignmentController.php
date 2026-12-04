<?php

namespace App\Http\Controllers;

use App\Models\{School,SchoolLocation,EducationDomain,EducationSubject,StudentSchoolYear};
use App\Support\{AccessAudit,SchoolAccess};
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
            'status'=>['nullable',Rule::in(['all','active','attention'])],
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
            'grade_code'=>'','type'=>'','status'=>'all','sort'=>'student','direction'=>'asc','per_page'=>50],array_filter($f,fn ($v)=>$v!==null));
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
        return $q->whereNull('s.deleted_at')->where('s.is_active',true)->where('y.status','enrolled')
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
            'a.id','a.grade_code','y.school_year','y.status as year_status','s.id as student_id','s.dko3_stamnummer',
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
        $canExport=$platform||SchoolAccess::allows($r->user(),$school,'reports.export');
        return response()->view('students.assignments',compact('school','platform','schools','f','stats','rows','years','domains','subjects','locations','teachers','grades','canExport')+
            ['layout'=>$platform?'layouts.platform':'layouts.school','prefix'=>$platform?'platform.assignments.':'school.assignments.'])
            ->header('Cache-Control','private, no-store');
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
