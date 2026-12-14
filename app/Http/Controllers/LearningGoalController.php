<?php

namespace App\Http\Controllers;

use App\Models\CoreCompetency;
use App\Models\LearningGoal;
use App\Models\EducationDomain;
use App\Models\EducationSubject;
use App\Models\School;
use App\Support\AccessAudit;
use App\Support\SchoolAccess;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LearningGoalController extends Controller
{
    private function isPlatform(Request $request): bool
    {
        return $request->routeIs('platform.education.*');
    }

    private function school(Request $request, bool $write = false): School
    {
        if ($this->isPlatform($request)) {
            abort_unless($request->user()?->is_active && $request->user()->isPlatformAdmin(), 403);
            $id = $request->input('school_id');
            return $id ? School::findOrFail($id) : School::orderByDesc('is_active')->orderBy('name')->firstOrFail();
        }
        $school = School::findOrFail($request->session()->get('active_school_id'));
        abort_unless(
            SchoolAccess::allows($request->user(), $school, $write ? 'groups.manage' : 'groups.view')
            || SchoolAccess::allows($request->user(), $school, 'school.settings'), 403
        );
        return $school;
    }

    private function back(Request $request, School $school): RedirectResponse
    {
        $grade = $request->input('return_grade');
        $domain = $request->input('return_domain');
        $params = $this->isPlatform($request) ? ['school_id'=>$school->id] : [];
        if (in_array($grade, ['1','2','3','4','C','S','general'], true)) $params['grade'] = $grade;
        if ($domain === 'general' || (is_string($domain) && ctype_digit($domain))) $params['domain'] = $domain;
        return redirect()->route(
            $this->isPlatform($request) ? 'platform.education.goals' : 'school.education.goals',
            $params
        );
    }

    public function index(Request $request): View
    {
        $school = $this->school($request);
        $filters = $request->validate([
            'competency' => ['nullable','integer'],
            'domain' => ['nullable','regex:/^(?:[1-9][0-9]*|general)$/D'],
            'grade' => ['nullable', Rule::in(['1','2','3','4','C','S','general'])],
            'type' => ['nullable', Rule::in(['icj','kcj'])],
            'q' => ['nullable','string','max:120'],
            'status' => ['nullable',Rule::in(['all','active','inactive'])],
        ]);
        $filters['status'] = $filters['status'] ?? 'all';
        $competencies = CoreCompetency::where('school_id',$school->id)->withCount('goals')->orderBy('sort_order')->orderBy('code')->get();
        $domains = EducationDomain::where('school_id',$school->id)->orderBy('name')->get();
        $subjects = EducationSubject::where('school_id',$school->id)->with('domain')->orderBy('name')->get();
        $goals = LearningGoal::where('school_id',$school->id)->with(['competency','domain','subject'])
            ->when(!empty($filters['competency']),fn ($q)=>$q->where('core_competency_id',$filters['competency']))
            ->when(($filters['domain'] ?? null) === 'general', fn ($q) => $q->whereNull('education_domain_id'))
            ->when(!empty($filters['domain']) && $filters['domain'] !== 'general', fn ($q) => $q->where('education_domain_id',$filters['domain']))
            ->when(($filters['grade'] ?? null) === 'general', fn ($q) => $q->whereNull('grade_code'))
            ->when(!empty($filters['grade']) && $filters['grade'] !== 'general', fn ($q) => $q->where('grade_code',$filters['grade']))
            ->when(!empty($filters['type']),fn ($q)=>$q->where(fn ($scope)=>$scope->where('evaluation_type',$filters['type'])->orWhereNull('evaluation_type')))
            ->when($filters['status'] !== 'all',fn ($q)=>$q->where('is_active',$filters['status']==='active'))
            ->when(!empty($filters['q']),fn ($q)=>$q->where('description','like','%'.addcslashes($filters['q'],'%_\\').'%'))
            ->orderBy(CoreCompetency::select('sort_order')->whereColumn('core_competencies.id','learning_goals.core_competency_id')->where('school_id',$school->id))
            ->orderBy('core_competency_id')
            ->orderByRaw("CASE grade_code WHEN '1' THEN 1 WHEN '2' THEN 2 WHEN '3' THEN 3 WHEN '4' THEN 4 WHEN 'S' THEN 5 WHEN 'C' THEN 6 ELSE 7 END")
            ->orderBy('sort_order')->orderBy('id')->paginate(50)->withQueryString();
        $legacyReset=$this->canReset($request,$school)?$this->legacySnapshot($school):null;
        return view('education.goals', [
            'legacyReset'=>$legacyReset,
            'layout'=>$this->isPlatform($request) ? 'layouts.platform' : 'layouts.school',
            'platform'=>$this->isPlatform($request),'school'=>$school,
            'competencies'=>$competencies,'domains'=>$domains,'subjects'=>$subjects,
            'goals'=>$goals,'filters'=>$filters,
            'curriculum'=>app(CurriculumController::class)->pageData($request,$school,$filters),
            'gradeLabels'=>['1'=>'1e graad','2'=>'2e graad','3'=>'3e graad','4'=>'4e graad','S'=>'Specialisatie','C'=>'Kortlopende opleiding','general'=>'Algemeen (alle graden)'],
            'gradeCounts'=>LearningGoal::where('school_id',$school->id)
                ->when(($filters['domain'] ?? null) === 'general', fn ($q) => $q->whereNull('education_domain_id'))
                ->when(!empty($filters['domain']) && $filters['domain'] !== 'general', fn ($q) => $q->where('education_domain_id',$filters['domain']))
                ->when($filters['status'] !== 'all', fn ($q) => $q->where('is_active', $filters['status'] === 'active'))
                ->selectRaw('grade_code, COUNT(*) AS total')->groupBy('grade_code')->get()->mapWithKeys(fn ($row) => [$row->grade_code ?? 'general' => (int)$row->total]),
            'domainCounts'=>LearningGoal::where('school_id',$school->id)
                ->when($filters['status'] !== 'all', fn ($q) => $q->where('is_active', $filters['status'] === 'active'))
                ->selectRaw('education_domain_id, COUNT(*) AS total')->groupBy('education_domain_id')->get()->mapWithKeys(fn ($row) => [$row->education_domain_id ?? 'general' => (int)$row->total]),
        ]);
    }

    private function canReset(Request $request,School $school): bool
    {
        return $school->is_active && ($this->isPlatform($request)
            || SchoolAccess::allows($request->user(),$school,'school.settings'));
    }

    private function legacySnapshot(School $school,bool $lock=false): array
    {
        $query=DB::table('learning_goals')->where('school_id',$school->id)->orderBy('id');
        $rows=($lock?$query->lockForUpdate():$query)->get();
        return ['count'=>$rows->count(),'hash'=>hash('sha256',json_encode([$school->id,$rows->all()],JSON_THROW_ON_ERROR)),'ids'=>$rows->pluck('id')->all()];
    }

    public function resetLegacy(Request $request): RedirectResponse
    {
        if($this->isPlatform($request))$request->validate(['school_id'=>['required','integer','min:1']]);
        $school=$this->school($request,true);
        abort_unless($this->canReset($request,$school),403);
        $data=$request->validate(['confirm'=>['required','accepted'],'reset_hash'=>['required','string','size:64']]);
        $removed=DB::transaction(function()use($request,$school,$data){
            $locked=School::whereKey($school->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->canReset($request,$locked),403);
            $snapshot=$this->legacySnapshot($locked,true);
            if(!hash_equals($snapshot['hash'],$data['reset_hash']))throw ValidationException::withMessages(['reset'=>'De oude doelen zijn ondertussen gewijzigd. Vernieuw de pagina en controleer opnieuw.']);
            // Only allowed for the current pre-evaluation data model. Never cascade into reports.
            $schema=DB::connection()->getSchemaBuilder();
            foreach($schema->getTables() as $table){
                $name=$table['name'];
                if($name!=='evaluation_periods' && preg_match('/(?:^|_)(evaluations|evaluation_results|assessment_results|assessments|reports|report_cards)(?:_|$)/i',$name))
                    throw ValidationException::withMessages(['reset'=>'Er is een evaluatie- of rapportmodule aanwezig. Laat deze reset eerst technisch controleren.']);
                foreach($schema->getForeignKeys($name) as $key){
                    if(strtolower($key['foreign_table'])==='learning_goals')
                        throw ValidationException::withMessages(['reset'=>'Er zijn relaties naar de oude leerdoelen. Laat deze reset eerst technisch controleren.']);
                }
            }
            $removed=DB::table('learning_goals')->where('school_id',$locked->id)->whereIn('id',$snapshot['ids'])->delete();
            AccessAudit::record('education.legacy_goals.reset',$locked,null,['deleted'=>$removed]);
            return $removed;
        });
        return $this->back($request,$school)->with('success',$removed.' oude leerdoelen definitief verwijderd. Kerncompetenties en nieuwe gekoppelde doelen zijn behouden.');
    }

    public function storeCompetency(Request $request): RedirectResponse
    {
        $school=$this->school($request,true);
        $data=$request->validate([
            'code'=>['sometimes','required','string','max:20', Rule::unique('core_competencies','code')->where('school_id',$school->id)],
            'name'=>['required','string','max:200'],
            'description'=>['nullable','string','max:10000'],
            'sort_order'=>['nullable','integer','min:0','max:999'],
        ]);
        if (!isset($data['code'])) {
            do {
                $data['code'] = \Illuminate\Support\Str::random(20);
            } while (CoreCompetency::where('school_id', $school->id)->where('code', $data['code'])->exists());
        }
        $data['sort_order'] ??= 0;
        $competency=CoreCompetency::create($data+['school_id'=>$school->id,'is_active'=>true]);
        AccessAudit::record('education.competency.created',$school,null,['competency_id'=>$competency->id]);
        return $this->back($request,$school)->with('success','Kerncompetentie toegevoegd.');
    }

    public function updateCompetency(Request $request, CoreCompetency $competency): RedirectResponse
    {
        $school=$this->school($request,true);
        abort_unless((int)$competency->school_id===(int)$school->id,404);
        $data=$request->validate([
            'code'=>['sometimes','required','string','max:20',Rule::unique('core_competencies','code')->where('school_id',$school->id)->ignore($competency->id)],
            'name'=>['required','string','max:200'],
            'description'=>['nullable','string','max:10000'],
            'is_active'=>['required','boolean'],
            'sort_order'=>['nullable','integer','min:0','max:999'],
        ]);
        $data['sort_order'] ??= $competency->sort_order;
        $competency->update($data);
        AccessAudit::record('education.competency.updated',$school,null,['competency_id'=>$competency->id]);
        return $this->back($request,$school)->with('success','Kerncompetentie bijgewerkt.');
    }

    private function goalData(Request $request, School $school, ?LearningGoal $goal = null): array
    {
        $data=$request->validate([
            'core_competency_id'=>['required','integer'],
            'description'=>['required','string',$goal ? 'max:3000' : 'max:300000'],
            'education_domain_id'=>['nullable','integer'],
            'grade_code'=>['nullable',Rule::in(['1','2','3','4','C','S'])],
            'education_subject_id'=>['nullable','integer'],
            'evaluation_type'=>['nullable',Rule::in(['icj','kcj'])],
            'source'=>['nullable','string','max:255'],
            'sort_order'=>['nullable','integer','min:0','max:999'],
            'is_active'=>$goal ? ['required','boolean'] : ['nullable','boolean'],
        ]);
        CoreCompetency::where('school_id',$school->id)->findOrFail($data['core_competency_id']);
        if (!empty($data['education_domain_id'])) {
            EducationDomain::where('school_id',$school->id)->findOrFail($data['education_domain_id']);
        }
        if (!empty($data['education_subject_id'])) {
            $subject=EducationSubject::where('school_id',$school->id)->findOrFail($data['education_subject_id']);
            if (!empty($data['education_domain_id']) && (int)$subject->education_domain_id !== (int)$data['education_domain_id']) {
                throw ValidationException::withMessages(['education_subject_id'=>'Dit vak hoort niet bij het gekozen domein.']);
            }
            $data['education_domain_id'] ??= $subject->education_domain_id;
        }
        $data['grade_code'] = $data['grade_code'] ?? null;
        $data['evaluation_type'] = $data['evaluation_type'] ?? null;
        $data['education_subject_id'] = $data['education_subject_id'] ?? null;
        $data['education_domain_id'] = $data['education_domain_id'] ?? null;
        $data['sort_order'] ??= $goal?->sort_order ?? 0;
        return $data;
    }

    public function storeGoal(Request $request): RedirectResponse
    {
        $school=$this->school($request,true);
        $data=$this->goalData($request,$school);
        $lines = preg_split('/\R/u', $data['description']);
        $lines = array_values(array_filter(array_map('trim', $lines ?: []), fn ($line) => $line !== ''));
        if (!$lines || count($lines)>100) {
            throw ValidationException::withMessages(['description'=>'Geef 1 tot 100 leerdoelen in, één per regel.']);
        }
        foreach ($lines as $index => $line) {
            if (mb_strlen($line)>3000) {
                throw ValidationException::withMessages(['description'=>'Leerdoel '.($index+1).' is te lang (maximaal 3.000 tekens).']);
            }
        }
        unset($data['description'], $data['is_active']);
        $added=0;
        DB::transaction(function () use ($data,$lines,$school,&$added) {
            foreach ($lines as $line) {
                $exists=LearningGoal::where('school_id',$school->id)
                    ->where('core_competency_id',$data['core_competency_id'])
                    ->where('description',$line)
                    ->where('education_domain_id',$data['education_domain_id'])
                    ->where('grade_code',$data['grade_code'])
                    ->where('education_subject_id',$data['education_subject_id'])
                    ->where('evaluation_type',$data['evaluation_type'])->exists();
                if ($exists) continue;
                $goal=LearningGoal::create($data+['school_id'=>$school->id,'description'=>$line,'is_active'=>true]);
                AccessAudit::record('education.goal.created',$school,null,['goal_id'=>$goal->id]);
                $added++;
            }
        });
        $skipped=count($lines)-$added;
        $message=$added===1 ? '1 leerdoel toegevoegd.' : $added.' leerdoelen toegevoegd.';
        if ($skipped) $message.=' '.$skipped.' bestaande of dubbele leerdoelen overgeslagen.';
        return $this->back($request,$school)->with('success',$message);
    }

    public function updateGoal(Request $request, LearningGoal $goal): RedirectResponse
    {
        $school=$this->school($request,true);
        abort_unless((int)$goal->school_id===(int)$school->id,404);
        $goal->update($this->goalData($request,$school,$goal));
        AccessAudit::record('education.goal.updated',$school,null,['goal_id'=>$goal->id]);
        return $this->back($request,$school)->with('success','Leerdoel bijgewerkt.');
    }

    public function import(Request $request): RedirectResponse
    {
        $school=$this->school($request,true);
        $request->validate(['file'=>['required','file','mimes:csv,txt','max:4096']]);
        $file=fopen($request->file('file')->getRealPath(),'rb');
        if (!$file) {
            throw ValidationException::withMessages(['file'=>'Bestand kon niet gelezen worden.']);
        }
        try {
            $sample=fgets($file);
            rewind($file);
            $delimiter=substr_count($sample,';')>=substr_count($sample,',') ? ';' : ',';
            $header=fgetcsv($file,0,$delimiter,'"','\\');
            if (!$header) {
                throw ValidationException::withMessages(['file'=>'Leeg bestand.']);
            }
            $header=array_map(fn ($value)=>trim(preg_replace('/^\xEF\xBB\xBF/','',$value)), $header);
            foreach (['competency_code','goal','domain','grade_code','evaluation_type'] as $required) {
                if (!in_array($required,$header,true)) {
                    throw ValidationException::withMessages(['file'=>'Kolom '.$required.' ontbreekt in het CSV-bestand.']);
                }
            }
            $competencies=CoreCompetency::where('school_id',$school->id)->get()->keyBy('code');
            $domains=EducationDomain::where('school_id',$school->id)->get()->keyBy(fn ($domain)=>mb_strtolower($domain->name));
            $new=[];$lineNumber=1;
            while (($row=fgetcsv($file,0,$delimiter,'"','\\'))!==false) {
                $lineNumber++;
                if ($row === [null]) continue;
                if (count($row)!==count($header)) {
                    throw ValidationException::withMessages(['file'=>'Ongeldig aantal kolommen op regel '.$lineNumber.'.']);
                }
                $input=array_combine($header,$row);
                $code=trim($input['competency_code']);
                $text=trim($input['goal']);
                $domainName=mb_strtolower(trim($input['domain']));
                $grade=strtoupper(trim($input['grade_code']));
                $type=strtolower(trim($input['evaluation_type']));
                if (!$competencies->has($code) || $text==='' || mb_strlen($text)>3000
                    || ($domainName!=='' && !$domains->has($domainName))
                    || ($grade!=='' && !in_array($grade,['1','2','3','4','C','S'],true))
                    || ($type!=='' && !in_array($type,['icj','kcj'],true))) {
                    throw ValidationException::withMessages(['file'=>'Ongeldige competentie, domein, graad of evaluatievorm op regel '.$lineNumber.'.']);
                }
                $source=trim($input['source']??'');
                if (mb_strlen($source)>255) {
                    throw ValidationException::withMessages(['file'=>'Bron is te lang op regel '.$lineNumber.'.']);
                }
                $new[]=[
                    'school_id'=>$school->id,
                    'core_competency_id'=>$competencies[$code]->id,
                    'description'=>$text,
                    'education_domain_id'=>$domainName!=='' ? $domains[$domainName]->id : null,
                    'grade_code'=>$grade!=='' ? $grade : null,
                    'evaluation_type'=>$type!=='' ? $type : null,
                    'education_subject_id'=>null,
                    'source'=>$source?:null,
                ];
                if (count($new)>2500) {
                    throw ValidationException::withMessages(['file'=>'Maximaal 2.500 leerdoelen per import.']);
                }
            }
        } finally {
            fclose($file);
        }
        $added=0;
        DB::transaction(function () use ($new,$school,&$added) {
            foreach ($new as $attributes) {
                $query=LearningGoal::where('school_id',$school->id)
                    ->where('core_competency_id',$attributes['core_competency_id'])
                    ->where('description',$attributes['description'])
                    ->where('education_domain_id',$attributes['education_domain_id'])
                    ->where('grade_code',$attributes['grade_code'])
                    ->where('evaluation_type',$attributes['evaluation_type'])
                    ->whereNull('education_subject_id');
                if ($query->exists()) continue;
                LearningGoal::create($attributes+['is_active'=>true]);
                $added++;
            }
            AccessAudit::record('education.goals.imported',$school,null,['received'=>count($new),'created'=>$added]);
        });
        return $this->back($request,$school)->with('success',$added.' leerdoelen toegevoegd; '.(count($new)-$added).' bestaande overgeslagen.');
    }
}
