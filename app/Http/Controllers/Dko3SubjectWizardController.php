<?php

namespace App\Http\Controllers;

use App\Models\{School,Dko3SubjectImportDraft,EducationDomain,EducationDomainGrade};
use App\Support\{AccessAudit,Dko3EducationSpreadsheet,Dko3SubjectImportWizard,SchoolAccess};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Dko3SubjectWizardController extends Controller
{
    private function platform(Request $r): bool { return $r->routeIs('platform.education.*'); }

    private function school(Request $r): School
    {
        if ($this->platform($r)) {
            abort_unless($r->user()?->is_active && $r->user()->isPlatformAdmin(),403);
            $school=School::findOrFail($r->input('school_id'));
        } else {
            $school=School::findOrFail($r->session()->get('active_school_id'));
            abort_unless(SchoolAccess::allows($r->user(),$school,'students.manage') &&
                (SchoolAccess::allows($r->user(),$school,'groups.manage') || SchoolAccess::allows($r->user(),$school,'school.settings')),403);
        }
        abort_unless($school->is_active,403);
        return $school;
    }

    private function name(Request $r,string $action): string
    {
        return ($this->platform($r)?'platform':'school').'.education.wizard.'.$action;
    }

    private function params(Request $r,School $school,array $extra=[]): array
    {
        return ($this->platform($r)?['school_id'=>$school->id]:[])+$extra;
    }

    private function base(Request $r,School $school): array
    {
        return ['school'=>$school,'platform'=>$this->platform($r),'layout'=>$this->platform($r)?'layouts.platform':'layouts.school',
            'routePrefix'=>($this->platform($r)?'platform':'school').'.education.wizard.',
            'params'=>$this->params($r,$school),'steps'=>Dko3SubjectImportWizard::STEPS,
            'canCreateLocations'=>$this->platform($r)||SchoolAccess::allows($r->user(),$school,'school.settings')];
    }

    private function draft(Request $r,School $school,int $id,bool $lock=false): Dko3SubjectImportDraft
    {
        $q=Dko3SubjectImportDraft::where('school_id',$school->id)->where('user_id',$r->user()->id)
            ->where('status','draft')->where('updated_at','>=',now()->subDays(7));
        if ($lock) $q->lockForUpdate();
        return $q->findOrFail($id);
    }

    public function index(Request $r)
    {
        $school=$this->school($r);
        $drafts=Dko3SubjectImportDraft::where('school_id',$school->id)->where('user_id',$r->user()->id)
            ->where('status','draft')->where('updated_at','>=',now()->subDays(7))->orderByDesc('updated_at')->get(['id','school_year','stage','updated_at']);
        // Show only import metadata belonging to this school; never load the encrypted payload.
        $history=DB::table('dko3_subject_import_drafts as imp')
            ->leftJoin('users as author','author.id','=','imp.user_id')
            ->where('imp.school_id',$school->id)
            ->where(fn($q)=>$q->whereIn('imp.status',['committed','cancelled','expired'])
                ->orWhere(fn($q)=>$q->where('imp.status','draft')->where('imp.updated_at','<',now()->subDays(7))))
            ->orderByDesc('imp.updated_at')->orderByDesc('imp.id')
            ->paginate(15,['imp.id','imp.school_year','imp.status','imp.stage','imp.updated_at','author.first_name','author.last_name'],'history_page')->withQueryString();
        // Audit rows retain actual processed counts for completed imports, including past imports.
        $audit=DB::table('access_audit_events')->where('school_id',$school->id)
            ->where('action','dko3.subject_wizard.committed')
            ->where(function($q)use($history){
                $q->whereRaw('1 = 0');
                foreach($history->getCollection()->pluck('id') as $id)$q->orWhere('details->draft_id',(int)$id);
            })
            ->orderByDesc('id')->get(['details']);
        $historyCounts=[];
        foreach($audit as $event){
            $details=json_decode($event->details??'',true);
            if(is_array($details) && isset($details['draft_id']))$historyCounts[$details['draft_id']]??=$details;
        }
        return view('education.subject-wizard',$this->base($r,$school)+['drafts'=>$drafts,'draft'=>null,'history'=>$history,'historyCounts'=>$historyCounts]);
    }

    public function start(Request $r)
    {
        $school=$this->school($r);
        $data=$r->validate(['school_year'=>['required','regex:/^20[0-9]{2}-20[0-9]{2}$/D'],'file'=>['required','file','max:5120','mimes:xlsx,csv,txt']]);
        [$start,$end]=array_map('intval',explode('-',$data['school_year']));
        if ($end!==$start+1) throw ValidationException::withMessages(['school_year'=>'Kies een geldig schooljaar.']);
        $ext=mb_strtolower($data['file']->getClientOriginalExtension());
        if (!in_array($ext,['xlsx','csv'],true)) throw ValidationException::withMessages(['file'=>'Gebruik XLSX of CSV.']);
        $parsed=Dko3EducationSpreadsheet::read($data['file']->getRealPath(),$ext,'subjects',true);
        if ($parsed['total_errors']) return back()->withErrors(['file'=>'De export bevat '.$parsed['total_errors'].' ongeldige rijen.'])->with('import_errors',$parsed['errors']);
        if (count($parsed['rows'])>20000) throw ValidationException::withMessages(['file'=>'Maximaal 20.000 toewijzingen per import.']);
        foreach ($parsed['rows'] as $row) {
            if (!preg_match('/^[1-4CS]\.[1-9]$/iD',$row['grade'])) throw ValidationException::withMessages(['file'=>'Ongeldige graadcode op rij '.$row['line'].'.']);
        }
        Dko3SubjectImportDraft::where('school_id',$school->id)->where('user_id',$r->user()->id)->where('status','draft')
            ->where('updated_at','<',now()->subDays(7))->update(['status'=>'expired','payload'=>null]);
        $draft=Dko3SubjectImportDraft::create(['school_id'=>$school->id,'user_id'=>$r->user()->id,'school_year'=>$data['school_year'],
            'stage'=>1,'payload'=>['rows'=>$parsed['rows'],'maps'=>[]],'status'=>'draft']);
        return redirect()->route($this->name($r,'show'),$this->params($r,$school,['draft'=>$draft->id]));
    }

    public function show(Request $r,int $draft,Dko3SubjectImportWizard $wizard)
    {
        $school=$this->school($r);$draft=$this->draft($r,$school,$draft);
        $step=max(1,min($draft->stage,(int)$r->query('step',$draft->stage)));
        $payload=$draft->payload;
        $data=['draft'=>$draft,'step'=>$step,'rowCount'=>count($payload['rows']),'groups'=>[],'pending'=>[],'blocked'=>[],'plan'=>null,'reviewError'=>null];
        if ($step<6) {
            $cat=$wizard->catalog($school);
            $groups=$wizard->groups($step,$payload,$cat,$draft->school_year);
            $pending=array_filter($groups,fn ($g)=>$g['target']===null && !$g['blocked']);
            $blocked=array_filter($groups,fn ($g)=>$g['blocked']!==null);
            $data=array_replace($data,['groups'=>$groups,'pending'=>array_slice($pending,0,25,true),'pendingCount'=>count($pending),
                'blocked'=>$blocked,'catalog'=>$cat,'wizard'=>$wizard]);
        } else {
            try {
                $rows=$wizard->resolved($school,$payload,$draft->school_year);
                $data['plan']=$wizard->plan($school,$draft->school_year,$rows);
                $data['catalog']=$wizard->catalog($school);
                $data['reviewRowsAll']=collect($rows)->reject(fn($row)=>in_array($row['source_line'],$data['plan']['protectedRows'],true))->filter(fn($row)=>isset($row['source']['lesson_id']));
                $data['reviewValid']=hash_equals($data['plan']['hash'],$payload['reviews'][6]??'') && hash_equals($data['plan']['hash'],$payload['reviews'][7]??'');
                $data['lessonsConfirmed']=hash_equals($data['plan']['hash'],$payload['reviews'][6]??'');
                $page=max(1,min((int)$r->query('review_page',1),(int)ceil(count($rows)/50)));
                $data['reviewRows']=new \Illuminate\Pagination\LengthAwarePaginator(array_slice($rows,($page-1)*50,50),count($rows),50,$page,[
                    'path'=>$r->url(),'pageName'=>'review_page','query'=>$this->params($r,$school,['step'=>$step]),
                ]);
            } catch (ValidationException $e) { $data['reviewError']=$e->getMessage(); }
        }
        return response()->view('education.subject-wizard',$this->base($r,$school)+$data)->header('Cache-Control','private, no-store');
    }

    public function save(Request $r,int $draft,Dko3SubjectImportWizard $wizard)
    {
        $school=$this->school($r);
        $input=$r->validate(['step'=>['required','integer','min:1','max:7'],'revision'=>['required','integer','min:0'],
            'plan_hash'=>['nullable','string','size:64'],'confirm_review'=>['sometimes','accepted'],
            'answers'=>['nullable','array','max:25'],'answers.*'=>['array:choice,name,domain,type,discipline'],
            'evaluation_choices'=>['nullable','array','max:20000'],'evaluation_choices.*'=>['nullable','string','max:80'],
            'grade_only_all'=>['nullable','boolean'],'answers.*.choice'=>['nullable','string','max:80'],'answers.*.name'=>['nullable','string','max:200'],
            'answers.*.domain'=>['nullable','integer'],'answers.*.type'=>['nullable','in:icj,kcj'],'answers.*.discipline'=>['nullable','string','max:120']]);
        $step=(int)$input['step'];
        $canCreate=$this->platform($r)||SchoolAccess::allows($r->user(),$school,'school.settings');
        [$id,$complete]=DB::transaction(function () use ($r,$school,$draft,$wizard,$input,$step,$canCreate) {
            DB::table('schools')->where('id',$school->id)->lockForUpdate()->first();
            $record=$this->draft($r,$school,$draft,true);
            abort_unless($record->revision===(int)$input['revision'] && $step<=$record->stage,409);
            $old=$record->payload;
            if ($step>=6) {
                $rows=$wizard->resolved($school,$old,$record->school_year);
                $plan=$wizard->plan($school,$record->school_year,$rows);
                if ($plan['issues'] || empty($input['confirm_review']) || !hash_equals($plan['hash'],$input['plan_hash']??'')) {
                    throw ValidationException::withMessages(['wizard'=>'Bevestig het actuele overzicht. Bij gewijzigde gegevens moet je het opnieuw controleren.']);
                }
                if ($step===7 && !hash_equals($plan['hash'],$old['reviews'][6]??'')) {
                    throw ValidationException::withMessages(['wizard'=>'Controleer eerst stap 6 opnieuw: de importgegevens zijn gewijzigd.']);
                }
                $old['reviews'][$step]=$plan['hash'];
                if ($step===6) unset($old['reviews'][7]);
                $record->stage=$step+1;
                $record->payload=$old;$record->revision++;$record->save();
                AccessAudit::record('dko3.wizard.step.saved',$school,null,['draft_id'=>$record->id,'step'=>$step,'complete'=>true]);
                return [$record->id,true];
            }
            [$payload,$complete]=$wizard->saveStage($school,$step,$old,$record->school_year,$input['answers']??[],$canCreate,(bool)($input['grade_only_all']??false));
            if ($step===2) {
                [$payload,$typesComplete]=$wizard->reviewEvaluationTypes($school,$old,$payload,$record->school_year,$input['evaluation_choices']??[]);
                $complete=$complete && $typesComplete;
            }
            if (($payload['maps'][$step]??[])!==($old['maps'][$step]??[])) {
                for ($i=$step+1;$i<=5;$i++) unset($payload['maps'][$i]);
                $record->stage=$step;
            }
            // Any previous review must be repeated after editing a mapping step.
            unset($payload['reviews']);
            $record->stage=$complete?max(min($record->stage,6),$step+1):$step;
            $record->payload=$payload;$record->revision++;$record->save();
            AccessAudit::record('dko3.wizard.step.saved',$school,null,['draft_id'=>$record->id,'step'=>$step,'complete'=>$complete]);
            return [$record->id,$complete];
        });
        return redirect()->route($this->name($r,'show'),$this->params($r,$school,['draft'=>$id,'step'=>$complete?$step+1:$step]))
            ->with('success',$complete?'Stap bevestigd en opgeslagen.':'Koppelingen opgeslagen. Los de resterende regels op.');
    }

    public function createMaster(Request $r,int $draft,Dko3SubjectImportWizard $wizard)
    {
        $school=$this->school($r);
        $input=$r->validate(['revision'=>['required','integer','min:0'],'kind'=>['required','in:domain,grade'],
            'name'=>['nullable','string','max:150'],'code'=>['nullable','string','max:50'],
            'domain_id'=>['nullable','integer'],'grade_code'=>['nullable','in:1,2,3,4,C,S'],
            'years_youth'=>['nullable','integer','min:1','max:9'],'years_adult'=>['nullable','integer','min:1','max:9']]);
        $step=$input['kind']==='domain'?2:3;
        DB::transaction(function () use ($r,$school,$draft,$input,$step,$wizard) {
            DB::table('schools')->where('id',$school->id)->lockForUpdate()->first();
            $record=$this->draft($r,$school,$draft,true);
            abort_unless($record->revision===(int)$input['revision'] && $step<=$record->stage,409);
            if ($step===2) {
                $name=trim($input['name']??'');
                if ($name==='') throw ValidationException::withMessages(['name'=>'Geef de naam van het nieuwe domein op.']);
                $all=EducationDomain::where('school_id',$school->id)->get();
                if ($all->contains(fn ($d)=>$wizard::norm($d->name)===$wizard::norm($name))) throw ValidationException::withMessages(['name'=>'Dit domein bestaat al. Controleer het gewone domeinbeheer.']);
                $domain=EducationDomain::create(['school_id'=>$school->id,'name'=>$name,'code'=>$input['code']??null,'is_active'=>true]);
                AccessAudit::record('dko3.wizard.domain.created',$school,null,['domain_id'=>$domain->id]);
            } else {
                $domainId=(int)($input['domain_id']??0);
                $grade=(string)($input['grade_code']??'');
                $cat=$wizard->catalog($school);
                $groups=$wizard->groups(3,$record->payload,$cat,$record->school_year);
                $needs=collect($groups)->filter(fn ($g)=>($g['domainId']??null)===$domainId && ($g['gradePart']??null)===$grade);
                if ($needs->isEmpty() || !$cat['domains']->has($domainId)) abort(404);
                $exists=EducationDomainGrade::where('school_id',$school->id)->where('education_domain_id',$domainId)->where('grade_code',$grade)->exists();
                if ($exists) throw ValidationException::withMessages(['grade_code'=>'Deze domeingraad bestaat al. Bewerk of activeer die via Graden en leerjaren.']);
                $y=$input['years_youth']??null;$a=$input['years_adult']??null;
                if (max((int)$y,(int)$a)<(int)$needs->max('neededYear')) throw ValidationException::withMessages(['years_youth'=>'Geef een expliciete trajectlengte op die ook de hoogste aangetroffen leerjaarcode toelaat.']);
                $model=EducationDomainGrade::create(['school_id'=>$school->id,'education_domain_id'=>$domainId,'grade_code'=>$grade,
                    'label'=>match($grade){'S'=>'Specialisatie','C'=>'Kortlopende opleiding',default=>$grade.'e graad'},
                    'years_youth'=>$y,'years_adult'=>$a,'can_combine_with_fourth'=>false,'is_active'=>true]);
                AccessAudit::record('dko3.wizard.domain_grade.created',$school,null,['grade_id'=>$model->id]);
            }
            if ($record->stage>=6) {
                $payload=$record->payload;unset($payload['reviews']);
                $record->payload=$payload;$record->stage=$step;
            }
            $record->revision++;$record->save();
        });
        return redirect()->route($this->name($r,'show'),$this->params($r,$school,['draft'=>$draft,'step'=>$step]))->with('success','Stamgegeven aangemaakt. Controleer nu de resterende koppelingen.');
    }

    public function resetChoice(Request $r,int $draft,Dko3SubjectImportWizard $wizard)
    {
        $school=$this->school($r);
        $input=$r->validate(['step'=>['required','integer','min:1','max:5'],'revision'=>['required','integer','min:0'],'reset_key'=>['required','string','size:64']]);
        DB::transaction(function () use ($r,$school,$draft,$input,$wizard) {
            DB::table('schools')->where('id',$school->id)->lockForUpdate()->first();
            $record=$this->draft($r,$school,$draft,true);
            $step=(int)$input['step'];
            abort_unless($record->revision===(int)$input['revision'] && $step<=$record->stage,409);
            $payload=$record->payload;
            $groups=$wizard->groups($step,$payload,$wizard->catalog($school),$record->school_year);
            abort_unless(isset($groups[$input['reset_key']]),404);
            // Empty stored choice explicitly suppresses automatic name matching.
            $payload['maps'][$step][$input['reset_key']]='';
            if ($step===2) unset($payload['evaluation_kept'][$input['reset_key']]);
            unset($payload['reviews']);
            for ($i=$step+1;$i<=5;$i++) unset($payload['maps'][$i]);
            $record->stage=$step;$record->payload=$payload;$record->revision++;$record->save();
        });
        return redirect()->route($this->name($r,'show'),$this->params($r,$school,['draft'=>$draft]))->with('success','Kies de aangepaste koppeling. Volgende stappen worden opnieuw gecontroleerd.');
    }

    public function restart(Request $r,int $draft)
    {
        $school=$this->school($r);
        $input=$r->validate(['step'=>['required','integer','min:1','max:5'],'revision'=>['required','integer','min:0']]);
        DB::transaction(function () use ($r,$school,$draft,$input) {
            DB::table('schools')->where('id',$school->id)->lockForUpdate()->first();
            $record=$this->draft($r,$school,$draft,true);
            abort_unless($record->revision===(int)$input['revision'] && (int)$input['step']<=$record->stage,409);
            $payload=$record->payload;
            for ($i=(int)$input['step'];$i<=5;$i++) unset($payload['maps'][$i]);
            if ((int)$input['step']<=2) unset($payload['evaluation_kept']);
            unset($payload['reviews']);
            $record->stage=(int)$input['step'];$record->payload=$payload;$record->revision++;$record->save();
        });
        return redirect()->route($this->name($r,'show'),$this->params($r,$school,['draft'=>$draft]));
    }

    public function commit(Request $r,int $draft,Dko3SubjectImportWizard $wizard)
    {
        $school=$this->school($r);
        $data=$r->validate(['revision'=>['required','integer','min:0'],'plan_hash'=>['required','string','size:64'],'confirm'=>['required','accepted'],'confirm_manual_conflicts'=>['sometimes','accepted']]);
        $count=DB::transaction(function () use ($r,$school,$draft,$wizard,$data) {
            DB::table('schools')->where('id',$school->id)->lockForUpdate()->first();
            $record=$this->draft($r,$school,$draft,true);
            abort_unless($record->stage===8 && $record->revision===(int)$data['revision'],409);
            $rows=$wizard->resolved($school,$record->payload,$record->school_year);
            $plan=$wizard->plan($school,$record->school_year,$rows);
            if ($plan['issues'] || !hash_equals($plan['hash'],$data['plan_hash'])) throw ValidationException::withMessages(['wizard'=>'De databank is gewijzigd of bevat geblokkeerde inschrijvingen. Controleer het eindoverzicht opnieuw.']);
            if (!hash_equals($plan['hash'],$record->payload['reviews'][6]??'') || !hash_equals($plan['hash'],$record->payload['reviews'][7]??'')) throw ValidationException::withMessages(['wizard'=>'Het importplan is gewijzigd. Bevestig lessen en lesgroepen opnieuw vanaf stap 6.']);
            if ($plan['manualConflicts'] && empty($data['confirm_manual_conflicts'])) throw ValidationException::withMessages(['wizard'=>'Bevestig de nieuwe combinaties bij leerlingen met manueel beheerde toewijzingen.']);
            $rows=array_values(array_filter($rows,fn($row)=>!in_array($row['source_line'],$plan['protectedRows'],true)));
            $wizard->commit($school,$record->school_year,$rows);
            $record->status='committed';$record->payload=null;$record->revision++;$record->save();
            AccessAudit::record('dko3.subject_wizard.committed',$school,null,['draft_id'=>$record->id,'school_year'=>$record->school_year,'rows'=>count($rows),'new_assignments'=>$plan['counts']['assignments']]);
            return count($rows);
        });
        return redirect()->route($this->name($r,'index'),$this->params($r,$school))->with('success',$count.' vakregels verwerkt. Bestaande, niet vermelde toewijzingen zijn behouden.');
    }

    public function cancel(Request $r,int $draft)
    {
        $school=$this->school($r);
        $data=$r->validate(['revision'=>['required','integer','min:0'],'confirm_cancel'=>['required','accepted']]);
        DB::transaction(function () use ($r,$school,$draft,$data) {
            $record=$this->draft($r,$school,$draft,true);
            abort_unless($record->revision===(int)$data['revision'],409);
            $record->status='cancelled';$record->payload=null;$record->revision++;$record->save();
            AccessAudit::record('dko3.subject_wizard.cancelled',$school,null,['draft_id'=>$record->id]);
        });
        return redirect()->route($this->name($r,'index'),$this->params($r,$school))->with('success','Import geannuleerd. Eerder aangemaakte stamgegevens blijven behouden.');
    }
}
