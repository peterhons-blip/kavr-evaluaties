<?php
namespace App\Http\Controllers;

use App\Models\{School,EducationDomain,CoreCompetency};
use App\Support\{AccessAudit,SchoolAccess,CurriculumPaste};
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CurriculumController extends Controller
{
    private const GRADES=['1'=>'1e graad','2'=>'2e graad','3'=>'3e graad','4'=>'4e graad','S'=>'Specialisatiegraad','C'=>'Kortlopende opleiding'];
    private function platform(Request $r): bool {return $r->routeIs('platform.education.*');}
    private function canWrite(Request $r,School $school): bool {
        return $school->is_active && ($this->platform($r) || SchoolAccess::allows($r->user(),$school,'groups.manage') || SchoolAccess::allows($r->user(),$school,'school.settings'));
    }
    private function school(Request $r,bool $write=false): School {
        if($this->platform($r)){
            abort_unless($r->user()?->is_active && $r->user()->isPlatformAdmin(),403);
            $id=$r->input('school_id');
            if($write)abort_unless(is_scalar($id) && ctype_digit((string)$id),422);
            $school=$id?School::findOrFail($id):School::orderByDesc('is_active')->orderBy('name')->firstOrFail();
        }else{
            $school=School::findOrFail($r->session()->get('active_school_id'));
            abort_unless(SchoolAccess::allows($r->user(),$school,'groups.view') || $this->canWrite($r,$school),403);
        }
        if($write)abort_unless($this->canWrite($r,$school),403);
        return $school;
    }
    private function fail(string $key,string $message): never {throw ValidationException::withMessages([$key=>$message]);}
    private function table(School $school,string $table){return DB::table($table)->where('school_id',$school->id);}
    private function version(School $school,int $id,bool $draft=false): object {
        $q=$this->table($school,'curriculum_versions')->where('id',$id);$version=($draft?$q->lockForUpdate():$q)->first();
        abort_unless($version,404);
        if($draft && $version->published_at)$this->fail('version','Deze versie is gepubliceerd en kan niet meer gewijzigd worden. Maak een nieuwe versie.');
        return $version;
    }
    private function track(School $school,int $version,int $id): object {
        $track=$this->table($school,'curriculum_tracks')->where('curriculum_version_id',$version)->where('id',$id)->first();abort_unless($track,404);return $track;
    }
    private function lock(Request $r,School $school): void {
        $locked=School::whereKey($school->id)->lockForUpdate()->firstOrFail();abort_unless($this->canWrite($r,$locked),403);
    }
    private function back(Request $r,School $school,int $version,?int $track=null,?int $competency=null): RedirectResponse {
        $v=$this->version($school,$version);
        $params=($this->platform($r)?['school_id'=>$school->id]:[])+['domain'=>$v->education_domain_id,'version_id'=>$version];
        $tr=$track?$this->track($school,$version,$track):$this->table($school,'curriculum_tracks')->where('curriculum_version_id',$version)->orderBy('id')->first();
        if($tr)$params+=['grade'=>$tr->grade_code,'track_name'=>$tr->name];
        elseif(in_array($r->input('return_grade'),array_keys(self::GRADES)))$params['grade']=$r->input('return_grade');
        if($competency)$params['open_competency']=$competency;
        return redirect()->route(($this->platform($r)?'platform':'school').'.education.goals',$params);
    }
    public function index(Request $r) {
        $school=$this->school($r);
        $f=$r->validate(['version_id'=>['nullable','integer','min:1'],'track_id'=>['nullable','integer','min:1'],'competency'=>['nullable','integer','min:1']]);
        $v=isset($f['version_id'])?$this->version($school,$f['version_id']):$this->table($school,'curriculum_versions')->orderByDesc('id')->first();
        if($v)return $this->back($r,$school,$v->id,$f['track_id']??null,$f['competency']??null);
        abort_if(isset($f['track_id']),404);
        return redirect()->route(($this->platform($r)?'platform':'school').'.education.goals',$this->platform($r)?['school_id'=>$school->id]:[]);
    }
    private function defaultTracks(School $school,EducationDomain $domain,string $grade): array {
        return mb_strtolower($domain->name)==='muziek' && $grade==='4'
            ? ['Creërend Muzikant','Vertolkend Muzikant'] : ['Algemeen'];
    }
    private function defaultFramework(School $school): string {
        return preg_replace('/[^a-z0-9]/','',strtolower($school->code??''))==='kavr'?'GO!':'Leerplan';
    }
    private function defaultLabel(): string {return '2026';}
    public function pageData(Request $r,School $school,array $filters): array {
        $f=$r->validate(['version_id'=>['nullable','integer','min:1'],'track_name'=>['nullable','string','max:120'],'open_competency'=>['nullable','integer','min:1']]);
        $canWrite=$this->canWrite($r,$school);
        $domain=null;$version=null;$versions=collect();$track=null;$trackNames=[];$trackName=null;$objects=collect();$reports=collect();$links=collect();$years=collect();
        $grade=(string)($filters['grade']??'');
        if(!empty($filters['domain']) && $filters['domain']!=='general')$domain=EducationDomain::where('school_id',$school->id)->findOrFail($filters['domain']);
        if(isset($f['version_id'])){
            $version=$this->version($school,$f['version_id']);
            abort_unless($domain && (int)$version->education_domain_id===$domain->id,404);
        }
        if($domain){
            $versions=$this->table($school,'curriculum_versions')->where('education_domain_id',$domain->id)->orderByDesc('id')->get();
            $version=$version??$versions->first();
            if($version)$years=$this->table($school,'curriculum_school_years')->where('curriculum_version_id',$version->id)->orderByDesc('school_year')->get();
        }
        if($domain && isset(self::GRADES[$grade])){
            $tracks=$version?$this->table($school,'curriculum_tracks')->where('curriculum_version_id',$version->id)->where('grade_code',$grade)->orderBy('name')->get():collect();
            $trackNames=array_values(array_unique(array_merge($this->defaultTracks($school,$domain,$grade),$tracks->pluck('name')->all())));
            $trackName=$f['track_name']??$trackNames[0];
            abort_unless(in_array($trackName,$trackNames,true),404);
            $track=$tracks->firstWhere('name',$trackName);
            if($track){
                $objects=$this->table($school,'curriculum_objectives')->where('curriculum_track_id',$track->id)->orderBy('number')->get();
                $reports=$this->table($school,'curriculum_sentences')->where('curriculum_track_id',$track->id)->orderBy('number')->get();
                $links=$this->table($school,'curriculum_sentence_objectives')->whereIn('curriculum_sentence_id',$reports->pluck('id'))->get()->groupBy('curriculum_sentence_id');
            }
        }
        $framework=$this->defaultFramework($school);$label=$this->defaultLabel();
        $openCompetency=$f['open_competency']??null;
        return compact('canWrite','domain','grade','version','versions','track','trackNames','trackName','objects','reports','links','years','framework','label','openCompetency');
    }

    public function storeVersion(Request $r): RedirectResponse {
        $school=$this->school($r,true);
        $f=$r->validate(['education_domain_id'=>['required','integer'],'framework'=>['required','string','max:100'],'version_label'=>['required','string','max:80'],'source'=>['nullable','string','max:5000']]);
        $id=DB::transaction(function()use($r,$school,$f){
            $this->lock($r,$school);EducationDomain::where('school_id',$school->id)->findOrFail($f['education_domain_id']);
            if($this->table($school,'curriculum_versions')->where('education_domain_id',$f['education_domain_id'])->where('framework',$f['framework'])->where('version_label',$f['version_label'])->exists())$this->fail('version_label','Deze versie bestaat al.');
            $id=DB::table('curriculum_versions')->insertGetId($f+['school_id'=>$school->id,'created_at'=>now(),'updated_at'=>now()]);
            AccessAudit::record('education.curriculum.created',$school,null,['version_id'=>$id]);return $id;
        });
        return $this->back($r,$school,$id)->with('success','Leerplanversie aangemaakt als concept.');
    }
    public function storeTrack(Request $r,int $version): RedirectResponse {
        $school=$this->school($r,true);
        $f=$r->validate(['grade_code'=>['required',Rule::in(array_keys(self::GRADES))],'name'=>['nullable','string','max:120'],'expected_objectives'=>['nullable','integer','min:1','max:9999']]);
        $f['name']=$f['name']??'Algemeen';
        $id=DB::transaction(function()use($r,$school,$version,$f){
            $this->lock($r,$school);$this->version($school,$version,true);
            if($this->table($school,'curriculum_tracks')->where('curriculum_version_id',$version)->where('grade_code',$f['grade_code'])->where('name',$f['name'])->exists())$this->fail('name','Dit traject bestaat al voor deze graad.');
            $id=DB::table('curriculum_tracks')->insertGetId($f+['school_id'=>$school->id,'curriculum_version_id'=>$version,'created_at'=>now(),'updated_at'=>now()]);
            AccessAudit::record('education.curriculum.track_created',$school,null,['track_id'=>$id]);return $id;
        });
        return $this->back($r,$school,$version,$id)->with('success','Leerplantraject toegevoegd.');
    }
    private function saveItems(School $school,object $tr,CoreCompetency $comp,array $items,bool $isSentence,?string $evaluationType=null): void {
        $track=$tr->id;
            $objectives=$this->table($school,'curriculum_objectives')->where('curriculum_track_id',$track)->get()->keyBy('number');
            foreach($items as $item){
                $n=$item['number'];$base=['school_id'=>$school->id,'curriculum_track_id'=>$track,'core_competency_id'=>$comp->id,'competency_label'=>$comp->name,'number'=>$n,'description'=>$item['description'],'updated_at'=>now()];
                if(!$isSentence){
                    if($tr->expected_objectives && $n>$tr->expected_objectives)$this->fail('text','Doel '.$n.' valt buiten het verwachte aantal doelen.');
                    $existing=$objectives->get($n);
                    if($existing && (int)$existing->core_competency_id!==$comp->id)$this->fail('text','Doel '.$n.' hoort reeds bij een andere kerncompetentie.');
                    if($existing)$this->table($school,'curriculum_objectives')->where('id',$existing->id)->update($base);
                    else DB::table('curriculum_objectives')->insert($base+['created_at'=>now()]);
                }else{
                    $ids=[];
                    foreach($item['references'] as $ref){
                        $obj=$objectives->get($ref);
                        if(!$obj || (int)$obj->core_competency_id!==$comp->id)$this->fail('text','Rapportzin '.$n.' verwijst naar doel '.$ref.', dat ontbreekt bij deze kerncompetentie in dit traject. Plak eerst de officiële doelen.');
                        $ids[]=$obj->id;
                    }
                    $base['evaluation_type']=$evaluationType;
                    $existing=$this->table($school,'curriculum_sentences')->where('curriculum_track_id',$track)->where('core_competency_id',$comp->id)->where('number',$n)->first();
                    if($existing){$id=$existing->id;$this->table($school,'curriculum_sentences')->where('id',$id)->update($base);}
                    else $id=DB::table('curriculum_sentences')->insertGetId($base+['created_at'=>now()]);
                    $this->table($school,'curriculum_sentence_objectives')->where('curriculum_sentence_id',$id)->delete();
                    foreach($ids as $objId)DB::table('curriculum_sentence_objectives')->insert(['school_id'=>$school->id,'curriculum_sentence_id'=>$id,'curriculum_objective_id'=>$objId]);
                }
            }
    }
    public function paste(Request $r,int $version,int $track): RedirectResponse {
        $school=$this->school($r,true);
        $f=$r->validate(['core_competency_id'=>['required','integer'],'kind'=>['required','in:objectives,sentences'],'text'=>['required','string','max:300000'],'evaluation_type'=>['nullable','in:icj,kcj']]);
        $isSentence=$f['kind']==='sentences';$items=CurriculumPaste::parse($f['text'],$isSentence);
        DB::transaction(function()use($r,$school,$version,$track,$f,$items,$isSentence){
            $this->lock($r,$school);$this->version($school,$version,true);$tr=$this->track($school,$version,$track);
            $comp=CoreCompetency::where('school_id',$school->id)->where('is_active',true)->findOrFail($f['core_competency_id']);
            $this->saveItems($school,$tr,$comp,$items,$isSentence,$f['evaluation_type']??null);
            AccessAudit::record('education.curriculum.pasted',$school,null,['track_id'=>$track,'competency_id'=>$comp->id,'kind'=>$f['kind'],'count'=>count($items)]);
        });
        return $this->back($r,$school,$version,$track,$f['core_competency_id'])->with('success',count($items).' '.($isSentence?'rapportzinnen':'officiële doelen').' opgeslagen. Bestaande nummers in dit concept zijn bijgewerkt.');
    }
    public function saveInline(Request $r): RedirectResponse {
        $school=$this->school($r,true);
        $f=$r->validate([
            'education_domain_id'=>['required','integer'],'grade_code'=>['required',Rule::in(array_keys(self::GRADES))],
            'track_name'=>['required','string','max:120'],'version_id'=>['nullable','integer','min:1'],
            'core_competency_id'=>['required','integer'],'objectives'=>['nullable','string','max:300000'],
            'sentences'=>['nullable','string','max:300000'],'evaluation_type'=>['nullable','in:icj,kcj'],
        ]);
        if(empty($f['objectives']) && empty($f['sentences']))$this->fail('text','Plak minstens één officieel doel of rapportzin.');
        $objects=empty($f['objectives'])?[]:CurriculumPaste::parse($f['objectives'],false);
        $reports=empty($f['sentences'])?[]:CurriculumPaste::parse($f['sentences'],true);
        [$version,$track]=DB::transaction(function()use($r,$school,$f,$objects,$reports){
            $this->lock($r,$school);
            $domain=EducationDomain::where('school_id',$school->id)->findOrFail($f['education_domain_id']);
            $comp=CoreCompetency::where('school_id',$school->id)->where('is_active',true)->findOrFail($f['core_competency_id']);
            if(isset($f['version_id'])){
                $v=$this->version($school,$f['version_id'],true);
                abort_unless((int)$v->education_domain_id===$domain->id,404);
            }else{
                $v=$this->table($school,'curriculum_versions')->where('education_domain_id',$domain->id)->orderByDesc('id')->first();
                if($v)$this->fail('version','Er bestaat inmiddels een leerplanversie. Vernieuw de pagina.');
                $id=DB::table('curriculum_versions')->insertGetId(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'framework'=>$this->defaultFramework($school),'version_label'=>$this->defaultLabel(),'created_at'=>now(),'updated_at'=>now()]);
                $v=$this->version($school,$id,true);
                AccessAudit::record('education.curriculum.created',$school,null,['version_id'=>$id]);
            }
            $tr=$this->table($school,'curriculum_tracks')->where('curriculum_version_id',$v->id)->where('grade_code',$f['grade_code'])->where('name',$f['track_name'])->first();
            if(!$tr){
                if(!in_array($f['track_name'],$this->defaultTracks($school,$domain,$f['grade_code']),true))$this->fail('track_name','Kies een geldig graadtraject.');
                $id=DB::table('curriculum_tracks')->insertGetId(['school_id'=>$school->id,'curriculum_version_id'=>$v->id,'grade_code'=>$f['grade_code'],'name'=>$f['track_name'],'created_at'=>now(),'updated_at'=>now()]);
                $tr=$this->track($school,$v->id,$id);
                AccessAudit::record('education.curriculum.track_created',$school,null,['track_id'=>$id]);
            }
            $this->saveItems($school,$tr,$comp,$objects,false);
            $this->saveItems($school,$tr,$comp,$reports,true,$f['evaluation_type']??null);
            AccessAudit::record('education.curriculum.pasted',$school,null,['track_id'=>$tr->id,'competency_id'=>$comp->id,'objectives'=>count($objects),'sentences'=>count($reports)]);
            return [$v->id,$tr->id];
        });
        return $this->back($r,$school,$version,$track,$f['core_competency_id'])->with('success',count($objects).' officiële doelen en '.count($reports).' evaluatiezinnen opgeslagen.');
    }
    public function publish(Request $r,int $version): RedirectResponse {
        $school=$this->school($r,true);$r->validate(['confirm'=>['required','accepted']]);
        DB::transaction(function()use($r,$school,$version){
            $this->lock($r,$school);$this->version($school,$version,true);
            $tracks=$this->table($school,'curriculum_tracks')->where('curriculum_version_id',$version)->get();
            if($tracks->isEmpty())$this->fail('version','Voeg eerst een traject toe.');
            foreach($tracks as $track){
                $objects=$this->table($school,'curriculum_objectives')->where('curriculum_track_id',$track->id)->get();
                $sentences=$this->table($school,'curriculum_sentences')->where('curriculum_track_id',$track->id)->get();
                if($objects->isEmpty() || $sentences->isEmpty())$this->fail('version','Traject '.$track->name.' ('.$track->grade_code.') mist officiële doelen of rapportzinnen.');
                $linked=$this->table($school,'curriculum_sentence_objectives')->whereIn('curriculum_sentence_id',$sentences->pluck('id'))->get();
                if($objects->pluck('id')->diff($linked->pluck('curriculum_objective_id'))->isNotEmpty() || $sentences->pluck('id')->diff($linked->pluck('curriculum_sentence_id'))->isNotEmpty())
                    $this->fail('version','Traject '.$track->name.' ('.$track->grade_code.') bevat doelen of rapportzinnen zonder koppeling.');
                if($track->expected_objectives && $objects->pluck('number')->map(fn($n)=>(int)$n)->sort()->values()->all()!==range(1,(int)$track->expected_objectives))
                    $this->fail('version','Traject '.$track->name.' ('.$track->grade_code.') bevat niet alle verwachte doelnummers.');
            }
            $this->table($school,'curriculum_versions')->where('id',$version)->update(['published_at'=>now(),'updated_at'=>now()]);
            AccessAudit::record('education.curriculum.published',$school,null,['version_id'=>$version]);
        });
        return $this->back($r,$school,$version)->with('success','Leerplanversie gepubliceerd en vastgezet.');
    }
    public function assignYear(Request $r,int $version): RedirectResponse {
        $school=$this->school($r,true);$f=$r->validate(['school_year'=>['required','regex:/^20[0-9]{2}-20[0-9]{2}$/D'],'confirm'=>['required','accepted']]);
        $year=$f['school_year'];if((int)substr($year,5)!==(int)substr($year,0,4)+1)$this->fail('school_year','Geef een aansluitend schooljaar in.');
        DB::transaction(function()use($r,$school,$version,$year){
            $this->lock($r,$school);$v=$this->version($school,$version);
            if(!$v->published_at)$this->fail('version','Publiceer eerst de versie.');
            $existing=$this->table($school,'curriculum_school_years')->where('education_domain_id',$v->education_domain_id)->where('school_year',$year)->first();
            if($existing && (int)$existing->curriculum_version_id!==$version)$this->fail('school_year','Dit domein heeft al een vastgelegde versie voor dit schooljaar.');
            if(!$existing){DB::table('curriculum_school_years')->insert(['school_id'=>$school->id,'education_domain_id'=>$v->education_domain_id,'curriculum_version_id'=>$version,'school_year'=>$year,'created_at'=>now(),'updated_at'=>now()]);
                AccessAudit::record('education.curriculum.year_assigned',$school,null,['version_id'=>$version,'school_year'=>$year]);}
        });
        return $this->back($r,$school,$version)->with('success','Leerplanversie vastgelegd voor '.$year.'.');
    }
}
