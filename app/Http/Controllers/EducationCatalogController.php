<?php

namespace App\Http\Controllers;

use App\Models\EducationDomain;
use App\Models\EducationOption;
use App\Models\EducationSubject;
use App\Models\School;
use App\Support\AccessAudit;
use App\Support\DkoEvaluationType;
use App\Support\SchoolAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;

class EducationCatalogController extends Controller
{
    private function platform(Request $request): bool
    {
        return $request->routeIs('platform.education.*');
    }

    private function context(Request $request, bool $write = false): array
    {
        if ($this->platform($request)) {
            abort_unless($request->user()?->is_active && $request->user()->isPlatformAdmin(), 403);
            $schoolId = $request->input('school_id');
            $school = $schoolId ? School::findOrFail($schoolId) : School::orderByDesc('is_active')->orderBy('name')->firstOrFail();
            return [$school, true];
        }

        $school = School::findOrFail($request->session()->get('active_school_id'));
        $permission = $write ? 'groups.manage' : 'groups.view';
        abort_unless(SchoolAccess::allows($request->user(), $school, $permission)
            || SchoolAccess::allows($request->user(), $school, 'school.settings'), 403);
        return [$school, false];
    }

    private function redirectTo(Request $request, School $school): RedirectResponse
    {
        $route = $this->platform($request) ? 'platform.education.index' : 'school.education.index';
        $section = str_contains((string) $request->route()?->getName(), '.domains.') ? 'domains' : 'subjects';
        $params = ($this->platform($request) ? ['school_id' => $school->id] : []) + ['view' => $section];
        return redirect()->to(route($route, $params).'#ed-'.$section);
    }

    /** Actual teaching combinations, scoped identically to active assignments. */
    private function teachingQuery(School $school,string $year): \Illuminate\Database\Query\Builder
    {
        return DB::table('student_subject_assignments as a')
            ->join('student_subject_enrollments as e',fn($j)=>$j->on('e.id','=','a.student_subject_enrollment_id')->on('e.school_id','=','a.school_id'))
            ->join('student_school_years as y',fn($j)=>$j->on('y.id','=','e.student_school_year_id')->on('y.school_id','=','a.school_id'))
            ->join('students as s',fn($j)=>$j->on('s.id','=','y.student_id')->on('s.school_id','=','a.school_id'))
            ->join('education_subjects as v',fn($j)=>$j->on('v.id','=','e.education_subject_id')->on('v.school_id','=','a.school_id'))
            ->join('education_domains as d',fn($j)=>$j->on('d.id','=','v.education_domain_id')->on('d.school_id','=','a.school_id'))
            ->join('school_locations as l',fn($j)=>$j->on('l.id','=','a.school_location_id')->on('l.school_id','=','a.school_id'))
            ->join('school_user as m',fn($j)=>$j->on('m.user_id','=','a.teacher_user_id')->on('m.school_id','=','a.school_id'))
            ->join('users as t','t.id','=','m.user_id')
            ->where('a.school_id',$school->id)->where('y.school_year',$year)
            ->whereNull('a.ended_at')->whereNull('s.deleted_at')->where('s.is_active',true)
            ->where('e.is_active',true)->where('y.status','enrolled')->where('v.is_active',true)
            ->where('d.is_active',true)->where('l.is_active',true)->where('m.is_active',true)
            ->whereNull('m.dko3_hidden_at')->where('t.is_active',true);
    }

    public function index(Request $request): View
    {
        [$school, $platform] = $this->context($request);
        $filters = $request->validate([
            'q' => ['nullable','string','max:120'],
            'view' => ['nullable', Rule::in(['all','domains','subjects'])],
            'domain_id' => ['nullable','integer'],
            'school_year' => ['nullable','regex:/^20[0-9]{2}-20[0-9]{2}$/D'],
            'location_id' => ['nullable','integer','min:1'],
            'teacher_id' => ['nullable','integer','min:1'],
            'status' => ['nullable', Rule::in(['all','active','inactive'])],
            'sort' => ['nullable', Rule::in(['domain','name','discipline','status','option','evaluation_type'])],
            'discipline' => ['nullable', 'string', 'max:120'],
            'subject_category' => ['nullable','string','max:150'],
            'music_style' => ['nullable','string','max:150'],
            'instrument_name' => ['nullable','string','max:150'],
            'evaluation_type' => ['nullable', Rule::in(['icj','kcj'])],
            'option_name' => ['nullable','string','max:150'],
            'direction' => ['nullable', Rule::in(['asc','desc'])],
        ]);
        $view = $filters['view'] ?? 'all';
        $search = trim($filters['q'] ?? '');
        $selectedDomain = $filters['domain_id'] ?? null;
        $selectedOption = $filters['option_name'] ?? null;
        $selectedDiscipline = $filters['discipline'] ?? '';
        $metadataFilters = array_intersect_key($filters,array_flip(['subject_category','music_style','instrument_name']));
        $metadataChoices = [];
        foreach (['subject_category','music_style','instrument_name'] as $field) {
            $metadataChoices[$field]=EducationSubject::where('school_id',$school->id)->whereNotNull($field)->where($field,'<>','')->distinct()->orderBy($field)->pluck($field);
        }
        $selectedEvaluationType = $filters['evaluation_type'] ?? '';
        $statusFilter = $filters['status'] ?? 'all';
        $sort = $filters['sort'] ?? 'domain';
        $direction = $filters['direction'] ?? 'asc';
        if ($selectedDomain !== null) {
            EducationDomain::where('school_id', $school->id)->findOrFail($selectedDomain);
        }
        if ($selectedOption !== null && ! EducationOption::where('school_id', $school->id)->where('name', $selectedOption)->exists()) {
            abort(422, 'Ongeldige optie.');
        }
        $showSubjects = $view !== 'domains';
        $years = $showSubjects ? DB::table('student_school_years')->where('school_id',$school->id)
            ->distinct()->orderByDesc('school_year')->pluck('school_year') : collect();
        $locationYear = $filters['school_year'] ?? $years->first();
        $selectedLocation = $filters['location_id'] ?? null;
        $selectedTeacher = $filters['teacher_id'] ?? null;
        $canViewAssignments = $platform || (SchoolAccess::allows($request->user(),$school,'students.manage') &&
            (SchoolAccess::allows($request->user(),$school,'groups.manage') || SchoolAccess::allows($request->user(),$school,'school.settings')));
        $locations = collect(); $teachers = collect(); $teaching = null;
        if ($showSubjects) {
            if ($selectedLocation) \App\Models\SchoolLocation::where('school_id',$school->id)->findOrFail($selectedLocation);
            if ($selectedTeacher) abort_unless($school->users()->where('users.id',$selectedTeacher)->exists(),404);
            if ($locationYear) {
                $teaching = $this->teachingQuery($school,$locationYear);
                $locations = (clone $teaching)->select('l.id','l.name')->distinct()->orderBy('l.name')->get();
                $teachers = (clone $teaching)->select('t.id','t.first_name','t.last_name')->distinct()->orderBy('t.last_name')->orderBy('t.first_name')->get();
            }
        }
        $options = $showSubjects ? EducationOption::where('school_id', $school->id)
            ->with('program.domain')->orderBy('name')->get() : collect();
        $optionChoices = $options->unique(fn ($option) => $option->program?->education_domain_id.'|'.mb_strtolower($option->name))->values();
        $disciplines = $showSubjects ? EducationSubject::where('school_id', $school->id)
            ->whereNotNull('discipline')->where('discipline', '<>', '')
            ->distinct()->orderBy('discipline')->pluck('discipline') : collect();
        $domains = EducationDomain::where('school_id', $school->id)
            ->withCount('subjects')->orderBy('name')->get();
        $subjectsQuery = EducationSubject::where('school_id', $school->id)
            ->with(['domain','option.program'])
            ->when($selectedOption !== null, fn ($q) => $q->where(function ($nested) use ($selectedOption) {
                $nested->where('option_name', $selectedOption)
                    ->orWhereHas('option', fn ($option) => $option->where('name', $selectedOption));
            }))
            ->when($selectedDomain !== null, fn ($q) => $q->where('education_domain_id', $selectedDomain))
            ->when($selectedDiscipline !== '', fn ($q) => $q->where('discipline', $selectedDiscipline))
            ->when($selectedEvaluationType !== '', fn ($q) => $q->where('evaluation_type', $selectedEvaluationType))
            ->when($statusFilter !== 'all', fn ($q) => $q->where('is_active', $statusFilter === 'active'))
            ->when($search !== '', function ($q) use ($search) {
                $term = '%'.addcslashes($search, '%_\\\\').'%';
                $q->where(fn ($nested) => $nested->where('name', 'like', $term)
                    ->orWhere('code', 'like', $term)
                    ->orWhere('discipline', 'like', $term)
                    ->orWhere('dko3_official_name', 'like', $term)
                    ->orWhere('dko3_subject_code', 'like', $term)
                    ->orWhere('subject_category', 'like', $term)
                    ->orWhere('music_style', 'like', $term)
                    ->orWhere('instrument_name', 'like', $term)
                    ->orWhere('option_name', 'like', $term)
                    ->orWhereHas('option', fn ($option) => $option->where('name', 'like', $term))
                    ->orWhereHas('domain', fn ($domain) => $domain->where('name', 'like', $term)));
            });
        foreach ($metadataFilters as $field=>$value) {
            if ($value!==null && $value!=='') $subjectsQuery->where($field,$value);
        }
        if ($showSubjects && ($selectedLocation || $selectedTeacher)) {
            if (!$teaching) {
                $subjectsQuery->whereRaw('1 = 0');
            } else {
                $matching=(clone $teaching)
                    ->when($selectedLocation,fn($q)=>$q->where('l.id',$selectedLocation))
                    ->when($selectedTeacher,fn($q)=>$q->where('t.id',$selectedTeacher));
                $subjectsQuery->whereIn('education_subjects.id',$matching->select('e.education_subject_id'));
            }
        }
        if ($sort === 'domain') {
            $subjectsQuery->orderBy(EducationDomain::select('name')
                ->whereColumn('education_domains.id', 'education_subjects.education_domain_id'), $direction)
                ->orderBy('name');
        } elseif ($sort === 'option') {
            $subjectsQuery->orderBy('option_name', $direction)->orderBy('name');
        } elseif ($sort === 'discipline') {
            $subjectsQuery->orderBy('discipline', $direction)->orderBy('name');
        } elseif ($sort === 'evaluation_type') {
            $subjectsQuery->orderBy('evaluation_type', $direction)->orderBy('name');
        } elseif ($sort === 'status') {
            $subjectsQuery->orderBy('is_active', $direction)->orderBy('name');
        } else {
            $subjectsQuery->orderBy('name', $direction);
        }
        $subjects = $showSubjects ? $subjectsQuery->orderBy('id')->paginate(40)->withQueryString() : collect();
        // Show all actual combinations of each matched subject, even when
        // a location/teacher filter has narrowed the catalog.
        $subjectLocations = collect();
        if ($teaching && $subjects->isNotEmpty()) {
            $subjectLocations = (clone $teaching)
                ->whereIn('e.education_subject_id',$subjects->pluck('id'))
                ->select('e.education_subject_id','l.id as location_id','l.name','t.id as teacher_id','t.first_name','t.last_name')
                ->selectRaw('COUNT(*) as assignments')
                ->groupBy('e.education_subject_id','l.id','l.name','t.id','t.first_name','t.last_name')
                ->orderBy('l.name')->orderBy('t.last_name')->orderBy('t.first_name')->get()->groupBy('education_subject_id');
        }
        $canManage = $platform
            || SchoolAccess::allows($request->user(), $school, 'groups.manage')
            || SchoolAccess::allows($request->user(), $school, 'school.settings');

        return view('education.index', [
            'school' => $school, 'platform' => $platform, 'catalogView' => $view,
            'layout' => $platform ? 'layouts.platform' : 'layouts.school',
            'schools' => $platform ? School::orderByDesc('is_active')->orderBy('name')->get() : collect(),
            'domains' => $domains, 'disciplines' => $disciplines, 'options' => $options, 'optionChoices' => $optionChoices, 'subjects' => $subjects, 'canManage' => $canManage,
            'subjectLocations' => $subjectLocations, 'locationYear' => $locationYear,
            'years'=>$years, 'locations'=>$locations, 'teachers'=>$teachers, 'canViewAssignments'=>$canViewAssignments,
            'metadataChoices'=>$metadataChoices,'metadataFilters'=>$metadataFilters,
            'catalogFilters' => compact('search','selectedDomain','selectedOption','selectedDiscipline','selectedEvaluationType','statusFilter','sort','direction','selectedLocation','selectedTeacher'),
        ]);
    }

    public function storeDomain(Request $request): RedirectResponse
    {
        [$school] = $this->context($request, true);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('education_domains', 'name')->where('school_id', $school->id)],
            'code' => ['nullable', 'string', 'max:50'],
        ]);
        $domain = EducationDomain::create($data + ['school_id' => $school->id, 'is_active' => true]);
        AccessAudit::record('education.domain.created', $school, null, ['domain_id' => $domain->id]);
        return $this->redirectTo($request, $school)->with('success', 'Domein toegevoegd.');
    }

    public function updateDomain(Request $request, EducationDomain $domain): RedirectResponse
    {
        [$school] = $this->context($request, true);
        abort_unless((int) $domain->school_id === (int) $school->id, 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('education_domains', 'name')->where('school_id', $school->id)->ignore($domain->id)],
            'code' => ['nullable', 'string', 'max:50'],
            'is_active' => ['required', 'boolean'],
        ]);
        $domain->update($data);
        AccessAudit::record('education.domain.updated', $school, null, ['domain_id' => $domain->id]);
        return $this->redirectTo($request, $school)->with('success', 'Domein bijgewerkt.');
    }

    /** Opties horen bij één studierichting; controleer altijd school én domein. */
    private function validOption(School $school, int $domainId, ?int $optionId): ?int
    {
        if ($optionId === null) return null;
        $option = EducationOption::with('program')
            ->where('school_id', $school->id)->findOrFail($optionId);
        if ((int) $option->program?->education_domain_id !== $domainId) {
            throw ValidationException::withMessages([
                'education_option_id' => 'De gekozen optie hoort niet bij het domein van dit vak.',
            ]);
        }
        return $option->id;
    }

    /** A vak-optie is a school/domain-wide label, not a particular program. */
    private function validOptionName(School $school, int $domainId, ?string $name): ?string
    {
        $name = trim($name ?? '');
        if ($name === '') return null;
        $option = EducationOption::where('school_id', $school->id)
            ->where('name', $name)
            ->whereHas('program', fn ($q) => $q->where('school_id', $school->id)->where('education_domain_id', $domainId))
            ->first();
        if (! $option) {
            throw ValidationException::withMessages(['option_name' => 'De gekozen optie hoort niet bij dit domein of deze academie.']);
        }
        return $option->name;
    }

    public function storeSubject(Request $request): RedirectResponse
    {
        [$school] = $this->context($request, true);
        $data = $request->validate([
            'education_domain_id' => ['required', 'integer'],
            'education_option_id' => ['nullable','integer'],
            'option_name' => ['nullable','string','max:150'],
            'name' => ['required', 'string', 'max:200'],
            'code' => ['nullable', 'string', 'max:60'],
            'discipline' => ['nullable', 'string', 'max:120'],
            'subject_category' => ['nullable','string','max:150'],
            'music_style' => ['nullable','string','max:150'],
            'instrument_name' => ['nullable','string','max:150'],
            'evaluation_type' => ['nullable', Rule::in(['icj', 'kcj'])],
        ]);
        $domain = EducationDomain::where('school_id', $school->id)
            ->whereKey($data['education_domain_id'])->firstOrFail();
        if (! empty($data['education_option_id'])) {
            $optionId = $this->validOption($school, (int) $domain->id, (int) $data['education_option_id']);
            $data['option_name'] = EducationOption::findOrFail($optionId)->name;
        } else {
            $data['option_name'] = $this->validOptionName($school, (int) $domain->id, $data['option_name'] ?? null);
            $data['education_option_id'] = null;
        }
        if (! $domain->is_active) {
            throw ValidationException::withMessages(['education_domain_id' => 'Kies een actief domein.']);
        }
        $exists = EducationSubject::where('school_id', $school->id)
            ->where('education_domain_id', $domain->id)
            ->where('name', $data['name'])
            ->where('discipline', $data['discipline'] ?? null)
            ->where('option_name', $data['option_name'])->exists();
        if ($exists) {
            throw ValidationException::withMessages(['name' => 'Dit vak bestaat al in dit domein.']);
        }
        $subject = EducationSubject::create(array_merge($data, [
            'school_id' => $school->id, 'is_active' => true,
            'evaluation_type' => $data['evaluation_type'] ?? DkoEvaluationType::forSubjectName($data['name']),
        ]));
        AccessAudit::record('education.subject.created', $school, null, ['subject_id' => $subject->id]);
        return $this->redirectTo($request, $school)->with('success', 'Vak toegevoegd.');
    }

    public function updateSubject(Request $request, EducationSubject $subject): RedirectResponse
    {
        [$school] = $this->context($request, true);
        abort_unless((int) $subject->school_id === (int) $school->id, 404);
        $data = $request->validate([
            'education_domain_id' => ['required', 'integer'],
            'education_option_id' => ['nullable','integer'],
            'option_name' => ['nullable','string','max:150'],
            'name' => ['required', 'string', 'max:200'],
            'code' => ['nullable', 'string', 'max:60'],
            'discipline' => ['nullable', 'string', 'max:120'],
            'subject_category' => ['nullable','string','max:150'],
            'music_style' => ['nullable','string','max:150'],
            'instrument_name' => ['nullable','string','max:150'],
            'evaluation_type' => ['nullable', Rule::in(['kcj','icj'])],
            'is_active' => ['required', 'boolean'],
        ]);
        EducationDomain::where('school_id', $school->id)
            ->whereKey($data['education_domain_id'])->firstOrFail();
        if (! empty($data['education_option_id'])) {
            $optionId = $this->validOption($school, (int) $data['education_domain_id'], (int) $data['education_option_id']);
            $data['option_name'] = EducationOption::findOrFail($optionId)->name;
        } else {
            $data['option_name'] = $this->validOptionName($school, (int) $data['education_domain_id'], $data['option_name'] ?? null);
            $data['education_option_id'] = null;
        }
        $exists = EducationSubject::where('school_id', $school->id)
            ->where('education_domain_id', $data['education_domain_id'])
            ->where('name', $data['name'])
            ->where('discipline', $data['discipline'] ?? null)
            ->where('option_name', $data['option_name'])
            ->whereKeyNot($subject->id)->exists();
        if ($exists) {
            throw ValidationException::withMessages(['name' => 'Dit vak bestaat al in dit domein.']);
        }
        $subject->update(array_merge($data, [
            'evaluation_type' => $data['evaluation_type'] ?? $subject->evaluation_type,
        ]));
        AccessAudit::record('education.subject.updated', $school, null, ['subject_id' => $subject->id]);
        return $this->redirectTo($request, $school)->with('success', 'Vak bijgewerkt.');
    }
    /**
     * Verwijder uitsluitend een ongebruikt domein. Bestaande vakken,
     * graden, opleidingen of leerlinginschrijvingen blokkeren de actie.
     */
    public function destroyDomain(Request $request, EducationDomain $domain): RedirectResponse
    {
        [$school] = $this->context($request, true);
        abort_unless((int) $domain->school_id === (int) $school->id, 404);
        $request->validate(['confirm_delete' => ['required', 'accepted']]);

        try {
            DB::transaction(function () use ($domain, $school) {
                DB::table('schools')->where('id', $school->id)->lockForUpdate()->first();
                $dependencies = [
                    'vakken' => DB::table('education_subjects')->where('school_id', $school->id)->where('education_domain_id', $domain->id)->exists(),
                    'graden' => DB::table('education_domain_grades')->where('school_id', $school->id)->where('education_domain_id', $domain->id)->exists(),
                    'studierichtingen' => DB::table('education_programs')->where('school_id', $school->id)->where('education_domain_id', $domain->id)->exists(),
                    'leerlinginschrijvingen' => DB::table('student_domain_enrollments')->where('school_id', $school->id)->where('education_domain_id', $domain->id)->exists(),
                ];
                $used = array_keys(array_filter($dependencies));
                if ($used) {
                    throw ValidationException::withMessages([
                        'domain' => 'Dit domein heeft gekoppelde '.implode(', ', $used).'. Zet het op Inactief om de historiek te bewaren.',
                    ]);
                }
                $domain->delete();
                AccessAudit::record('education.domain.deleted', $school, null, ['domain_id' => $domain->id]);
            });
        } catch (QueryException $e) {
            throw ValidationException::withMessages([
                'domain' => 'Verwijderen is niet mogelijk omdat er nog gekoppelde gegevens bestaan. Zet het domein op Inactief.',
            ]);
        }

        return $this->redirectTo($request, $school)->with('success', 'Ongebruikt domein verwijderd.');
    }

    /**
     * Verwijder alleen vakken zonder aanbod- of inschrijvingshistoriek.
     */
    public function destroySubject(Request $request, EducationSubject $subject): RedirectResponse
    {
        [$school] = $this->context($request, true);
        abort_unless((int) $subject->school_id === (int) $school->id, 404);
        $request->validate(['confirm_delete' => ['required', 'accepted']]);

        try {
            DB::transaction(function () use ($subject, $school) {
                DB::table('schools')->where('id', $school->id)->lockForUpdate()->first();
                $dependencies = [
                    'leerlinginschrijvingen' => DB::table('student_subject_enrollments')->where('school_id', $school->id)->where('education_subject_id', $subject->id)->exists(),
                    'vakkenaanbod' => DB::table('education_subject_offerings')->where('school_id', $school->id)->where('education_subject_id', $subject->id)->exists(),
                    'leerjaren per vak' => DB::table('education_subject_grade_years')->where('school_id', $school->id)->where('education_subject_id', $subject->id)->exists(),
                ];
                $used = array_keys(array_filter($dependencies));
                if ($used) {
                    throw ValidationException::withMessages([
                        'subject' => 'Dit vak heeft gekoppelde '.implode(' en ', $used).'. Zet het op Inactief om de historiek te bewaren.',
                    ]);
                }
                $subject->delete();
                AccessAudit::record('education.subject.deleted', $school, null, ['subject_id' => $subject->id]);
            });
        } catch (QueryException $e) {
            throw ValidationException::withMessages([
                'subject' => 'Verwijderen is niet mogelijk omdat er nog gekoppelde gegevens bestaan. Zet het vak op Inactief.',
            ]);
        }

        return $this->redirectTo($request, $school)->with('success', 'Ongebruikt vak verwijderd.');
    }

}
