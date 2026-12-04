<?php

namespace App\Http\Controllers;

use App\Models\EducationDomain;
use App\Models\EducationSubject;
use App\Models\School;
use App\Models\SchoolLocation;
use App\Models\Student;
use App\Models\StudentDomainEnrollment;
use App\Models\StudentSchoolYear;
use App\Models\StudentSubjectEnrollment;
use App\Support\AccessAudit;
use App\Support\Dko3EducationSpreadsheet;
use App\Support\SchoolAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class Dko3EducationImportController extends Controller
{
    private function platform(Request $request): bool { return $request->routeIs('platform.education.*'); }

    private function school(Request $request): School
    {
        if ($this->platform($request)) {
            abort_unless($request->user()?->is_active && $request->user()->isPlatformAdmin(), 403);
            $schoolId = $request->input('school_id');
            return $schoolId
                ? School::findOrFail($schoolId)
                : School::orderByDesc('is_active')->orderBy('name')->firstOrFail();
        }
        $school = School::findOrFail($request->session()->get('active_school_id'));
        abort_unless(SchoolAccess::allows($request->user(), $school, 'groups.manage')
            || SchoolAccess::allows($request->user(), $school, 'students.manage'), 403);
        return $school;
    }

    private function base(Request $request, School $school): array
    {
        return ['school'=>$school, 'platform'=>$this->platform($request),
            'layout'=>$this->platform($request) ? 'layouts.platform' : 'layouts.school'];
    }

    private function route(Request $request, string $name): string
    {
        return ($this->platform($request) ? 'platform.education.' : 'school.education.').$name;
    }

    private function params(Request $request, School $school, array $extra = []): array
    {
        return ($this->platform($request) ? ['school_id'=>$school->id] : []) + $extra;
    }

    public function form(Request $request): View|RedirectResponse
    {
        $school = $this->school($request);
        if ($request->query('mode')==='subjects') {
            return redirect()->route($this->route($request,'wizard.index'),$this->params($request,$school));
        }
        return view('education.import', $this->base($request, $school));
    }

    private function year(string $value): string
    {
        if (! preg_match('/^(20[0-9]{2})-(20[0-9]{2})$/D', $value, $m) || (int)$m[2] !== (int)$m[1] + 1) {
            throw ValidationException::withMessages(['school_year'=>'Ongeldig schooljaar, gebruik bijvoorbeeld 2026-2027.']);
        }
        return $value;
    }

    private static function normalized(string $name): string
    {
        return preg_replace('/\\s+/u',' ', mb_strtolower(trim($name)));
    }

    /**
     * Sommige oudere domeinrecords bewaren "Muziek(Mu)" als code in plaats
     * van "Mu". Interpreteer beide zonder de originele database te wijzigen.
     */
    private static function normalizedDomainCode(?string $code): string
    {
        $code = trim((string) $code);
        if (preg_match('/\\(([A-Za-z]{2,8})\\)\\s*$/u', $code, $matches)) {
            return self::normalized($matches[1]);
        }
        return self::normalized($code);
    }

    /**
     * Niet matchen op een gedeeltelijke naam. In het echte DKO3-vakkenbestand
     * ontbreken stamnummers; dubbelzinnige namen blijven dus onopgelost.
     */
    private function resolve(School $school, string $year, string $type, array $rows, array $overrides = []): array
    {
        $errors = [];
        $resolved = [];
        $students = Student::withTrashed()->where('school_id',$school->id)->get();
        $byNumber = $students->keyBy('dko3_stamnummer');
        $byName = $students->groupBy(fn ($s) => self::normalized($s->last_name.', '.$s->first_name));
        $domains = EducationDomain::where('school_id',$school->id)->get();
        $subjects = EducationSubject::where('school_id',$school->id)->get();
        $locations = SchoolLocation::where('school_id',$school->id)->get();
        $teachers = $school->users()->where('school_user.is_active',true)
            ->whereNull('school_user.dko3_hidden_at')->get();
        foreach ($rows as $row) {
            $issues = [];
            $mapped = [];
            if ($type === 'domains') {
                $student = $byNumber->get($row['number']);
                $domainMatches = $domains->filter(fn ($candidate) =>
                    self::normalizedDomainCode($candidate->code) === self::normalized($row['domain_code'])
                    && self::normalized($candidate->name) === self::normalized($row['domain_name']));
                $domain = $domainMatches->count() === 1 ? $domainMatches->first() : null;
                if ($student && $student->trashed()) {
                    $issues[] = 'Leerlingdossier is verwijderd: herstel deze leerling eerst via Leerlingen → Status Verwijderd';
                }
                if (! $student) {
                    if (($row['first_name'] ?? '') === '' || ($row['last_name'] ?? '') === '') {
                        $issues[] = 'Onbekend stamnummer: naam en voornaam ontbreken om leerling aan te maken';
                    } else {
                        $mapped['new_student'] = [
                            'dko3_stamnummer'=>$row['number'],
                            'first_name'=>$row['first_name'],
                            'last_name'=>$row['last_name'],
                        ];
                    }
                }
                if (! $domain) {
                    $issues[] = $domainMatches->count() > 1
                        ? 'Meerdere domeinen met dezelfde naam en code: '.$row['domain'].'; maak de dubbele domeinen eenduidig'
                        : 'Domein/code niet gevonden ('.$row['domain'].'). Controleer de domeinnaam en code bij Domeinen en vakken';
                }
                if ($student) $mapped['student_id'] = $student->id;
                if ($domain) $mapped['domain_id'] = $domain->id;
            } else {
                $matches = $byName->get(self::normalized($row['student']), collect());
                $choice = isset($overrides[$row['line']]) ? (int)$overrides[$row['line']] : null;
                $chosen = $choice ? $matches->first(fn ($candidate) => (int)$candidate->id === $choice) : null;
                $student = $matches->count() === 1 ? $matches->first() : $chosen;
                if ($student && $student->trashed()) $issues[] = 'Leerlingdossier is verwijderd: herstel de leerling eerst';
                if (! $student) $issues[] = $matches->count() === 0
                    ? 'Leerling niet gevonden'
                    : 'Dubbele leerlingnaam: kies het juiste stamnummer';
                $mapped['student_candidates'] = $matches->count() > 1
                    ? $matches->map(fn ($candidate) => [
                        'id'=>$candidate->id,
                        'number'=>$candidate->dko3_stamnummer,
                        'name'=>$candidate->full_name,
                    ])->values()->all()
                    : [];
                $subjectMatches = $subjects->filter(fn ($s) =>
                    self::normalized($s->name) === self::normalized($row['subject']));
                if ($subjectMatches->count() !== 1) $issues[] = 'Vak niet eenduidig gekoppeld aan domein: '.$row['subject'];
                $locMatches = $locations->filter(fn ($l) => self::normalized($l->name) === self::normalized($row['location']));
                if ($locMatches->count() !== 1) $issues[] = 'Vestigingsplaats niet eenduidig gevonden: '.$row['location'];
                $teacherMatches = $teachers->filter(fn ($u) =>
                    self::normalized($u->last_name.', '.$u->first_name) === self::normalized($row['teacher']));
                if ($teacherMatches->count() !== 1) $issues[] = 'Leerkracht niet eenduidig gevonden: '.$row['teacher'];
                if ($student) $mapped['student_id'] = $student->id;
                if ($subjectMatches->count() === 1) $mapped['subject_id'] = $subjectMatches->first()->id;
                if ($locMatches->count() === 1) $mapped['location_id'] = $locMatches->first()->id;
                if ($teacherMatches->count() === 1) $mapped['teacher_id'] = $teacherMatches->first()->id;
                // Een vak kan meerdere docenten hebben; key wordt gevormd uit alle relaties.
                if (! preg_match('/^(?:[1-4]\\.[1-9]|[CS]\\.[1-9])$/iD',$row['grade'])) {
                    $issues[] = 'Ongeldige graad-/leerjaarcode';
                }
            }
            $resolved[] = ['source'=>$row,'ids'=>$mapped,'issues'=>$issues];
            if ($issues && count($errors) < 40) $errors[] = 'Rij '.$row['line'].': '.implode('; ', $issues);
        }
        return [$resolved,$errors,count(array_filter($resolved,fn ($r)=>count($r['issues'])>0))];
    }

    public function preview(Request $request): View|RedirectResponse
    {
        $school = $this->school($request);
        $data = $request->validate([
            'file'=>['required','file','max:5120','mimes:xlsx,csv,txt'],
            'type'=>['required','in:domains,subjects'],
            'school_year'=>['required','string','max:9'],
        ]);
        $year = $this->year($data['school_year']);
        $type = $data['type'];
        $extension = mb_strtolower($data['file']->getClientOriginalExtension());
        if (! in_array($extension,['csv','xlsx'],true)) {
            throw ValidationException::withMessages(['file'=>'Enkel CSV en XLSX zijn toegestaan.']);
        }
        $parsed = Dko3EducationSpreadsheet::read($data['file']->getRealPath(),$extension,$type);
        if ($parsed['total_errors']) {
            return back()->withErrors(['file'=>'De export bevat '.$parsed['total_errors'].' ongeldige rijen; niets opgeslagen.'])
                ->with('import_errors',$parsed['errors']);
        }
        if ($type === 'domains') {
            $byNumber=[];
            foreach ($parsed['rows'] as $entry) {
                if (!isset($entry['first_name'],$entry['last_name'])) continue;
                $identity=mb_strtolower(trim($entry['last_name']).'|'.trim($entry['first_name']));
                if(isset($byNumber[$entry['number']]) && $byNumber[$entry['number']]!==$identity) {
                    return back()->withErrors(['file'=>'Hetzelfde stamnummer heeft verschillende leerlingnamen in de export. Controleer het bestand.']);
                }
                $byNumber[$entry['number']]=$identity;
            }
        }
        [$resolved,$issues,$blocked] = $this->resolve($school,$year,$type,$parsed['rows']);
        $token=Str::random(48);
        Storage::disk('local')->put('education-imports/'.$token.'.json',json_encode([
            'school_id'=>$school->id,'user_id'=>$request->user()->id,'time'=>now()->timestamp,
            'school_year'=>$year,'type'=>$type,'rows'=>$parsed['rows'],
        ],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
        $request->session()->put('education_import_token',$token);
        $deletedStudentNumbers = $type === 'domains'
            ? collect($resolved)->filter(fn ($row) => collect($row['issues'])->contains(fn ($issue) => str_starts_with($issue, 'Leerlingdossier is verwijderd')))
                ->pluck('source.number')->unique()->values()->all()
            : [];
        $canResolve = $type === 'subjects' && $blocked > 0 &&
            collect($resolved)->every(fn ($entry) =>
                ! $entry['issues'] || (
                    count($entry['issues']) === 1 &&
                    str_starts_with($entry['issues'][0], 'Dubbele leerlingnaam') &&
                    count($entry['ids']['student_candidates'] ?? []) > 1
                ));
        // Toon een beperkt voorbeeld en enkele probleemregels; een grote
        // DKO3-import mag niet honderden bijna identieke rijen uittekenen.
        $displayRows = collect($resolved)->take(30)
            ->concat(collect($resolved)->filter(fn ($entry) => count($entry['issues']) > 0)->take(40))
            ->unique(fn ($entry) => $entry['source']['line'])->values()->all();
        return view('education.preview', $this->base($request,$school) + [
            'token'=>$token,'rows'=>$displayRows,'errors'=>$issues,'blocked'=>$blocked,
            'canResolve'=>$canResolve,
            'newStudents'=>$type === 'domains'
                ? collect($resolved)->filter(fn ($row) => isset($row['ids']['new_student']))
                    ->pluck('source.number')->unique()->count()
                : 0,
            'schoolYear'=>$year,'type'=>$type,'total'=>count($parsed['rows']),
            'deletedStudentCount'=>count($deletedStudentNumbers),
            'canRestoreDeleted'=>$type === 'domains' && count($deletedStudentNumbers) > 0
                && collect($resolved)->every(fn ($row) => collect($row['issues'])->every(
                    fn ($issue) => str_starts_with($issue, 'Leerlingdossier is verwijderd')
                ))
                && ($this->platform($request) || SchoolAccess::allows($request->user(), $school, 'students.manage')),
        ]);
    }

    /**
     * Herstel uitsluitend dossiers die in de actuele, ondertekende importsnapshot
     * voorkomen. Doe de import zelf daarna nog via de normale bevestigingsstap.
     */
    public function restoreDeleted(Request $request): View|RedirectResponse
    {
        $school = $this->school($request);
        abort_unless($this->platform($request)
            || SchoolAccess::allows($request->user(), $school, 'students.manage'), 403);
        $data = $request->validate([
            'token' => ['required', 'string', 'size:48'],
            'confirm_restore' => ['required', 'accepted'],
        ]);
        abort_unless(hash_equals((string) $request->session()->get('education_import_token', ''), $data['token']), 419);
        $path = 'education-imports/'.$data['token'].'.json';
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 419);
        $snapshot = json_decode($disk->get($path), true, 512, JSON_THROW_ON_ERROR);
        abort_unless((int) ($snapshot['school_id'] ?? 0) === (int) $school->id
            && (int) ($snapshot['user_id'] ?? 0) === (int) $request->user()->id
            && now()->timestamp - (int) ($snapshot['time'] ?? 0) <= 3600, 419);
        abort_unless(($snapshot['type'] ?? '') === 'domains', 422);
        $rows = $snapshot['rows'] ?? [];
        abort_unless(is_array($rows) && count($rows) > 0 && count($rows) <= 20000, 422);
        [$resolved, , $blocked] = $this->resolve(
            $school, $this->year((string) ($snapshot['school_year'] ?? '')), 'domains', $rows
        );
        // Geen verborgen andere importfouten negeren: enkel verwijderde dossiers herstellen.
        foreach ($resolved as $entry) {
            foreach ($entry['issues'] as $issue) {
                if (! str_starts_with($issue, 'Leerlingdossier is verwijderd')) {
                    throw ValidationException::withMessages([
                        'file' => 'Er zijn ook andere importproblemen. Corrigeer die eerst en controleer de import opnieuw.',
                    ]);
                }
            }
        }
        $numbers = collect($resolved)->filter(fn ($entry) => count($entry['issues']) > 0)
            ->pluck('source.number')->unique()->values()->all();
        if (! count($numbers)) {
            return back()->with('success', 'Er zijn geen verwijderde leerlingen meer in dit bestand.');
        }
        $count = DB::transaction(function () use ($school, $numbers) {
            DB::table('schools')->where('id', $school->id)->lockForUpdate()->first();
            $students = Student::onlyTrashed()
                ->where('school_id', $school->id)->whereIn('dko3_stamnummer', $numbers)->get();
            foreach ($students as $student) {
                $student->restore();
                AccessAudit::record('school.student.restored_from_dko3_preview', $school, null, [
                    'student_id' => $student->id,
                ]);
            }
            return $students->count();
        });
        // Laat direct het herberekende voorbeeld zien: geen tweede bestandsupload nodig.
        [$refreshed, $issues, $remaining] = $this->resolve(
            $school, $this->year((string) $snapshot['school_year']), 'domains', $rows
        );
        $displayRows = collect($refreshed)->take(30)
            ->concat(collect($refreshed)->filter(fn ($entry) => count($entry['issues']) > 0)->take(40))
            ->unique(fn ($entry) => $entry['source']['line'])->values()->all();
        $newStudents = collect($refreshed)->filter(fn ($entry) => isset($entry['ids']['new_student']))
            ->pluck('source.number')->unique()->count();
        $request->session()->flash('success', $count.' leerlingen hersteld. Het importvoorbeeld is opnieuw gecontroleerd.');
        return view('education.preview', $this->base($request, $school) + [
            'token' => $data['token'], 'rows' => $displayRows, 'errors' => $issues,
            'blocked' => $remaining, 'canResolve' => false, 'newStudents' => $newStudents,
            'schoolYear' => $snapshot['school_year'], 'type' => 'domains',
            'total' => count($rows), 'deletedStudentCount' => 0, 'canRestoreDeleted' => false,
        ]);
    }

    public function commit(Request $request): RedirectResponse
    {
        $school=$this->school($request);
        $data=$request->validate([
            'token'=>['required','string','size:48'],
            'confirm'=>['required','accepted'],
            'student_overrides'=>['nullable','array'],
            'student_overrides.*'=>['required','integer','min:1'],
        ]);
        abort_unless(hash_equals((string)$request->session()->get('education_import_token',''),$data['token']),419);
        $path='education-imports/'.$data['token'].'.json';
        $disk=Storage::disk('local');
        abort_unless($disk->exists($path),419);
        $snapshot=json_decode($disk->get($path),true,512,JSON_THROW_ON_ERROR);
        abort_unless((int)($snapshot['school_id']??0)===$school->id &&
            (int)($snapshot['user_id']??0)===$request->user()->id &&
            now()->timestamp-(int)($snapshot['time']??0)<=3600,419);
        $year=$this->year((string)($snapshot['school_year']??''));
        $type=$snapshot['type']??'';
        abort_unless(in_array($type,['domains','subjects'],true),422);
        $rows=$snapshot['rows']??[];
        abort_unless(is_array($rows) && count($rows)>0 && count($rows)<=20000,422);
        [$resolved,$issues,$blocked]=$this->resolve($school,$year,$type,$rows,$data['student_overrides']??[]);
        if ($blocked) {
            return redirect()->route($this->route($request,'imports'), $this->params($request,$school))
                ->withErrors(['file'=>'Import gestopt: '.$blocked.' rijen zijn nog niet eenduidig gekoppeld. Controleer de export en probeer opnieuw.']);
        }
        $count=DB::transaction(function () use ($school,$year,$type,$resolved) {
            DB::table('schools')->where('id',$school->id)->lockForUpdate()->first();
            $count=0;
            foreach ($resolved as $row) {
                $ids=$row['ids'];
                if ($type === 'domains' && isset($ids['new_student'])) {
                    $student=Student::firstOrCreate([
                        'school_id'=>$school->id,
                        'dko3_stamnummer'=>$ids['new_student']['dko3_stamnummer'],
                    ],[
                        'first_name'=>$ids['new_student']['first_name'],
                        'last_name'=>$ids['new_student']['last_name'],
                        'is_active'=>true,
                    ]);
                    $ids['student_id']=$student->id;
                }
                $studentYear=StudentSchoolYear::firstOrCreate(
                    ['student_id'=>$ids['student_id'],'school_year'=>$year],
                    ['school_id'=>$school->id,'status'=>'enrolled']);
                if ($type==='domains') {
                    StudentDomainEnrollment::firstOrCreate([
                        'student_school_year_id'=>$studentYear->id,
                        'education_domain_id'=>$ids['domain_id']],
                        ['school_id'=>$school->id,'is_active'=>true]);
                } else {
                    $subject=EducationSubject::where('school_id',$school->id)
                        ->findOrFail($ids['subject_id']);
                    $enrollment=StudentSubjectEnrollment::firstOrCreate([
                        'student_school_year_id'=>$studentYear->id,
                        'education_subject_id'=>$subject->id],
                        ['school_id'=>$school->id,'grade'=>$row['source']['grade'],
                         'study_year'=>$row['source']['grade'],'is_active'=>true]);
                    $identity=[
                        'student_subject_enrollment_id'=>$enrollment->id,
                        'teacher_user_id'=>$ids['teacher_id'],
                        'school_location_id'=>$ids['location_id'],
                        'grade_code'=>$row['source']['grade']];
                    $existing=\App\Models\StudentSubjectAssignment::where('school_id',$school->id)->where($identity)->first();
                    $protected=\App\Models\StudentSubjectAssignment::where('school_id',$school->id)
                        ->where('manually_managed',true)
                        ->whereIn('student_subject_enrollment_id',StudentSubjectEnrollment::where('school_id',$school->id)
                            ->where('student_school_year_id',$studentYear->id)->select('id'))->exists();
                    if ($existing?->ended_at || (!$existing && $protected)) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['file'=>'Deze import bevat manueel beheerde toewijzingen. Gebruik de gefaseerde vakkenwizard voor de controle.']);
                    }
                    \App\Models\StudentSubjectAssignment::firstOrCreate([
                        'student_subject_enrollment_id'=>$enrollment->id,
                        'teacher_user_id'=>$ids['teacher_id'],
                        'school_location_id'=>$ids['location_id'],
                        'grade_code'=>$row['source']['grade']],
                        ['school_id'=>$school->id]);
                }
                $count++;
            }
            AccessAudit::record('dko3.education.imported',$school,null,[
                'type'=>$type,'school_year'=>$year,'rows'=>$count,
            ]);
            return $count;
        });
        $disk->delete($path);
        $request->session()->forget('education_import_token');
        return redirect()->route($this->route($request,'imports'),$this->params($request,$school))
            ->with('success',$count.' DKO3-regels gecontroleerd en verwerkt. Bestaande historische inschrijvingen zijn behouden.');
    }
}
