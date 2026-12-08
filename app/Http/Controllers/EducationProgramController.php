<?php

namespace App\Http\Controllers;

use App\Models\EducationDomain;
use App\Models\EducationDomainGrade;
use App\Models\EducationProgram;
use App\Models\EducationOption;
use App\Models\EducationGradeYear;
use App\Models\EducationSubject;
use App\Models\EducationSubjectOffering;
use App\Models\School;
use App\Support\AccessAudit;
use App\Support\SchoolAccess;
use App\Support\SubjectGradeYears;
use App\Support\TeachingAssignments;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EducationProgramController extends Controller
{
    private function platform(Request $r): bool { return $r->routeIs('platform.education.*'); }

    private function school(Request $r, bool $write = false): School
    {
        if ($this->platform($r)) {
            abort_unless($r->user()?->is_active && $r->user()->isPlatformAdmin(), 403);
            $id = $r->input('school_id');
            return $id ? School::findOrFail($id) : School::orderByDesc('is_active')->orderBy('name')->firstOrFail();
        }
        $school = School::findOrFail($r->session()->get('active_school_id'));
        $right = $write ? 'groups.manage' : 'groups.view';
        abort_unless(SchoolAccess::allows($r->user(), $school, $right)
            || SchoolAccess::allows($r->user(), $school, 'school.settings'), 403);
        return $school;
    }

    private function done(Request $r, School $school, string $message): RedirectResponse
    {
        // Blijf na opslaan bij het onderdeel waaraan de gebruiker werkte.
        $route = (string) $r->route()?->getName();
        $section = match (true) {
            str_contains($route, '.grades.') => 'grades',
            str_contains($route, '.options.') => 'options',
            str_contains($route, '.years.') => 'years',
            str_contains($route, '.offerings.') => 'offerings',
            default => 'programs',
        };
        // Vakken worden nu rechtstreeks bij hun studierichting beheerd.
        if ($section === 'offerings') {
            $section = 'programs';
        }
        $params = ($this->platform($r) ? ['school_id' => $school->id] : [])
            + ['section' => $section];

        $anchors = ['grades'=>'ed-grades','programs'=>'opleidingen',
            'options'=>'opties','years'=>'leerjaren','offerings'=>'vakken'];
        return redirect()->to(route(
            $this->platform($r) ? 'platform.education.programs' : 'school.education.programs',
            $params
        ).'#'.$anchors[$section])->with('success', $message);
    }

    public function index(Request $request): View
    {
        $school = $this->school($request);
        $platform = $this->platform($request);
        $section = $request->validate([
            'section' => ['nullable', Rule::in(['all', 'grades', 'programs', 'options', 'years', 'offerings', 'subject-years'])],
        ])['section'] ?? 'all';
        if ($section === 'offerings') {
            $section = 'programs';
        }
        // Load only relations required by the visible section.
        $showGrades = in_array($section, ['all','grades'], true);
        $showPrograms = in_array($section, ['all','programs'], true);
        $showYears = in_array($section, ['all','years'], true);
        $showOptions = in_array($section, ['all','options'], true);
        $showSubjectYears = in_array($section,['all','subject-years'],true);
        $subjectYears=[];
        if ($showSubjectYears) {
            $gradeConfigs=EducationDomainGrade::where('school_id',$school->id)->orderBy('grade_code')->get()->groupBy('education_domain_id');
            $configured=DB::table('education_subject_grade_years')->where('school_id',$school->id)->orderBy('grade_code')->get()->groupBy('education_subject_id');
            $canObserve=$platform || SchoolAccess::allows($request->user(),$school,'students.manage');
            $observedYear=$canObserve?DB::table('student_school_years')->where('school_id',$school->id)->max('school_year'):null;
            $observed=$observedYear?TeachingAssignments::active(TeachingAssignments::base($school))->where('y.school_year',$observedYear)
                ->whereNotNull('a.grade_code')->groupBy('v.id','a.grade_code')->selectRaw('v.id as subject_id, a.grade_code, COUNT(*) as n')->get()->groupBy('subject_id'):collect();
            $subjectYears=[
                'subjects'=>EducationSubject::where('school_id',$school->id)->with('domain')->orderByDesc('is_active')->orderBy('name')->orderBy('discipline')->get(),
                'gradeConfigs'=>$gradeConfigs,'configured'=>$configured,'observedYear'=>$observedYear,'observed'=>$observed,
            ];
        }
        $relations = ['domain','options'];
        if ($showPrograms || $showYears) $relations[] = 'gradeYears.option';
        if ($showPrograms) $relations[] = 'gradeYears.offerings.subject';
        return view('education.programs', [
            'layout' => $platform ? 'layouts.platform' : 'layouts.school',
            'school' => $school, 'platform' => $platform, 'section' => $section, 'subjectYears'=>$subjectYears,
            'schools' => $platform ? School::orderByDesc('is_active')->orderBy('name')->get() : collect(),
            'domains' => EducationDomain::where('school_id', $school->id)->orderBy('name')->get(),
            'domainGrades' => $showGrades ? EducationDomainGrade::where('school_id', $school->id)->orderBy('grade_code')->get()->groupBy('education_domain_id') : collect(),
            'programs' => ($showPrograms || $showYears || $showOptions) ? EducationProgram::where('school_id', $school->id)->with($relations)->orderBy('name')->get() : collect(),
            'subjects' => $showPrograms ? EducationSubject::where('school_id', $school->id)->with('option')->orderBy('name')->get() : collect(),
            'canManage' => $platform || SchoolAccess::allows($request->user(), $school, 'groups.manage')
                || SchoolAccess::allows($request->user(), $school, 'school.settings'),
        ]);
    }

    /** Save only explicitly changed cells; hidden rows and other grades are never replaced. */
    public function saveSubjectYearMatrix(Request $r): RedirectResponse
    {
        if ($this->platform($r)) $r->validate(['school_id'=>['required','integer','min:1']]);
        $school=$this->school($r,true);
        abort_unless($school->is_active,403);
        if (!$this->platform($r) && $r->filled('school_id')) abort_unless((int)$r->input('school_id')===(int)$school->id,404);
        $data=$r->validate([
            'changes'=>['required','string','max:1000000','json'],
            'matrix_domain'=>['nullable','integer','min:1'],
            'matrix_grade'=>['nullable','regex:/^[1-4CS]$/D'],
        ]);
        $changes=json_decode($data['changes'],true);
        $validated=validator(['cells'=>$changes],[
            'cells'=>['required','array','list','max:10000'],
            'cells.*'=>['required','array:subject_id,code,before,active'],
            'cells.*.subject_id'=>['required','integer','min:1'],
            'cells.*.code'=>['required','string','regex:/^[1-4CS]\.[1-9]$/D'],
            'cells.*.before'=>['required','boolean'],
            'cells.*.active'=>['required','boolean'],
        ])->validate()['cells'];
        $keys=collect($validated)->map(fn($cell)=>(int)$cell['subject_id'].'|'.$cell['code']);
        if ($keys->unique()->count()!==count($validated))
            throw ValidationException::withMessages(['changes'=>'Een leerjaar is meerdere keren opgenomen. Vernieuw de pagina.']);
        $changed=DB::transaction(function()use($school,$validated){
            DB::table('schools')->where('id',$school->id)->lockForUpdate()->first();
            $ids=collect($validated)->pluck('subject_id')->map(fn($id)=>(int)$id)->unique()->values();
            $subjects=EducationSubject::where('school_id',$school->id)->whereIn('id',$ids)->get()->keyBy('id');
            abort_unless($subjects->count()===$ids->count(),404);
            $domains=EducationDomain::where('school_id',$school->id)->where('is_active',true)->pluck('id')->flip();
            $allowed=EducationDomainGrade::where('school_id',$school->id)->get()->groupBy('education_domain_id')
                ->map(fn($grades)=>SubjectGradeYears::codes($grades));
            $existing=DB::table('education_subject_grade_years')->where('school_id',$school->id)->whereIn('education_subject_id',$ids)
                ->get()->keyBy(fn($row)=>$row->education_subject_id.'|'.$row->grade_code);
            $updates=[];
            foreach($validated as $cell){
                $subject=$subjects->get((int)$cell['subject_id']);
                $code=$cell['code'];$active=(bool)$cell['active'];
                if (!$subject->is_active || !$domains->has($subject->education_domain_id) ||
                    !in_array($code,$allowed->get($subject->education_domain_id,[]),true))
                    throw ValidationException::withMessages(['changes'=>'Een gewijzigd vak of leerjaar is niet meer actief of valt buiten de domeingraden. Vernieuw de pagina.']);
                $record=$existing->get($subject->id.'|'.$code);
                $current=(bool)($record->is_active??false);
                if ($current===$active) continue;
                if ($current!==(bool)$cell['before'])
                    throw ValidationException::withMessages(['changes'=>'De instellingen zijn intussen gewijzigd. Vernieuw de pagina en controleer je selectie.']);
                $updates[]=['school_id'=>$school->id,'education_subject_id'=>$subject->id,'grade_code'=>$code,
                    'is_active'=>$active,'created_at'=>now(),'updated_at'=>now()];
            }
            if ($updates) {
                foreach(array_chunk($updates,200) as $chunk)
                    DB::table('education_subject_grade_years')->upsert($chunk,['school_id','education_subject_id','grade_code'],['is_active','updated_at']);
                AccessAudit::record('education.subject_years.matrix_saved',$school,null,['count'=>count($updates)]);
            }
            return count($updates);
        });
        $params=($this->platform($r)?['school_id'=>$school->id]:[])+['section'=>'subject-years'];
        if (!empty($data['matrix_domain'])) $params['matrix_domain']=$data['matrix_domain'];
        if (array_key_exists('matrix_grade',$data)) $params['matrix_grade']=$data['matrix_grade']??'all';
        return redirect()->to(route($this->platform($r)?'platform.education.programs':'school.education.programs',$params).'#subject-years')
            ->with('success',$changed.' leerjaarkoppeling(en) bijgewerkt.');
    }

    public function saveSubjectYears(Request $r,EducationSubject $subject): RedirectResponse
    {
        if ($this->platform($r)) $r->validate(['school_id'=>['required','integer','min:1']]);
        $school=$this->school($r,true);
        abort_unless((int)$subject->school_id===(int)$school->id,404);
        abort_unless($school->is_active,403);
        if (!$this->platform($r) && $r->filled('school_id')) abort_unless((int)$r->input('school_id')===(int)$school->id,404);
        $data=$r->validate(['codes'=>['nullable','array','max:54'],'codes.*'=>['required','string','distinct','regex:/^[1-4CS]\.[1-9]$/D'],'confirm'=>['required','accepted']]);
        $codes=$data['codes']??[];
        DB::transaction(function()use($school,$subject,$codes){
            DB::table('schools')->where('id',$school->id)->lockForUpdate()->first();
            $subject=EducationSubject::where('school_id',$school->id)->findOrFail($subject->id);
            $allowed=SubjectGradeYears::codes(EducationDomainGrade::where('school_id',$school->id)->where('education_domain_id',$subject->education_domain_id)->get());
            if (array_diff($codes,$allowed)) throw ValidationException::withMessages(['codes'=>'Een gekozen leerjaar valt buiten de actieve graden van dit domein. Controleer eerst Graden.']);
            $existing=DB::table('education_subject_grade_years')->where('school_id',$school->id)->where('education_subject_id',$subject->id);
            (clone $existing)->whereNotIn('grade_code',$codes)->where('is_active',true)->update(['is_active'=>false,'updated_at'=>now()]);
            foreach($codes as $code) {
                $identity=['school_id'=>$school->id,'education_subject_id'=>$subject->id,'grade_code'=>$code];
                if (DB::table('education_subject_grade_years')->where($identity)->exists())
                    DB::table('education_subject_grade_years')->where($identity)->update(['is_active'=>true,'updated_at'=>now()]);
                else DB::table('education_subject_grade_years')->insert($identity+['is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
            }
            AccessAudit::record('education.subject_years.saved',$school,null,['subject_id'=>$subject->id,'count'=>count($codes)]);
        });
        return redirect()->to(route($this->platform($r)?'platform.education.programs':'school.education.programs',($this->platform($r)?['school_id'=>$school->id]:[])+['section'=>'subject-years']).'#subject-year-'.$subject->id)->with('success','Leerjaren per vak opgeslagen.');
    }

    public function saveDomainGrade(Request $r): RedirectResponse
    {
        $school=$this->school($r,true);
        $data=$r->validate([
            'education_domain_id'=>['required','integer'],
            'grade_id'=>['nullable','integer'],
            'grade_code'=>['required','string','max:12','regex:/^(?:[1-4]|[CS])$/iD'],
            'label'=>['required','string','max:100'],
            'years_youth'=>['nullable','integer','min:1','max:9'],
            'years_adult'=>['nullable','integer','min:1','max:9'],
            'can_combine_with_fourth'=>['nullable','boolean'],
            'is_active'=>['nullable','boolean'],
        ]);
        EducationDomain::where('school_id',$school->id)->findOrFail($data['education_domain_id']);
        if (empty($data['years_youth']) && empty($data['years_adult'])) {
            throw ValidationException::withMessages(['years_youth'=>'Geef minstens één trajectlengte op.']);
        }
        $identity = [
            'school_id'=>$school->id,
            'education_domain_id'=>$data['education_domain_id'],
            'grade_code'=>strtoupper($data['grade_code']),
        ];
        $attributes = [
            'label'=>$data['label'],
            'years_youth'=>$data['years_youth']??null,
            'years_adult'=>$data['years_adult']??null,
            'can_combine_with_fourth'=>$r->boolean('can_combine_with_fourth'),
            'is_active'=>$r->boolean('is_active',true),
        ];
        if (!empty($data['grade_id'])) {
            $grade = EducationDomainGrade::where($identity)->findOrFail($data['grade_id']);
            $grade->update($attributes);
        } else {
            $grade = EducationDomainGrade::firstOrCreate($identity, $attributes);
            if (!$grade->wasRecentlyCreated) {
                throw ValidationException::withMessages([
                    'grade_code'=>'Deze graad bestaat al in dit domein. Bewerk de bestaande rij of kies een andere graad.',
                ]);
            }
        }
        AccessAudit::record('education.domain_grade.saved',$school,null,['grade_id'=>$grade->id]);
        return $this->done($r,$school,'Graad en aantal leerjaren opgeslagen.');
    }

    public function storeProgram(Request $r): RedirectResponse
    {
        $school = $this->school($r,true);
        $data=$r->validate([
            'education_domain_id'=>['required','integer'],
            'name'=>['required','string','max:160'],
            'kind'=>['required',Rule::in(['regular','short','specialization'])],
            'audience'=>['nullable',Rule::in(['youth','adult','both'])],
        ]);
        EducationDomain::where('school_id',$school->id)->findOrFail($data['education_domain_id']);
        $already=EducationProgram::where('school_id',$school->id)->where('education_domain_id',$data['education_domain_id'])
            ->where('name',$data['name'])->where('kind',$data['kind'])->exists();
        if($already) throw ValidationException::withMessages(['name'=>'Deze opleiding/studierichting bestaat al in dit domein.']);
        $model=EducationProgram::create($data + ['school_id'=>$school->id,'is_active'=>true]);
        AccessAudit::record('education.program.created',$school,null,['program_id'=>$model->id]);
        return $this->done($r,$school,'Opleiding toegevoegd.');
    }

    public function updateProgram(Request $r, EducationProgram $program): RedirectResponse
    {
        $school=$this->school($r,true);
        abort_unless((int)$program->school_id===$school->id,404);
        $data=$r->validate([
            'education_domain_id'=>['required','integer'],
            'name'=>['required','string','max:160'],
            'kind'=>['required',Rule::in(['regular','short','specialization'])],
            'audience'=>['nullable',Rule::in(['youth','adult','both'])],
            'is_active'=>['required','boolean'],
        ]);
        EducationDomain::where('school_id',$school->id)->findOrFail($data['education_domain_id']);
        $program->update($data);
        AccessAudit::record('education.program.updated',$school,null,['program_id'=>$program->id]);
        return $this->done($r,$school,'Opleiding bijgewerkt.');
    }

    public function storeOption(Request $r): RedirectResponse
    {
        $school=$this->school($r,true);
        $data=$r->validate([
            'education_domain_id'=>['nullable','integer'],
            'education_program_id'=>['nullable','integer'],
            'name'=>['required','string','max:150'],
        ]);
        if (empty($data['education_domain_id']) && empty($data['education_program_id'])) {
            throw ValidationException::withMessages(['education_domain_id'=>'Kies eerst een domein.']);
        }
        $programs = EducationProgram::where('school_id',$school->id);
        if (!empty($data['education_domain_id'])) {
            EducationDomain::where('school_id',$school->id)->findOrFail($data['education_domain_id']);
            $programs->where('education_domain_id',$data['education_domain_id']);
        } else {
            $programs->whereKey($data['education_program_id']);
        }
        $programs=$programs->get();
        if ($programs->isEmpty()) {
            throw ValidationException::withMessages(['education_domain_id'=>'Maak eerst een studierichting aan in dit domein om de optie te kunnen gebruiken.']);
        }
        $name=trim($data['name']);
        $created=null;
        foreach ($programs as $program) {
            $option=EducationOption::firstOrCreate(
                ['education_program_id'=>$program->id,'name'=>$name],
                ['school_id'=>$school->id,'is_active'=>true]);
            $created ??= $option;
        }
        AccessAudit::record('education.option.saved',$school,null,['option_id'=>$created->id]);
        return $this->done($r,$school,'Optie toegevoegd aan het gekozen domein.');
    }

    public function updateOption(Request $r, EducationOption $option): RedirectResponse
    {
        $school=$this->school($r,true);
        abort_unless((int)$option->school_id===$school->id,404);
        $data=$r->validate(['name'=>['required','string','max:150'],'is_active'=>['required','boolean']]);
        $oldName = $option->name;
        $newName = trim($data['name']);
        if (mb_strtolower($newName) !== mb_strtolower($oldName)
            && EducationOption::where('school_id',$school->id)->where('name',$newName)->exists()) {
            throw ValidationException::withMessages(['name'=>'Er bestaat al een optie met deze naam in deze academie.']);
        }

        // De beheerpagina toont elke optienaam eenmaal. Werk daarom alle
        // schoolgebonden koppelingen en de vrije vak-optielabels samen bij.
        \Illuminate\Support\Facades\DB::transaction(function () use ($school, $oldName, $newName, $data) {
            EducationOption::where('school_id',$school->id)->where('name',$oldName)
                ->update(['name'=>$newName,'is_active'=>(bool)$data['is_active']]);
            if ($newName !== $oldName) {
                EducationSubject::where('school_id',$school->id)->where('option_name',$oldName)
                    ->update(['option_name'=>$newName]);
            }
        });
        AccessAudit::record('education.option.updated',$school,null,['option_id'=>$option->id]);
        return $this->done($r,$school,'Optie en gekoppelde studierichtingen bijgewerkt.');
    }

    public function storeGradeYear(Request $r): RedirectResponse
    {
        $school = $this->school($r, true);
        $data = $r->validate([
            'education_program_id' => ['required', 'integer'],
            'education_option_id' => ['nullable', 'integer'],
            'code' => ['required', 'string', 'max:200'],
        ]);
        $program = EducationProgram::where('school_id', $school->id)->findOrFail($data['education_program_id']);
        $optionId = $data['education_option_id'] ?? null;
        if ($optionId) {
            EducationOption::where('school_id', $school->id)
                ->where('education_program_id', $program->id)->findOrFail($optionId);
        }

        // Aanvaard één leerjaar of meerdere codes, bv. "4.1, 4.2, 4.3".
        $codes = collect(preg_split('/[\s,;]+/u', trim($data['code']), -1, PREG_SPLIT_NO_EMPTY))
            ->map(fn ($code) => strtoupper(trim($code)));
        if ($codes->isEmpty() || $codes->count() > 20 || $codes->unique()->count() !== $codes->count()) {
            throw ValidationException::withMessages([
                'code' => 'Vul maximaal 20 verschillende leerjaarcodes in, gescheiden door komma’s, bijvoorbeeld 4.1, 4.2, 4.3.',
            ]);
        }

        $records = [];
        foreach ($codes as $code) {
            if (! preg_match('/^([1-4CS])\.([1-9])$/iD', $code, $parts)) {
                throw ValidationException::withMessages([
                    'code' => 'Ongeldige leerjaarcode: '.$code.'. Gebruik bijvoorbeeld 4.1, 4.2, 4.3 of S.1.',
                ]);
            }
            $grade = strtoupper($parts[1]);
            $studyYear = (int) $parts[2];
            $gradeConfig = EducationDomainGrade::where('school_id', $school->id)
                ->where('education_domain_id', $program->education_domain_id)
                ->where('grade_code', $grade)->first();
            if ($gradeConfig) {
                $maxYear = $program->audience === 'adult' && $gradeConfig->years_adult !== null
                    ? (int) $gradeConfig->years_adult
                    : max((int) $gradeConfig->years_youth, (int) $gradeConfig->years_adult);
                if ($studyYear > $maxYear) {
                    throw ValidationException::withMessages([
                        'code' => $code.' is niet mogelijk: de instellingen van dit domein laten maximaal '.$maxYear.' leerjaren toe voor deze graad.',
                    ]);
                }
            }
            if (EducationGradeYear::where('school_id', $school->id)
                ->where('education_program_id', $program->id)
                ->where('education_option_id', $optionId)->where('code', $code)->exists()) {
                throw ValidationException::withMessages([
                    'code' => 'Leerjaar '.$code.' bestaat al bij deze studierichting en optie.',
                ]);
            }
            $records[] = [
                'school_id' => $school->id,
                'education_program_id' => $program->id,
                'education_option_id' => $optionId,
                'code' => $code,
                'grade' => $grade,
                'study_year' => $studyYear,
                'is_active' => true,
            ];
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($school, $records) {
            foreach ($records as $attributes) {
                $record = EducationGradeYear::create($attributes);
                AccessAudit::record('education.grade_year.created', $school, null, ['grade_year_id' => $record->id]);
            }
        });
        return $this->done($r, $school, count($records).' leerjaar(en) toegevoegd.');
    }

    public function storeOffering(Request $r): RedirectResponse
    {
        $school=$this->school($r,true);
        $data=$r->validate([
            'education_grade_year_id'=>['required','integer'],
            'education_subject_id'=>['required','integer'],
            'school_year'=>['required','regex:/^20[0-9]{2}-20[0-9]{2}$/'],
            'hours_per_week'=>['nullable','numeric','min:0.5','max:40'],
            'is_elective'=>['nullable','boolean'],
            'allow_alternative_context'=>['nullable','boolean'],
        ]);
        [$start,$end]=array_map('intval',explode('-',$data['school_year']));
        if($end!==$start+1) throw ValidationException::withMessages(['school_year'=>'Ongeldig schooljaar.']);
        $grade=EducationGradeYear::where('school_id',$school->id)->findOrFail($data['education_grade_year_id']);
        $subject=EducationSubject::where('school_id',$school->id)->findOrFail($data['education_subject_id']);
        $program=$grade->program;
        if ((int)$program->education_domain_id !== (int)$subject->education_domain_id) {
            throw ValidationException::withMessages(['education_subject_id'=>'Het vak behoort niet tot hetzelfde domein als de opleiding.']);
        }
        $offering=EducationSubjectOffering::firstOrCreate([
            'education_grade_year_id'=>$grade->id,
            'education_subject_id'=>$subject->id,
            'school_year'=>$data['school_year'],
        ],[
            'school_id'=>$school->id,'hours_per_week'=>$data['hours_per_week']??null,
            'is_elective'=>$r->boolean('is_elective'),
            'allow_alternative_context'=>$r->boolean('allow_alternative_context'),
            'is_active'=>true,
        ]);
        AccessAudit::record('education.offering.saved',$school,null,['offering_id'=>$offering->id]);
        return $this->done($r,$school,'Vak toegevoegd aan het leerjaarprogramma.');
    }

    public function updateOffering(Request $r, EducationSubjectOffering $offering): RedirectResponse
    {
        $school=$this->school($r,true);
        abort_unless((int)$offering->school_id===$school->id,404);
        $data=$r->validate([
            'hours_per_week'=>['nullable','numeric','min:0.5','max:40'],
            'is_active'=>['required','boolean'],
            'is_elective'=>['required','boolean'],
            'allow_alternative_context'=>['required','boolean'],
        ]);
        $offering->update($data);
        AccessAudit::record('education.offering.updated',$school,null,['offering_id'=>$offering->id]);
        return $this->done($r,$school,'Vakprogramma bijgewerkt.');
    }

    public function updateGradeYear(Request $r, EducationGradeYear $gradeYear): RedirectResponse
    {
        $school=$this->school($r,true);
        abort_unless((int)$gradeYear->school_id===$school->id,404);
        $data=$r->validate([
            'education_option_id'=>['sometimes','nullable','integer'],
            'code'=>['required','string','max:20','regex:/^(?:[1-4]\\.[1-9]|[CS]\\.[1-9])$/iD'],
            'grade'=>['nullable','string','max:20'],
            'study_year'=>['nullable','integer','min:1','max:9'],
            'is_active'=>['required','boolean'],
        ]);
        preg_match('/^([1-4CS])\\.([1-9])$/iD', $data['code'], $parts);
        $data['code']=strtoupper($data['code']);
        $data['grade']=strtoupper($parts[1]);
        $data['study_year']=(int)$parts[2];
        $gradeConfig=EducationDomainGrade::where('school_id',$school->id)
            ->where('education_domain_id',$gradeYear->program->education_domain_id)
            ->where('grade_code',$data['grade'])->first();
        if ($gradeConfig) {
            $maxYear=$gradeYear->program->audience==='adult' && $gradeConfig->years_adult !== null
                ? (int)$gradeConfig->years_adult
                : max((int)$gradeConfig->years_youth, (int)$gradeConfig->years_adult);
            if ($data['study_year'] > $maxYear) {
                throw ValidationException::withMessages([
                    'code'=>'Deze code valt buiten het aantal leerjaren dat voor deze domeingraad is ingesteld.',
                ]);
            }
        }
        $optionId = array_key_exists('education_option_id', $data)
            ? $data['education_option_id'] : $gradeYear->education_option_id;
        if ($optionId !== null) {
            EducationOption::where('school_id', $school->id)
                ->where('education_program_id', $gradeYear->education_program_id)
                ->findOrFail($optionId);
        }
        if (EducationGradeYear::where('school_id', $school->id)
            ->where('education_program_id', $gradeYear->education_program_id)
            ->where('education_option_id', $optionId)
            ->where('code', $data['code'])
            ->where('id', '!=', $gradeYear->id)->exists()) {
            throw ValidationException::withMessages([
                'education_option_id'=>'Dit leerjaar bestaat al bij deze studierichting en optie.',
            ]);
        }
        $data['education_option_id'] = $optionId;
        $gradeYear->update($data);
        AccessAudit::record('education.grade_year.updated',$school,null,['grade_year_id'=>$gradeYear->id]);
        return $this->done($r,$school,'Leerjaar bijgewerkt.');
    }
}
