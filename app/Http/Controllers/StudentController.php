<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Models\Student;
use App\Models\StudentSchoolYear;
use App\Models\StudentProgramEnrollment;
use App\Models\StudentSubjectEnrollment;
use App\Models\EducationSubject;
use App\Models\EducationDomain;
use App\Models\EducationGradeYear;
use App\Models\SchoolLocation;
use App\Support\AccessAudit;
use App\Support\Dko3StudentSpreadsheet;
use App\Support\SchoolAccess;
use App\Support\SubjectAssignmentManager;
use App\Support\SubjectGradeYears;
use App\Models\StudentSubjectAssignment;
use App\Models\EducationDomainGrade;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StudentController extends Controller
{
    private function isPlatform(Request $request): bool
    {
        return $request->routeIs('platform.students.*');
    }

    private function school(Request $request, string $permission): School
    {
        if ($this->isPlatform($request)) {
            abort_unless($request->user()?->is_active && $request->user()->isPlatformAdmin(), 403);
            $schoolId = $request->input('school_id');
            if (!$schoolId && $request->routeIs('platform.students.index')) {
                return School::orderByDesc('is_active')->orderBy('name')->firstOrFail();
            }
            return School::findOrFail($schoolId);
        }
        $school = School::findOrFail($request->session()->get('active_school_id'));
        abort_unless(SchoolAccess::allows($request->user(), $school, $permission), 403);
        return $school;
    }

    private function base(Request $request, School $school): array
    {
        return [
            'school' => $school,
            'platform' => $this->isPlatform($request),
            'layout' => $this->isPlatform($request) ? 'layouts.platform' : 'layouts.school',
        ];
    }

    private function routeName(Request $request, string $action): string
    {
        return ($this->isPlatform($request) ? 'platform.students.' : 'school.students.').$action;
    }

    private function params(Request $request, School $school, array $more = []): array
    {
        return $this->isPlatform($request) ? (['school_id' => $school->id] + $more) : $more;
    }

    public function index(Request $request): View|RedirectResponse
    {
        $school = $this->school($request, 'students.view');
        if (!$this->isPlatform($request) && !SchoolAccess::allows($request->user(),$school,'students.manage')) {
            abort_unless(\App\Support\TeachingAccess::eligible($request->user(),$school),403);
            return redirect()->route('school.my-teaching.index',['view'=>'students']);
        }
        $query = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'all', 'deleted'])],
            'school_year' => ['nullable', 'regex:/^20[0-9]{2}-20[0-9]{2}$/'],
            'location_id' => ['nullable', 'integer'],
            'domain_id' => ['nullable', 'regex:/^(?:[1-9][0-9]*|none)$/D'],
            'domain_ids' => ['nullable','array','max:100'],
            'domain_ids.*' => ['required','distinct','regex:/^(?:[1-9][0-9]*|none)$/D'],
            'sort' => ['nullable', Rule::in(['number','last_name','first_name','status','domain','school_year'])],
            'direction' => ['nullable', Rule::in(['asc','desc'])],
            'per_page' => ['nullable', Rule::in([25,50,100])],
        ]);
        $search = trim($query['q'] ?? '');
        $status = $query['status'] ?? 'all';
        $schoolYearFilter = $query['school_year'] ?? '';
        $locationId = $query['location_id'] ?? null;
        $selectedDomains = array_map('strval', $query['domain_ids'] ?? (isset($query['domain_id']) ? [$query['domain_id']] : []));
        $includeUnassigned = in_array('none', $selectedDomains, true);
        $domainIds = array_values(array_filter($selectedDomains, fn ($id) => $id !== 'none'));
        $sort = $query['sort'] ?? 'last_name';
        $direction = $query['direction'] ?? 'asc';
        $perPage = (int) ($query['per_page'] ?? 50);
        if ($locationId !== null) SchoolLocation::where('school_id', $school->id)->findOrFail($locationId);
        if ($domainIds) abort_unless(EducationDomain::where('school_id', $school->id)->whereIn('id', $domainIds)->count() === count($domainIds), 404);
        $domainEnrollments = fn ($q) => $q->where('student_domain_enrollments.school_id', $school->id)
            ->where('is_active', true)
            ->whereHas('domain', fn ($d) => $d->where('school_id', $school->id));
        $domainYears = fn ($q) => $q->where('student_school_years.school_id', $school->id)
            ->when($schoolYearFilter !== '', fn ($y) => $y->where('school_year', $schoolYearFilter));
        $students = Student::query()
            ->when($status === 'deleted', fn ($q) => $q->onlyTrashed())
            ->with(['schoolYears' => fn ($q) => $q->orderByDesc('school_year')->with(['subjects.assignments.location', 'domainEnrollments.domain'])])->where('school_id', $school->id)
            ->when($search !== '', function ($q) use ($search) {
                $term = '%'.addcslashes($search, '%_\\').'%';
                $q->where(function ($nested) use ($term) {
                    $nested->where('first_name', 'like', $term)
                        ->orWhere('last_name', 'like', $term)
                        ->orWhere('dko3_stamnummer', 'like', $term);
                });
            })
            ->when(in_array($status, ['active', 'inactive'], true), fn ($q) => $q->where('is_active', $status === 'active'))
            ->when($locationId !== null, fn ($q) => $q->whereHas('schoolYears', fn ($year) => $year
                ->when($schoolYearFilter !== '', fn ($y) => $y->where('school_year', $schoolYearFilter))
                ->whereHas('subjects.assignments', fn ($assignment) => $assignment->whereNull('ended_at')->where('school_location_id', $locationId))))
            ->when($schoolYearFilter !== '', fn ($q) => $q->whereHas('schoolYears', fn ($enrollment) => $enrollment->where('school_year', $schoolYearFilter)))
            ->when($selectedDomains !== [], function ($q) use ($domainIds, $includeUnassigned, $domainYears, $domainEnrollments) {
                $q->where(function ($scope) use ($domainIds, $includeUnassigned, $domainYears, $domainEnrollments) {
                    if ($domainIds) {
                        $scope->whereHas('schoolYears', fn ($year) => $domainYears($year)
                            ->whereHas('domainEnrollments', fn ($enrollment) => $domainEnrollments($enrollment)->whereIn('education_domain_id', $domainIds)));
                    }
                    if ($includeUnassigned) {
                        $scope->orWhereDoesntHave('schoolYears', fn ($year) => $domainYears($year)->whereHas('domainEnrollments', $domainEnrollments));
                    }
                });
            });

        if ($sort === 'domain') {
            $domainSort = DB::table('student_school_years as sy')
                ->join('student_domain_enrollments as de', 'de.student_school_year_id', '=', 'sy.id')
                ->join('education_domains as ed', 'ed.id', '=', 'de.education_domain_id')
                ->whereColumn('sy.student_id', 'students.id')
                ->where('sy.school_id', $school->id)->where('de.school_id', $school->id)->where('ed.school_id', $school->id)
                ->where('de.is_active', true)
                ->when($schoolYearFilter !== '', fn ($q) => $q->where('sy.school_year', $schoolYearFilter))
                ->selectRaw('MIN(ed.name)');
            $students->select('students.*')->selectSub($domainSort, 'domain_sort')
                ->orderByRaw('CASE WHEN ('.$domainSort->toSql().') IS NULL THEN 1 ELSE 0 END', $domainSort->getBindings())
                ->orderBy('domain_sort', $direction);
        } elseif ($sort === 'school_year') {
            $yearSort = DB::table('student_school_years as sy')
                ->whereColumn('sy.student_id', 'students.id')->where('sy.school_id', $school->id)
                ->when($schoolYearFilter !== '', fn ($q) => $q->where('sy.school_year', $schoolYearFilter))
                ->selectRaw('MAX(sy.school_year)');
            $students->select('students.*')->selectSub($yearSort, 'year_sort')
                ->orderByRaw('CASE WHEN ('.$yearSort->toSql().') IS NULL THEN 1 ELSE 0 END', $yearSort->getBindings())
                ->orderBy('year_sort', $direction);
        } else {
            $students->orderBy(match ($sort) {
                'number' => 'dko3_stamnummer',
                'first_name' => 'first_name',
                'status' => 'is_active',
                default => 'last_name',
            }, $direction);
        }
        $students = $students->orderBy('last_name')->orderBy('first_name')->orderBy('id')->paginate($perPage)->withQueryString();

        $canManage = $this->isPlatform($request)
            || SchoolAccess::allows($request->user(), $school, 'students.manage');
        return view('students.index', $this->base($request, $school) + [
            'students' => $students,
            'schools' => $this->isPlatform($request) ? School::orderByDesc('is_active')->orderBy('name')->get() : collect(),
            'search' => $search,
            'status' => $status,
            'schoolYearFilter' => $schoolYearFilter,
            'locationId' => $locationId,
            'selectedDomains' => $selectedDomains,
            'domains' => EducationDomain::where('school_id', $school->id)->orderBy('name')->get(),
            'sort' => $sort,
            'direction' => $direction,
            'perPage' => $perPage,
            'locations' => SchoolLocation::where('school_id', $school->id)->orderBy('name')->get(),
            'schoolYears' => StudentSchoolYear::query()->where('school_id', $school->id)->distinct()->orderByDesc('school_year')->pluck('school_year'),
            'canManage' => $canManage,
        ]);
    }

    /**
     * Bulkacties blijven altijd beperkt tot de geselecteerde leerlingen van
     * één academie. Verwijderen is herstelbaar (soft delete): inschrijvingen,
     * vakken en evaluatiehistoriek blijven bewaard.
     */
    public function bulk(Request $request): RedirectResponse
    {
        $school = $this->school($request, 'students.manage');
        $data = $request->validate([
            'student_ids' => ['required','array','min:1','max:100'],
            'student_ids.*' => ['required','integer','distinct'],
            'action' => ['required',Rule::in(['activate','deactivate','delete','restore'])],
            'confirm_delete' => ['exclude_unless:action,delete','required','accepted'],
        ]);
        $students = Student::withTrashed()->where('school_id',$school->id)
            ->whereIn('id',$data['student_ids'])->get();
        if ($students->count() !== count($data['student_ids'])) {
            throw ValidationException::withMessages([
                'student_ids' => 'Een of meer leerlingen behoren niet tot de gekozen academie of bestaan niet.',
            ]);
        }
        $action = $data['action'];
        if ($action === 'restore' && $students->contains(fn ($student) => ! $student->trashed())) {
            throw ValidationException::withMessages([
                'student_ids' => 'Selecteer uitsluitend verwijderde leerlingen om te herstellen.',
            ]);
        }
        if ($action !== 'restore' && $students->contains(fn ($student) => $student->trashed())) {
            throw ValidationException::withMessages([
                'student_ids' => 'Voor deze actie mag je geen reeds verwijderde leerlingen selecteren.',
            ]);
        }
        DB::transaction(function () use ($school, $students, $action) {
            DB::table('schools')->where('id',$school->id)->lockForUpdate()->first();
            foreach ($students as $student) {
                if ($action === 'delete') {
                    $student->delete();
                } elseif ($action === 'restore') {
                    $student->restore();
                } else {
                    $student->update(['is_active' => $action === 'activate']);
                }
                AccessAudit::record('school.student.bulk_'.$action, $school, null, [
                    'student_id' => $student->id,
                ]);
            }
        });
        return redirect()->route($this->routeName($request, 'index'),
            $this->params($request, $school, ['status' => $action === 'delete' ? 'deleted' : 'all']))
            ->with('success', $students->count().' leerlingdossiers verwerkt. '.match ($action) {
                'delete' => 'Verwijderde dossiers blijven herstelbaar.',
                'restore' => 'Leerlingdossiers hersteld.',
                'activate' => 'Dossiers geactiveerd.',
                'deactivate' => 'Dossiers gedeactiveerd.',
            });
    }

    public function create(Request $request): View
    {
        $school = $this->school($request, 'students.manage');
        return view('students.form', $this->base($request, $school) + ['student' => new Student()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $school = $this->school($request, 'students.manage');
        $data = $this->validated($request, $school);
        $student = $school->students()->create($data);
        AccessAudit::record('school.student.created', $school, null, ['student_id' => $student->id]);
        return redirect()->route($this->routeName($request, 'index'), $this->params($request, $school))
            ->with('success', 'Leerling toegevoegd.');
    }

    /** Read-only, school-wide student dossier; ordinary teachers use My Teaching. */
    public function show(Request $request, Student $student)
    {
        $school=$this->school($request,'students.view');
        abort_unless((int)$student->school_id===(int)$school->id,404);
        if (!$this->isPlatform($request) && !SchoolAccess::allows($request->user(),$school,'students.manage')) {
            $view=$this->teachingDossier($request,$school,$student,$request->user(),false,false);
        } else {
            $view=$this->dossier($request,$school,$student,null,$this->base($request,$school));
        }
        return response()->view('students.show',$view->getData())->header('Cache-Control','private, no-store');
    }

    /** Personal, read-only pupil dossier; access is rechecked for each selected school year. */
    public function teachingDossier(Request $request,School $school,Student $student,\App\Models\User $person,bool $preview,bool $platform): View
    {
        abort_unless((int)$student->school_id===(int)$school->id,404);
        if($preview)abort_unless(\App\Support\TeachingAccess::canPreview($request->user(),$school,$platform),403);
        else abort_unless((int)$person->id===(int)$request->user()->id && (int)$school->id===(int)$request->session()->get('active_school_id'),403);
        abort_unless(\App\Support\TeachingAccess::eligible($person,$school) && SchoolAccess::allows($person,$school,'students.view'),403);
        $allowedYears=\App\Support\TeachingDelegations::personalAssignments($school,$person)->where('s.id',$student->id)->distinct()->pluck('y.school_year');
        abort_if($allowedYears->isEmpty(),403);
        $teachingMode=true;$teachingPerson=$person;$teachingPreview=$preview;
        $teachingRoute=$preview?($platform?'platform.teaching.preview':'school.teaching.preview'):'school.my-teaching.index';
        $teachingParams=$preview?(['user'=>$person->id]+($platform?['school_id'=>$school->id]:[])):[];
        $teachingBack=$preview?route(($platform?'platform':'school').'.staff-teaching.show',$teachingParams):route('dashboard');
        $canStudents=true;$canGroups=SchoolAccess::allows($person,$school,'groups.view');$view='students';
        $layout='layouts.school';$platform=false;
        return $this->dossier($request,$school,$student,$allowedYears,compact('school','layout','platform','teachingMode','teachingPerson','teachingPreview','teachingRoute','teachingParams','teachingBack','canStudents','canGroups','view'));
    }

    private function dossier(Request $request,School $school,Student $student,?\Illuminate\Support\Collection $allowedYears,array $context): View
    {
        $data=$request->validate(['school_year'=>['nullable','regex:/^20[0-9]{2}-20[0-9]{2}$/D']]);
        if($allowedYears!==null && isset($data['school_year']))abort_unless($allowedYears->contains($data['school_year']),403);
        $years=$student->schoolYears()->where('school_id',$school->id)->when($allowedYears!==null,fn($q)=>$q->whereIn('school_year',$allowedYears))->orderByDesc('school_year')->get();
        $year=$data['school_year']??$years->first()?->school_year;
        $selected=$years->firstWhere('school_year',$year);
        if (isset($data['school_year']) && !$selected) abort(404);

        $subjects=collect();$domains=collect();$programs=collect();$assignments=collect();$schedules=collect();$groups=collect();$timetable=collect();
        if ($selected) {
            $subjects=$selected->subjects()->where('school_id',$school->id)
                ->whereHas('subject',fn($q)=>$q->where('school_id',$school->id))
                ->with(['subject'=>fn($q)=>$q->where('school_id',$school->id)->with(['domain'=>fn($q)=>$q->where('school_id',$school->id)])])->get()
                ->sortBy(fn($e)=>$e->subject?->name)->values();
            $domains=$selected->domainEnrollments()->where('school_id',$school->id)->where('is_active',true)
                ->whereHas('domain',fn($q)=>$q->where('school_id',$school->id))->with('domain')->get();
            $programs=$selected->programs()->where('school_id',$school->id)->where('is_active',true)
                ->whereHas('gradeYear',fn($q)=>$q->where('school_id',$school->id)->whereHas('program',fn($p)=>$p->where('school_id',$school->id)))
                ->with(['gradeYear.program'=>fn($q)=>$q->where('school_id',$school->id),'gradeYear.option'=>fn($q)=>$q->where('school_id',$school->id)])->get();
            $base=\App\Support\TeachingAssignments::active(\App\Support\TeachingAssignments::base($school))
                ->where('s.id',$student->id)->where('y.school_year',$year);
            $assignments=(clone $base)->orderBy('v.name')->orderBy('a.grade_code')
                ->get(['a.id','e.id as enrollment_id','a.grade_code','v.id as subject_id','a.teacher_user_id','a.school_location_id','v.name as subject_name','v.evaluation_type','t.first_name','t.last_name','l.name as location_name']);
            $sourceRows=\App\Support\Dko3LessonSynchronizer::lessonRows($base);
            $schedules=$sourceRows->groupBy('assignment_id');
            $groups=\App\Support\TeachingAssignments::memberships($school)->where('s.id',$student->id)->where('y.school_year',$year)
                ->orderBy('lg.name')->get(['a.id as assignment_id','lg.id','lg.name','lg.weekday','lg.starts_at','lg.ends_at','lg.dko3_lesson_id','v.name as subject_name','t.first_name','t.last_name','l.name as location_name']);
            $assignmentsById=$assignments->keyBy('id');
            $lessonSets=$sourceRows->groupBy('lesson_id');
            $slots=$lessonSets->groupBy(function($set)use($assignmentsById){
                $first=$set->first();$assignment=$assignmentsById->get($first->assignment_id);
                $meeting=\App\Support\Dko3LessonSynchronizer::singleMeeting($first->schedule);
                if(!$assignment || $meeting['weekday']===null)return 'source:'.$first->lesson_id;
                $subjects=$set->map(fn($row)=>$assignmentsById->get($row->assignment_id)?->subject_id.'|'.$assignmentsById->get($row->assignment_id)?->grade_code)->unique()->sort()->values()->all();
                return hash('sha256',json_encode([$assignment->school_location_id,$meeting,$first->schedule,$first->room,$subjects],JSON_THROW_ON_ERROR));
            });
            $combined=collect();
            foreach($slots as $slot){
                $teachers=$slot->map(fn($set)=>$assignmentsById->get($set->first()->assignment_id)?->teacher_user_id);
                if($slot->count()>1 && $teachers->unique()->count()===$slot->count())$combined->push($slot->collapse());
                else foreach($slot as $set)$combined->push($set);
            }
            $timetable=$combined->map(function($set) use($assignments) {
                $first=$set->first();
                return ['name'=>$first->name,'source_id'=>$set->pluck('source_id')->unique()->implode(' + '),'schedule'=>$first->schedule,'room'=>$first->room,
                    'location'=>$first->location_name,'teacher'=>$assignments->whereIn('id',$set->pluck('assignment_id'))->map(fn($a)=>trim($a->first_name.' '.$a->last_name))->filter()->unique()->implode(' + '),
                    'co_teaching'=>$set->pluck('lesson_id')->unique()->count()>1,
                    'subjects'=>$set->pluck('subject_name')->unique()->sort()->implode(' · '),
                    'evaluation_types'=>$assignments->whereIn('id',$set->pluck('assignment_id'))->pluck('evaluation_type')->filter(fn($type)=>in_array($type,['icj','kcj'],true))->unique()->sort()->values()->all(),
                    'sort'=>\App\Support\Dko3LessonSynchronizer::singleMeeting($first->schedule)];
            })->sortBy(fn($row)=>sprintf('%02d|%s|%s',$row['sort']['weekday']??8,$row['sort']['starts_at']??'99:99:99',$row['schedule']))->values();
        }
        $canEdit=$allowedYears===null;
        $canOpenGroups=$canEdit && ($this->isPlatform($request) || SchoolAccess::allows($request->user(),$school,'groups.manage') || SchoolAccess::allows($request->user(),$school,'school.settings'));
        return view('students.show',$context+compact('student','years','year','selected','subjects','domains','programs','assignments','schedules','groups','timetable','canOpenGroups','canEdit'));
    }

    public function edit(Request $request, Student $student): View
    {
        $school = $this->school($request, 'students.manage');
        abort_unless((int) $student->school_id === (int) $school->id, 404);
        $student->load(['schoolYears' => fn ($q) => $q->orderByDesc('school_year')
            ->with(['programs.gradeYear.program.domain', 'programs.gradeYear.option',
                'subjects.subject.domain', 'subjects.assignments.teacher', 'subjects.assignments.location'])]);
        $subjects = EducationSubject::where('school_id', $school->id)
            ->where('is_active', true)->whereHas('domain',fn($q)=>$q->where('school_id',$school->id)->where('is_active',true))
            ->with('domain')->orderBy('name')->get();
        $lessonSchedules=\App\Support\Dko3LessonSynchronizer::lessonRows(\App\Support\TeachingAssignments::active(\App\Support\TeachingAssignments::base($school))->where('s.id',$student->id))->groupBy('assignment_id');
        $canManageAssignments=$this->canManageAssignments($request,$school);
        $teachers=$canManageAssignments?$school->users()->where('users.is_active',true)->wherePivot('is_active',true)
            ->wherePivotNull('dko3_hidden_at')->orderBy('last_name')->orderBy('first_name')->get():collect();
        $locations=$canManageAssignments?SchoolLocation::where('school_id',$school->id)->where('is_active',true)->orderBy('name')->get():collect();
        $domainCodes=EducationDomainGrade::where('school_id',$school->id)->get()->groupBy('education_domain_id')
            ->map(fn($grades)=>SubjectGradeYears::codes($grades));
        $configuredCodes=DB::table('education_subject_grade_years')->where('school_id',$school->id)->where('is_active',true)
            ->get()->groupBy('education_subject_id');
        $subjectCodes=$subjects->mapWithKeys(fn($s)=>[$s->id=>[
            'available'=>$domainCodes->get($s->education_domain_id,[]),
            'configured'=>$configuredCodes->get($s->id,collect())->pluck('grade_code')->all(),
        ]])->all();
        $gradeYears = EducationGradeYear::where('school_id', $school->id)
            ->with(['program.domain', 'option'])->orderBy('code')->get();
        return view('students.form', $this->base($request, $school) + [
            'student' => $student,
            'gradeYears' => $gradeYears,
            'subjects' => $subjects,
            'canManageAssignments'=>$canManageAssignments,'teachers'=>$teachers,'locations'=>$locations,'subjectCodes'=>$subjectCodes,'lessonSchedules'=>$lessonSchedules,
        ]);
    }

    public function update(Request $request, Student $student): RedirectResponse
    {
        $school = $this->school($request, 'students.manage');
        abort_unless((int) $student->school_id === (int) $school->id, 404);
        $student->update($this->validated($request, $school, $student));
        AccessAudit::record('school.student.updated', $school, null, ['student_id' => $student->id]);
        return redirect()->route($this->routeName($request, 'index'), $this->params($request, $school))
            ->with('success', 'Leerling bijgewerkt.');
    }

    private function canManageAssignments(Request $request,School $school): bool
    {
        return $school->is_active && ($this->isPlatform($request) ||
            SchoolAccess::allows($request->user(),$school,'groups.manage') ||
            SchoolAccess::allows($request->user(),$school,'school.settings'));
    }

    private function subjectWriteSchool(Request $request): School
    {
        if ($this->isPlatform($request)) $request->validate(['school_id'=>['required','integer','min:1']]);
        $school=$this->school($request,'students.manage');
        abort_unless($school->is_active,403);
        if (!$this->isPlatform($request) && $request->filled('school_id')) abort_unless((int)$request->input('school_id')===(int)$school->id,404);
        return $school;
    }

    private function subjectReturn(Request $request,School $school,int $studentId,string $message): RedirectResponse
    {
        return redirect()->to(route($this->routeName($request,'edit'),$this->params($request,$school,['student'=>$studentId])).'#sf-vakinschrijvingen')
            ->with('success',$message);
    }

    /** Add a subject, optionally with a complete lesson assignment. */
    public function storeSubjectEnrollment(Request $request, Student $student, SubjectAssignmentManager $manager): RedirectResponse
    {
        $school=$this->subjectWriteSchool($request);
        abort_unless((int)$student->school_id===(int)$school->id,404);
        $data=$request->validate([
            'student_school_year_id'=>['required','integer','min:1'],
            'education_subject_id'=>['required','integer','min:1'],
            'teacher_id'=>['nullable','required_with:location_id,grade_code','integer','min:1'],
            'location_id'=>['nullable','required_with:teacher_id,grade_code','integer','min:1'],
            'grade_code'=>['nullable','required_with:teacher_id,location_id','regex:/^[1-4CS]\.[1-9]$/iD'],
            'restore_ended'=>['nullable','boolean'],
        ]);
        $complete=!empty($data['teacher_id']);
        if ($complete) abort_unless($this->canManageAssignments($request,$school),403);
        DB::transaction(function()use($school,$student,$data,$complete,$manager){
            DB::table('schools')->where('id',$school->id)->lockForUpdate()->first();
            Student::where('school_id',$school->id)->where('is_active',true)->findOrFail($student->id);
            $year=StudentSchoolYear::where('school_id',$school->id)->where('student_id',$student->id)->findOrFail($data['student_school_year_id']);
            if ($year->status!=='enrolled') throw ValidationException::withMessages(['assignment'=>'Het schooljaar is afgesloten.']);
            $subject=EducationSubject::where('school_id',$school->id)->where('is_active',true)
                ->whereHas('domain',fn($q)=>$q->where('school_id',$school->id)->where('is_active',true))->findOrFail($data['education_subject_id']);
            $enrollment=StudentSubjectEnrollment::where('school_id',$school->id)->where('student_school_year_id',$year->id)
                ->where('education_subject_id',$subject->id)->first();
            if ($enrollment && !$enrollment->is_active) throw ValidationException::withMessages(['assignment'=>'Dit vak is afgesloten. Heropen het eerst bewust in het leerlingendossier.']);
            if ($complete) {
                $manager->save($school,$data+['subject_id'=>$subject->id]);
            } else {
                if ($enrollment) throw ValidationException::withMessages(['assignment'=>'Dit vak is al gekoppeld. Voeg eventueel volledige lesgegevens toe.']);
                $enrollment=StudentSubjectEnrollment::create(['school_id'=>$school->id,'student_school_year_id'=>$year->id,
                    'education_subject_id'=>$subject->id,'is_active'=>true]);
                AccessAudit::record('student.subject_enrollment.saved',$school,null,['student_id'=>$student->id,'enrollment_id'=>$enrollment->id]);
            }
        });
        return $this->subjectReturn($request,$school,$student->id,$complete?'Vaktoewijzing toegevoegd.':'Vak toegevoegd.');
    }

    /** Closing ends all current lesson assignments; reopening never restores them silently. */
    public function updateSubjectEnrollment(Request $request, StudentSubjectEnrollment $enrollment, SubjectAssignmentManager $manager): RedirectResponse
    {
        $school=$this->subjectWriteSchool($request);
        abort_unless((int)$enrollment->school_id===(int)$school->id,404);
        $data=$request->validate(['is_active'=>['required','boolean']]);
        $year=DB::transaction(function()use($request,$school,$enrollment,$data,$manager){
            DB::table('schools')->where('id',$school->id)->lockForUpdate()->first();
            $record=StudentSubjectEnrollment::where('school_id',$school->id)->lockForUpdate()->findOrFail($enrollment->id);
            $year=StudentSchoolYear::where('school_id',$school->id)->findOrFail($record->student_school_year_id);
            $assignments=StudentSubjectAssignment::where('school_id',$school->id)->where('student_subject_enrollment_id',$record->id)->get();
            if ($assignments->isNotEmpty()) abort_unless($this->canManageAssignments($request,$school),403);
            if ($data['is_active']) {
                Student::where('school_id',$school->id)->where('is_active',true)->findOrFail($year->student_id);
                if ($year->status!=='enrolled') throw ValidationException::withMessages(['assignment'=>'Het schooljaar is afgesloten.']);
                EducationSubject::where('school_id',$school->id)->where('is_active',true)
                    ->whereHas('domain',fn($q)=>$q->where('school_id',$school->id)->where('is_active',true))->findOrFail($record->education_subject_id);
                // Old inactive enrollments may still have live-looking assignments. Do not silently restore those.
                if (!$record->is_active) foreach($assignments->whereNull('ended_at') as $assignment) $manager->end($school,$assignment);
            } else {
                foreach($assignments->whereNull('ended_at') as $assignment) $manager->end($school,$assignment);
            }
            $record->update(['is_active'=>(bool)$data['is_active']]);
            AccessAudit::record('student.subject_enrollment.updated',$school,null,['student_id'=>$year->student_id,'enrollment_id'=>$record->id]);
            return $year;
        });
        return $this->subjectReturn($request,$school,$year->student_id,$data['is_active']?'Vak heropend. Lesgegevens voeg je bewust opnieuw toe.':'Vak afgesloten. De historiek blijft behouden.');
    }

    /** Explicit correction of an erroneous import, not an ordinary termination. */
    public function destroySubjectEnrollment(Request $request, StudentSubjectEnrollment $enrollment): RedirectResponse
    {
        $school=$this->subjectWriteSchool($request);
        abort_unless((int)$enrollment->school_id===(int)$school->id,404);
        abort_unless($this->canManageAssignments($request,$school),403);
        $request->validate(['confirm_delete'=>['required','accepted']]);
        try {
            $year=DB::transaction(function()use($school,$enrollment){
                DB::table('schools')->where('id',$school->id)->lockForUpdate()->first();
                $record=StudentSubjectEnrollment::where('school_id',$school->id)->lockForUpdate()->findOrFail($enrollment->id);
                $year=StudentSchoolYear::where('school_id',$school->id)->findOrFail($record->student_school_year_id);
                $ids=StudentSubjectAssignment::where('school_id',$school->id)->where('student_subject_enrollment_id',$record->id)->lockForUpdate()->pluck('id');
                // Never break the history of a separate, valid assignment.
                if (DB::table('student_subject_assignment_events')->where('school_id',$school->id)->whereIn('related_assignment_id',$ids)->whereNotIn('assignment_id',$ids)->exists())
                    throw ValidationException::withMessages(['assignment'=>'Een andere vaktoewijzing verwijst naar deze historiek. Sluit het vak af in plaats van het definitief te verwijderen.']);
                // Remove only dependent links of the erroneous assignments, not groups or other pupils.
                // Future evaluation data must use restricted foreign keys and an explicit deletion guard.
                DB::table('lesson_group_members')->where('school_id',$school->id)->whereIn('student_subject_assignment_id',$ids)->delete();
                DB::table('teaching_delegations')->where('school_id',$school->id)->whereIn('assignment_id',$ids)->delete();
                DB::table('student_subject_assignment_events')->where('school_id',$school->id)->whereIn('assignment_id',$ids)->delete();
                StudentSubjectAssignment::where('school_id',$school->id)->whereIn('id',$ids)->delete();
                $record->delete();
                // Technical audit only; no removed lesson data or pupil identity in the event.
                AccessAudit::record('student.subject_enrollment.deleted',$school,null,['assignment_count'=>$ids->count()]);
                return $year;
            });
        } catch (\Illuminate\Database\QueryException $e) {
            if (in_array((string)$e->getCode(),['23000','23503'],true))
                throw ValidationException::withMessages(['assignment'=>'Dit vak heeft afhankelijke gegevens en kan niet definitief worden verwijderd. Sluit het vak af.']);
            throw $e;
        }
        return $this->subjectReturn($request,$school,$year->student_id,'Foutieve vakinschrijving definitief verwijderd.');
    }

    /**
     * Eén leerling kan tegelijk in graad 4 én specialisatie S ingeschreven zijn.
     * De DKO3-domeinimport raadt geen traject: toewijzing gebeurt expliciet.
     */
    public function storeProgramEnrollment(Request $request, Student $student): RedirectResponse
    {
        $school = $this->school($request, 'students.manage');
        abort_unless((int)$student->school_id === (int)$school->id, 404);
        $data = $request->validate([
            'student_school_year_id' => ['required','integer'],
            'education_grade_year_id' => ['required','integer'],
        ]);
        $schoolYear = StudentSchoolYear::where('school_id', $school->id)
            ->where('student_id', $student->id)
            ->findOrFail($data['student_school_year_id']);
        $gradeYear = EducationGradeYear::where('school_id', $school->id)
            ->with('program')->findOrFail($data['education_grade_year_id']);
        abort_unless((int)$gradeYear->program->school_id === (int)$school->id, 404);
        $enrollment = StudentProgramEnrollment::firstOrCreate([
            'student_school_year_id' => $schoolYear->id,
            'education_grade_year_id' => $gradeYear->id,
        ], [
            'school_id' => $school->id, 'is_active' => true,
        ]);
        if (! $enrollment->is_active) $enrollment->update(['is_active' => true]);
        AccessAudit::record('student.program_enrollment.saved', $school, null, [
            'student_id'=>$student->id, 'program_enrollment_id'=>$enrollment->id,
        ]);
        return redirect()->route($this->routeName($request, 'edit'),
            $this->params($request, $school, ['student'=>$student->id]))
            ->with('success', 'Opleiding/leerjaar aan leerling gekoppeld.');
    }

    public function updateProgramEnrollment(Request $request, StudentProgramEnrollment $enrollment): RedirectResponse
    {
        $school = $this->school($request, 'students.manage');
        abort_unless((int)$enrollment->school_id === (int)$school->id, 404);
        $data = $request->validate(['is_active'=>['required','boolean']]);
        $studentYear = StudentSchoolYear::where('school_id',$school->id)
            ->findOrFail($enrollment->student_school_year_id);
        $enrollment->update(['is_active'=>(bool)$data['is_active']]);
        AccessAudit::record('student.program_enrollment.updated',$school,null,[
            'program_enrollment_id'=>$enrollment->id,
        ]);
        return redirect()->route($this->routeName($request, 'edit'),
            $this->params($request, $school, ['student'=>$studentYear->student_id]))
            ->with('success', 'Inschrijvingsstatus bijgewerkt.');
    }

    private function validated(Request $request, School $school, ?Student $student = null): array
    {
        return $request->validate([
            'dko3_stamnummer' => [
                'required', 'string', 'max:32', 'regex:/^[0-9]+$/D',
                Rule::unique('students', 'dko3_stamnummer')
                    ->where('school_id', $school->id)->ignore($student?->id),
            ],
            'first_name' => ['required', 'string', 'max:150'],
            'last_name' => ['required', 'string', 'max:150'],
            'is_active' => ['required', 'boolean'],
        ]);
    }

    private function validateImportedStudentIds(School $school,array $rows): void
    {
        $withIds=array_filter($rows,fn($row)=>isset($row['dko3_person_id']));
        if (!$withIds) return;
        $existing=Student::withTrashed()->where('school_id',$school->id)->get();
        $byNumber=$existing->keyBy('dko3_stamnummer');$byPerson=$existing->whereNotNull('dko3_person_id')->keyBy('dko3_person_id');
        foreach($withIds as $row){
            $number=$row['dko3_stamnummer'];$person=$row['dko3_person_id'];$student=$byNumber->get($number);
            if (($student?->dko3_person_id && $student->dko3_person_id!==$person) ||
                ($byPerson->has($person) && $byPerson->get($person)->dko3_stamnummer!==$number))
                throw ValidationException::withMessages(['file'=>'Stamnummer en DKO3-persoon-ID verwijzen naar verschillende dossiers. Controleer het leerlingenbestand.']);
        }
    }

    public function importForm(Request $request): View
    {
        $school = $this->school($request, 'students.manage');
        return view('students.import', $this->base($request, $school));
    }

    public function preview(Request $request): View|RedirectResponse
    {
        $school = $this->school($request, 'students.manage');
        $data = $request->validate([
            'file' => ['required', 'file', 'max:5120', 'mimes:xlsx,csv,txt'],
            // Optioneel voor oudere API-importclients; de interactieve import vraagt het expliciet.
            'school_year' => ['nullable', 'regex:/^20[0-9]{2}-20[0-9]{2}$/'],
        ]);
        $schoolYear = $data['school_year'] ?? null;
        if ($schoolYear) {
            [$start, $end] = array_map('intval', explode('-', $schoolYear));
            if ($end !== $start + 1) {
                throw ValidationException::withMessages(['school_year' => 'Gebruik een geldig opeenvolgend schooljaar, bijvoorbeeld 2026-2027.']);
            }
        }
        $file = $data['file'];
        $extension = mb_strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, ['xlsx','csv'], true)) {
            throw ValidationException::withMessages(['file' => 'Gebruik een DKO3-export als XLSX of CSV.']);
        }
        $parsed = Dko3StudentSpreadsheet::read($file->getRealPath(), $extension);
        if ($parsed['total_errors'] > 0) {
            return back()->withErrors(['file' => 'Import gestopt: '.$parsed['total_errors'].' ongeldige of dubbele rijen. Er is niets gewijzigd.'])
                ->with('import_errors', $parsed['errors']);
        }
        $rows = $parsed['rows'];
        $removedNumbers = Student::onlyTrashed()->where('school_id', $school->id)
            ->whereIn('dko3_stamnummer', array_column($rows, 'dko3_stamnummer'))
            ->pluck('dko3_stamnummer');
        if ($removedNumbers->isNotEmpty()) {
            throw ValidationException::withMessages([
                'file' => $removedNumbers->count().' leerlingdossier(s) zijn eerder verwijderd. Herstel ze eerst via de filter Verwijderd voordat je opnieuw importeert.',
            ]);
        }
        $existing = Student::where('school_id', $school->id)
            ->whereIn('dko3_stamnummer', array_column($rows, 'dko3_stamnummer'))
            ->get()->keyBy('dko3_stamnummer');
        $this->validateImportedStudentIds($school,$rows);
        $stats = [
            'total' => count($rows),
            'new' => count($rows) - $existing->count(),
            'existing' => $existing->count(),
            'changed' => count(array_filter($rows, fn ($item) => $existing->has($item['dko3_stamnummer']) &&
                ($existing[$item['dko3_stamnummer']]->first_name !== $item['first_name'] ||
                 $existing[$item['dko3_stamnummer']]->last_name !== $item['last_name']))),
        ];

        $disk = Storage::disk('local');
        foreach ($disk->files('student-imports') as $stale) {
            if ($disk->lastModified($stale) < now()->subDay()->timestamp) $disk->delete($stale);
        }
        $previous = (string) $request->session()->get('student_import_token', '');
        if (preg_match('/^[A-Za-z0-9]{48}$/', $previous)) $disk->delete('student-imports/'.$previous.'.json');
        $token = Str::random(48);
        $disk->put('student-imports/'.$token.'.json', json_encode([
            'school_id' => $school->id,
            'user_id' => $request->user()->id,
            'created_at' => now()->timestamp,
            'rows' => $rows,
            'school_year' => $schoolYear,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $request->session()->put('student_import_token', $token);
        return view('students.preview', $this->base($request, $school) + compact('rows', 'stats', 'token', 'schoolYear'));
    }

    public function commit(Request $request): RedirectResponse
    {
        $school = $this->school($request, 'students.manage');
        $data = $request->validate([
            'token' => ['required', 'string', 'size:48', 'regex:/^[A-Za-z0-9]+$/D'],
            'confirm' => ['required', 'accepted'],
        ]);
        if (! hash_equals((string) $request->session()->get('student_import_token', ''), $data['token'])) abort(419);

        $disk = Storage::disk('local');
        $path = 'student-imports/'.$data['token'].'.json';
        if (! $disk->exists($path)) abort(419);
        $snapshot = json_decode($disk->get($path), true, 512, JSON_THROW_ON_ERROR);
        if ((int) ($snapshot['school_id'] ?? 0) !== (int) $school->id ||
            (int) ($snapshot['user_id'] ?? 0) !== (int) $request->user()->id ||
            now()->timestamp - (int) ($snapshot['created_at'] ?? 0) > 3600) {
            $disk->delete($path);
            abort(419, 'De import is verlopen. Upload het bestand opnieuw.');
        }
        $rows = $snapshot['rows'] ?? [];
        if (!is_array($rows) || count($rows) === 0 || count($rows) > 20000) abort(422);

        $schoolYear = $snapshot['school_year'] ?? null;
        if (Student::onlyTrashed()->where('school_id', $school->id)
            ->whereIn('dko3_stamnummer', array_column($rows, 'dko3_stamnummer'))->exists()) {
            throw ValidationException::withMessages([
                'file' => 'Eén of meer leerlingen zijn intussen verwijderd. Herstel ze eerst en start de import opnieuw.',
            ]);
        }
        $result = DB::transaction(function () use ($school, $rows, $schoolYear) {
            DB::table('schools')->where('id', $school->id)->lockForUpdate()->first();
            $this->validateImportedStudentIds($school,$rows);
            $created = 0;
            $updated = 0;
            foreach ($rows as $row) {
                $student = Student::query()
                    ->where('school_id', $school->id)
                    ->where('dko3_stamnummer', $row['dko3_stamnummer'])->first();
                if ($student) {
                    // Manueel gedeactiveerde leerlingen blijven inactief.
                    $student->update(array_diff_key($row,['dko3_stamnummer'=>true]));
                    $updated++;
                } else {
                    $student = $school->students()->create($row + ['is_active' => true]);
                    $created++;
                }
                if ($schoolYear) {
                    // Alleen inschrijvingshistoriek bijwerken voor het gekozen jaar.
                    // Handmatig afgesloten jaarinschrijvingen worden niet automatisch heropend.
                    StudentSchoolYear::firstOrCreate(
                        ['student_id' => $student->id, 'school_year' => $schoolYear],
                        ['school_id' => $school->id, 'status' => 'enrolled']
                    );
                }
            }
            // Geen namen/stamnummers opslaan in beheerhistoriek.
            AccessAudit::record('dko3.students.imported', $school, null, [
                'created' => $created, 'updated' => $updated, 'total' => count($rows),
                'mode' => 'add_or_update', 'school_year' => $schoolYear,
            ]);
            return compact('created', 'updated');
        });
        $disk->delete($path);
        $request->session()->forget('student_import_token');
        return redirect()->route($this->routeName($request, 'index'), $this->params($request, $school))
            ->with('success', "DKO3-import geslaagd: {$result['created']} nieuwe, {$result['updated']} bestaande leerlingen bijgewerkt. Niemand werd verwijderd of gedeactiveerd.");
    }
}
