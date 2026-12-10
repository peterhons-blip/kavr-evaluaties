<?php

namespace App\Support;

use App\Models\{School, SchoolLocation, EducationDomain, EducationSubject, EducationDomainGrade, EducationProgram, EducationOption, EducationGradeYear, EducationSubjectOffering, Student, StudentSchoolYear, StudentDomainEnrollment, StudentProgramEnrollment, StudentSubjectEnrollment, StudentSubjectAssignment};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Dko3SubjectImportWizard
{
    public const STEPS = [1=>'Vestigingsplaatsen',2=>'Vakken en domeinen',3=>'Graden en leerjaren',4=>'Leerkrachten',5=>'Leerlingen',6=>'Lessen en lesroosters',7=>'Lesgroepen en groepsindelingen',8=>'Eindcontrole'];

    public static function norm(string $text): string
    {
        return preg_replace('/\s+/u',' ',mb_strtolower(trim($text)));
    }

    private static function compactName(string $name): string
    {
        return preg_replace('/[^\p{L}\p{N}]+/u','',self::norm($name));
    }

    /** Suggestions never establish an identity: the administrator must choose. */
    private function subjectSuggestions(array $g,array $cat): array
    {
        $name=self::compactName($g['name']);
        if (mb_strlen($name)<3) return [];
        $scores=[];
        foreach ($cat['subjects'] as $subject) {
            if (isset($g['candidateIds']) && !in_array((string)$subject->id,$g['candidateIds'],true)) continue;
            $candidate=self::compactName($subject->name);
            if ($candidate==='') continue;
            similar_text($name,$candidate,$score);
            if ($name===$candidate) $score=100;
            if ($score>=72) $scores[$subject->id]=$score;
        }
        arsort($scores,SORT_NUMERIC);
        return array_map('strval',array_slice(array_keys($scores),0,3));
    }

    private function key(string $text): string { return hash('sha256',$text); }
    private function subjectKey(array $row): string { return isset($row['subject_code'])?'code:'.$row['subject_code']:self::norm($row['subject']); }
    private function fail(string $message): never { throw ValidationException::withMessages(['wizard'=>$message]); }

    /** Active, tenant-scoped catalogues. Hidden and inactive staff cannot be assigned. */
    public function catalog(School $school): array
    {
        $scope=fn ($class)=>$class::where('school_id',$school->id);
        $domains=$scope(EducationDomain::class)->where('is_active',true)->orderBy('name')->get()->keyBy('id');
        $locations=$scope(SchoolLocation::class)->where('is_active',true)->orderBy('name')->get()->keyBy('id');
        $subjects=$scope(EducationSubject::class)->where('is_active',true)->whereIn('education_domain_id',$domains->keys())->orderBy('name')->get()->keyBy('id');
        $grades=$scope(EducationDomainGrade::class)->where('is_active',true)->get()->keyBy(fn ($g)=>$g->education_domain_id.'|'.strtoupper($g->grade_code));
        $programs=$scope(EducationProgram::class)->where('is_active',true)->whereIn('education_domain_id',$domains->keys())->orderBy('name')->get()->keyBy('id');
        $options=$scope(EducationOption::class)->where('is_active',true)->whereIn('education_program_id',$programs->keys())->orderBy('name')->get()->keyBy('id');
        $years=$scope(EducationGradeYear::class)->where('is_active',true)->whereIn('education_program_id',$programs->keys())->get()->filter(fn ($y)=>!$y->education_option_id || $options->has($y->education_option_id))->keyBy('id');
        $offerings=$scope(EducationSubjectOffering::class)->where('is_active',true)->get();
        $allTeachers=$school->users()->orderBy('last_name')->orderBy('first_name')->get();
        $teachers=$allTeachers->filter(fn ($u)=>$u->is_active && $u->pivot->is_active && !$u->pivot->dko3_hidden_at)->keyBy('id');
        // Include removed/inactive names in ambiguity detection, but never link to them.
        $allStudents=Student::withTrashed()->where('school_id',$school->id)->orderBy('last_name')->orderBy('first_name')->get();
        $students=$allStudents->filter(fn ($s)=>$s->is_active && !$s->trashed())->keyBy('id');
        $aliases=DB::table('dko3_subject_import_aliases')->where('school_id',$school->id)->get()->keyBy(fn ($a)=>$a->kind.'|'.$a->source_hash);
        return compact('school','domains','locations','subjects','grades','programs','options','years','offerings','teachers','allTeachers','allStudents','students','aliases');
    }

    private function yearLabel($year,array $cat): string
    {
        $program=$cat['programs']->get($year->education_program_id);
        $option=$cat['options']->get($year->education_option_id);
        return $program->name.($option?' · '.$option->name:'').' · '.$year->code;
    }

    private function programKindAllowed($program,string $grade): bool
    {
        return $program->kind===match($grade){'S'=>'specialization','C'=>'short',default=>'regular'};
    }

    private function gradeAllowed($config, $program, int $study): bool
    {
        if (!$config) return false;
        $max=match($program?->audience) {
            'adult'=>(int)$config->years_adult,
            'youth'=>(int)$config->years_youth,
            default=>max((int)$config->years_youth,(int)$config->years_adult),
        };
        return $study <= $max;
    }

    /** Reuse a uniquely matching existing lesson in the same year, never a name-only alias.
     * If identical source rows or multiple candidate dossiers match, require manual review.
     */
    private function rememberedStudents(array $payload,array $cat,string $year,$byName): array
    {
        $ambiguous=$byName->filter(fn($matches)=>$matches->count()>1);
        if ($ambiguous->isEmpty()) return [];
        $candidateIds=$ambiguous->flatten(1)->pluck('id')->unique()->values();
        $school=$cat['school'];
        $teacherByLine=[];
        foreach ($this->groups(4,$payload,$cat,$year) as $group) {
            $stored=$payload['maps'][4][$group['key']]??null;
            if ($stored!==null && $this->validTarget(4,$group,(string)$stored,$cat))
                foreach ($group['lines'] as $line) $teacherByLine[$line]=(int)$stored;
        }
        $tuple=fn($subject,$teacher,$location,$grade)=>implode('|',[(int)$subject,(int)$teacher,(int)$location,strtoupper((string)$grade)]);
        $source=[];$counts=[];
        foreach($payload['rows'] as $row){
            $name=self::norm($row['student']);
            if (!$ambiguous->has($name)) continue;
            $subject=$payload['maps'][2][$this->key($this->subjectKey($row))]??null;
            $location=$payload['maps'][1][$this->key(self::norm($row['location']))]??null;
            $teacher=$teacherByLine[$row['line']]??null;
            if (!$subject || !$location || !$teacher || !$cat['subjects']->has((int)$subject) || !$cat['locations']->has((int)$location)
                || !preg_match('/^[1-4CS]\.[1-9]$/iD',$row['grade'])) continue;
            $key=$name.'|'.$tuple($subject,$teacher,$location,$row['grade']);
            $source[$row['line']]=$key;
            $counts[$key]=($counts[$key]??0)+1;
        }
        if (!$source) return [];
        $base=TeachingAssignments::base($school)->where('y.school_year',$year)->whereIn('s.id',$candidateIds);
        $active=TeachingAssignments::active(clone $base)->pluck('a.id')->flip();
        $matches=[];
        foreach($base->get(['a.id','s.id as student_id','s.first_name','s.last_name','v.id as subject_id',
            'a.teacher_user_id','a.school_location_id','a.grade_code']) as $row){
            $key=self::norm($row->last_name.', '.$row->first_name).'|'.$tuple($row->subject_id,$row->teacher_user_id,$row->school_location_id,$row->grade_code);
            $matches[$key][$row->student_id]=($matches[$key][$row->student_id]??false)||$active->has($row->id);
        }
        $result=[];
        foreach($source as $line=>$key){
            $candidates=$matches[$key]??[];
            if ($counts[$key]!==1 || count($candidates)!==1 || !reset($candidates)) continue;
            $id=array_key_first($candidates);
            if ($cat['students']->has($id)) $result[$line]=(string)$id;
        }
        return $result;
    }

    /** Group source values; ambiguous people are handled per row, with contextual reuse of prior lessons. */
    public function groups(int $stage,array $payload,array $cat,string $year): array
    {
        $field=match($stage){1=>'location',2=>'subject',3=>'grade',4=>'teacher',5=>'student'};
        $stored=$payload['maps'][$stage]??[];
        $byName=match($stage){
            1=>$cat['locations']->groupBy(fn ($v)=>self::norm($v->name)),
            2=>$cat['subjects']->groupBy(fn ($v)=>self::norm($v->name)),
            4=>$cat['allTeachers']->groupBy(fn ($v)=>self::norm($v->last_name.', '.$v->first_name)),
            5=>$cat['allStudents']->groupBy(fn ($v)=>self::norm($v->last_name.', '.$v->first_name)),
            default=>collect(),
        };
        $remembered=$stage===5&&!isset($payload['rows'][0]['number'])?$this->rememberedStudents($payload,$cat,$year,$byName):[];
        $byNumber=$stage===5?$cat['allStudents']->keyBy('dko3_stamnummer'):collect();
        $groups=[];
        foreach ($payload['rows'] as $row) {
            $name=$row[$field];
            $norm=self::norm($name);
            $matches=$byName->get($norm,collect());
            if ($stage===2 && $matches->isEmpty()) {
                $matches=$cat['subjects']->filter(fn ($s)=>$s->discipline && self::norm($s->name.' ('.$s->discipline.')')===$norm);
            }
            if ($stage===2 && isset($row['subject_code'])) {
                $norm=$this->subjectKey($row);
                $domainMatches=$cat['domains']->filter(fn($d)=>self::norm($d->name)===self::norm($row['domain']))->keys();
                $coded=$cat['subjects']->filter(fn($s)=>$domainMatches->contains($s->education_domain_id) && (string)$s->code===$row['subject_code']);
                $matches=$coded->isNotEmpty()?$coded:$matches->filter(fn($s)=>$domainMatches->contains($s->education_domain_id));
            }
            if ($stage===5 && isset($row['number'])) {
                $norm='stamnummer:'.$row['number'];
                $student=$byNumber->get($row['number']);
                $matches=$student?collect([$student]):collect();
            }
            $subjectId=null;
            if ($stage===3) {
                $subjectId=$payload['maps'][2][$this->key($this->subjectKey($row))]??null;
                $norm=$subjectId.'|'.strtoupper($row['grade']);
            } elseif (in_array($stage,[4,5],true) && $matches->count()>1) {
                $norm.='|row:'.$row['line'];
            }
            $key=$this->key($norm);
            if (isset($groups[$key])) { $groups[$key]['lines'][]=$row['line']; continue; }
            $g=['key'=>$key,'name'=>$name,'lines'=>[$row['line']],'row'=>$row,'target'=>null,'choices'=>[],
                'blocked'=>null,'newYears'=>[],'automatic'=>false,'ambiguous'=>$matches->count()>1];
            if ($stage===3) {
                $subject=$cat['subjects']->get($subjectId);
                $grade=strtoupper($row['grade']);
                $g['name']=$row['subject'].' · '.$grade;
                $g['subjectName']=$subject?->name.($subject?->discipline?' · '.$subject->discipline:'');
                $g['subjectId']=$subjectId;
                $g['gradeCode']=$grade;
                if (!$subject || !preg_match('/^([1-4CS])\.([1-9])$/D',$grade,$m)) {
                    $g['blocked']='Vak of graadcode is ongeldig; controleer de vorige stap.';
                } else {
                    $config=$cat['grades']->get($subject->education_domain_id.'|'.$m[1]);
                    $study=(int)$m[2];
                    $g['domain']=$cat['domains']->get($subject->education_domain_id)->name;
                    $g['domainId']=(int)$subject->education_domain_id;
                    $g['gradePart']=$m[1];
                    $g['neededYear']=$study;
                    $g['gradeConfigMissing']=!$config;
                    if (!$this->gradeAllowed($config,null,$study)) {
                        $g['blocked']='Graad '.$grade.' valt buiten de actieve graadinstellingen van '.$g['domain'].'. Voeg de graad toe of corrigeer de trajectlengte in Graden en leerjaren.';
                    } else {
                        $g['choices']['only']='Leerjaar '.$grade;
                        // A valid source code is sufficient. No study programme is required.
                        $g['target']='only';
                        $validYears=$cat['years']->filter(function ($y) use ($cat,$subject,$grade,$config,$study) {
                            $p=$cat['programs']->get($y->education_program_id);
                            return $p->education_domain_id==$subject->education_domain_id && $this->programKindAllowed($p,$grade[0]) && strtoupper($y->code)===$grade
                                && $this->gradeAllowed($config,$p,$study)
                                && (!$subject->education_option_id || $y->education_option_id==$subject->education_option_id);
                        });
                        foreach ($validYears as $y) $g['choices']['year:'.$y->id]=$this->yearLabel($y,$cat);
                        // Only an explicit existing subject offering is reliable for an automatic trajectory.
                        $offered=$cat['offerings']->filter(fn ($o)=>$o->school_year===$year && $o->education_subject_id==$subject->id && $validYears->has($o->education_grade_year_id))->pluck('education_grade_year_id')->unique();
                        if ($offered->count()===1) $g['target']='year:'.$offered->first();
                        foreach ($cat['programs'] as $p) {
                            if ($p->education_domain_id!=$subject->education_domain_id || !$this->programKindAllowed($p,$m[1]) || !$this->gradeAllowed($config,$p,$study)) continue;
                            $possible=$cat['options']->filter(fn ($o)=>$o->education_program_id==$p->id)->all();
                            if (!$subject->education_option_id) $possible[0]=null;
                            foreach ($possible as $o) {
                                if ($subject->education_option_id && (!$o || $o->id!=$subject->education_option_id)) continue;
                                $oid=$o?->id;
                                $exists=$cat['years']->contains(fn ($y)=>$y->education_program_id==$p->id && (int)$y->education_option_id===(int)$oid && strtoupper($y->code)===$grade);
                                if (!$exists) $g['newYears']['new:'.$p->id.':'.($oid??0)]='Leerjaar aanmaken: '.$p->name.($o?' · '.$o->name:'').' · '.$grade;
                            }
                        }
                    }
                }
            } else {
                $models=$cat[match($stage){1=>'locations',2=>'subjects',4=>'teachers',5=>'students'}];
                if ($matches->count()===1 && $models->has($matches->first()->id)) $g['target']=(string)$matches->first()->id;
                if (in_array($stage,[1,2],true) && $matches->isEmpty() && !($stage===2 && isset($row['subject_code']))) {
                    $alias=$cat['aliases']->get($field.'|'.$this->key($norm));
                    if ($alias && $models->has($alias->target_id)) $g['target']=(string)$alias->target_id;
                }
                if (in_array($stage,[4,5],true) && $matches->count()===1 && !$models->has($matches->first()->id)) {
                    $g['blocked']='Exact dossier is inactief, verborgen of verwijderd. Controleer het gewone beheer.';
                }
                if ($stage===5 && isset($row['number'])) {
                    $g['name']=$row['student'].' · '.$row['number'];
                    $student=$matches->first();
                    $g['candidateIds']=$student&&$models->has($student->id)?[(string)$student->id]:[];
                    if (!$student || !$models->has($student->id) || ((string)$student->dko3_person_id!==$row['person_id'])) {
                        $g['target']=null;$g['blocked']='Stamnummer of persoon-ID ontbreekt, is inactief of conflicteert. Importeer eerst de leerlingenwerklijst en controleer het dossier.';
                    }
                }
                if ($stage===2 && isset($row['subject_code'])) {
                    $g['domain']=$row['domain'];
                    $g['candidateIds']=$cat['subjects']->filter(fn($s)=>self::norm($cat['domains']->get($s->education_domain_id)->name)===self::norm($row['domain']) && (!$s->code || (string)$s->code===$row['subject_code']))->pluck('id')->map(fn($id)=>(string)$id)->all();
                    if ($g['target']!==null && !in_array($g['target'],$g['candidateIds'],true)) $g['target']=null;
                    $codeAlias=$cat['aliases']->get('subject_code|'.$this->key($row['subject_code']));
                    if ($codeAlias) {
                        // A confirmed code identity takes precedence over a later name change.
                        $g['target']=in_array((string)$codeAlias->target_id,$g['candidateIds'],true)?(string)$codeAlias->target_id:null;
                    } elseif (!$g['target']) {
                        $alias=$cat['aliases']->get('subject|'.$this->key(self::norm($row['subject'])));
                        if ($alias && in_array((string)$alias->target_id,$g['candidateIds'],true)) $g['target']=(string)$alias->target_id;
                    }
                    $g['suggestedType']=DkoEvaluationType::forSubjectName($row['official_subject']);
                    $g['sourceMetadata']=Dko3SubjectMetadata::describe($row['official_subject'],$row['domain']);
                }
                if (in_array($stage,[4,5],true) && $matches->count()>1) {
                    $g['candidateIds']=$matches->filter(fn ($m)=>$models->has($m->id))->pluck('id')->map(fn ($id)=>(string)$id)->all();
                    if ($stage===5 && isset($remembered[$row['line']]) && in_array($remembered[$row['line']],$g['candidateIds'],true)) {
                        $g['target']=$remembered[$row['line']];$g['remembered']=true;
                    }
                }
            }
            if ($g['target']!==null) $g['automatic']=true;
            if (isset($stored[$key])) {
                $choice=(string)$stored[$key];
                if ($choice!==($g['target']??null)) unset($g['remembered']);
                if ($stage===3 && $choice==='' && isset($g['choices']['only'])) {
                    $g['target']='only'; $g['automatic']=true;
                } elseif ($this->validTarget($stage,$g,$choice,$cat)) {
                    $g['target']=$choice; $g['automatic']=false;
                } else {
                    $g['target']=null; $g['automatic']=false;
                }
            }
            if ($stage===2 && isset($g['suggestedType']) && $g['target']!==null) {
                $subject=$cat['subjects']->get((int)$g['target']);
                $g['typeMismatch']=$subject->evaluation_type!==$g['suggestedType'];
                $g['typeSignature']=$subject->id.':'.$subject->evaluation_type.':'.$g['suggestedType'];
                $g['typeKept']=($payload['evaluation_kept'][$key]??null)===$g['typeSignature'];
                $g['sourceConflict']=$subject->dko3_subject_code!==null && (string)$subject->dko3_subject_code!==$g['row']['subject_code'];
            }
            if ($stage===2 && $g['target']===null) $g['suggestionIds']=$this->subjectSuggestions($g,$cat);
            $groups[$key]=$g;
        }
        if ($stage===2) {
            $activeGroups=DB::table('lesson_groups')->where('school_id',$cat['school']->id)->whereNull('archived_at')->pluck('education_subject_id')->flip();
            foreach ($groups as &$g) {
                if (!empty($g['typeMismatch'])) $g['typeChangeBlocked']=$g['suggestedType']==='icj' && $activeGroups->has((int)$g['target']);
            }
            unset($g);
        }
        uasort($groups,fn ($a,$b)=>strnatcasecmp($a['name'],$b['name']) ?: $a['lines'][0]<=>$b['lines'][0]);
        return $groups;
    }

    private function validTarget(int $stage,array $g,string $choice,array $cat): bool
    {
        if ($g['blocked']) return false;
        if ($stage===3) return isset($g['choices'][$choice]);
        if (!ctype_digit($choice) || (int)$choice<1) return false;
        $models=$cat[match($stage){1=>'locations',2=>'subjects',4=>'teachers',5=>'students'}];
        if (!$models->has((int)$choice)) return false;
        return !isset($g['candidateIds']) || in_array($choice,$g['candidateIds'],true);
    }

    public function label(int $stage,array $g,array $cat): string
    {
        $id=$g['target'];
        if ($id===null) return 'Nog te koppelen';
        if ($stage===3) return $g['choices'][$id]??'Onbekend';
        $model=$cat[match($stage){1=>'locations',2=>'subjects',4=>'teachers',5=>'students'}]->get((int)$id);
        if (!$model) return 'Onbekend';
        if ($stage===2) return $cat['domains']->get($model->education_domain_id)->name.' · '.$model->name.($model->discipline?' · '.$model->discipline:'').' · '.strtoupper($model->evaluation_type);
        if ($stage===5) return $model->last_name.', '.$model->first_name.' · '.$model->dko3_stamnummer;
        if ($stage===4) return $model->last_name.', '.$model->first_name;
        return $model->name;
    }

    /** Save one confirmed batch. Caller owns transaction, draft row and school lock. */
    public function saveStage(School $school,int $stage,array $payload,string $year,array $answers,bool $canCreateLocations,bool $gradeOnlyAll=false): array
    {
        $cat=$this->catalog($school);
        $groups=$this->groups($stage,$payload,$cat,$year);
        $map=$payload['maps'][$stage]??[];
        $allowed=array_slice(array_filter($groups,fn ($g)=>$g['target']===null && !$g['blocked']),0,25,true);
        foreach ($answers as $key=>$answer) {
            if (!isset($allowed[$key]) || !is_array($answer)) $this->fail('De controlelijst is gewijzigd. Vernieuw de pagina.');
            $g=$allowed[$key];
            $choice=(string)($answer['choice']??'');
            if ($choice==='') continue;
                if ($stage===1 && $choice==='create') {
                if (!$canCreateLocations) abort(403);
                $name=trim((string)($answer['name']??$g['name']));
                if ($name==='' || mb_strlen($name)>150) $this->fail('Geef een geldige vestigingsnaam op.');
                $all=SchoolLocation::where('school_id',$school->id)->get()->filter(fn ($v)=>self::norm($v->name)===self::norm($name));
                if ($all->count()>1 || ($all->count()===1 && !$all->first()->is_active)) $this->fail('Vestiging bestaat dubbel of is inactief: '.$name.'. Controleer het vestigingsbeheer.');
                $model=$all->first();
                if (!$model) {
                    $model=SchoolLocation::create(['school_id'=>$school->id,'name'=>$name,'is_active'=>true,'is_main_location'=>false]);
                    AccessAudit::record('dko3.wizard.location.created',$school,null,['location_id'=>$model->id]);
                }
                $choice=(string)$model->id;
            } elseif ($stage===2 && $choice==='create') {
                $name=trim((string)($answer['name']??$g['name']));
                $domain=$cat['domains']->get((int)($answer['domain']??0));
                $type=$answer['type']??'';
                $discipline=trim((string)($answer['discipline']??''));
                if (isset($g['row']['domain']) && (!$domain || self::norm($domain->name)!==self::norm($g['row']['domain']))) $this->fail('Kies het domein uit de DKO3-export voor '.$g['name'].'.');
                if (!$domain || $name==='' || mb_strlen($name)>200 || mb_strlen($discipline)>120 || !in_array($type,['icj','kcj'],true)) $this->fail('Kies voor ieder nieuw vak een actief domein, een naam en ICJ of KCJ.');
                $all=EducationSubject::where('school_id',$school->id)->where('education_domain_id',$domain->id)->get()
                    ->filter(fn ($s)=>self::norm($s->name)===self::norm($name));
                if ($all->isNotEmpty()) $this->fail('Vaknaam bestaat al binnen dit domein: '.$name.'. Koppel aan het bestaande vak of controleer de catalogus.');
                $model=EducationSubject::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'name'=>$name,'code'=>$g['row']['subject_code']??null,'discipline'=>$discipline?:null,'evaluation_type'=>$type,'is_active'=>true]);
                AccessAudit::record('dko3.wizard.subject.created',$school,null,['subject_id'=>$model->id]);
                $choice=(string)$model->id;
            } elseif ($stage===3 && str_starts_with($choice,'new:')) {
                if (!isset($g['newYears'][$choice])) $this->fail('Ongeldige studierichting of optie voor '.$g['name'].'.');
                [, $pid,$oid]=explode(':',$choice);
                $grade=strtoupper($g['row']['grade']);
                [$gradePart,$study]=explode('.',$grade);
                $identity=['school_id'=>$school->id,'education_program_id'=>(int)$pid,'education_option_id'=>(int)$oid?:null,'code'=>$grade];
                $model=EducationGradeYear::firstOrCreate($identity,['grade'=>$gradePart,'study_year'=>(int)$study,'is_active'=>true]);
                if (!$model->is_active) $this->fail('Dit leerjaar is inactief. Controleer Graden en leerjaren.');
                if ($model->wasRecentlyCreated) AccessAudit::record('dko3.wizard.grade_year.created',$school,null,['grade_year_id'=>$model->id]);
                $choice='year:'.$model->id;
            } elseif (!$this->validTarget($stage,$g,$choice,$cat)) {
                $this->fail('Ongeldige of niet beschikbare koppeling voor '.$g['name'].'.');
            }
            $map[$key]=$choice;
            // Do not remember identity aliases for people across separate imports.
            if (in_array($stage,[1,2],true) && !($stage===2 && isset($g['row']['subject_code']))) {
                DB::table('dko3_subject_import_aliases')->updateOrInsert(
                    ['school_id'=>$school->id,'kind'=>$stage===1?'location':'subject','source_hash'=>$this->key(self::norm($g['name']))],
                    ['target_id'=>(int)$choice,'created_at'=>now(),'updated_at'=>now()]);
            }
        }
        foreach ($groups as $key=>$g) if ($g['target']!==null && !isset($map[$key])) $map[$key]=(string)$g['target'];
        $payload['maps'][$stage]=$map;
        $fresh=$this->groups($stage,$payload,$this->catalog($school),$year);
        if ($stage===2) {
            // Remember code-specific choices, including automatically recognized legacy subjects.
            $used=[];
            foreach($fresh as $key=>$g) {
                if (!isset($g['row']['subject_code']) || $g['target']===null) continue;
                $code=$g['row']['subject_code'];$target=(int)$g['target'];
                if (isset($used[$target]) && $used[$target]!==$code)
                    $this->fail('Verschillende DKO3-vakcodes verwijzen naar hetzelfde vak. Maak afzonderlijke vakken aan of controleer de catalogus.');
                $used[$target]=$code;
            }
            foreach($fresh as $g) {
                if (!isset($g['row']['subject_code']) || $g['target']===null) continue;
                $code=$g['row']['subject_code'];$target=(int)$g['target'];
                $model=EducationSubject::where('school_id',$school->id)->findOrFail($target);
                Dko3SubjectMetadata::fill($school,$model,$g['row']);
                DB::table('dko3_subject_import_aliases')->updateOrInsert(
                    ['school_id'=>$school->id,'kind'=>'subject_code','source_hash'=>$this->key($code)],
                    ['target_id'=>$target,'created_at'=>now(),'updated_at'=>now()]);
            }
        }
        if ($stage===3 && $gradeOnlyAll) {
            foreach ($fresh as $key=>$g) {
                if ($g['target']===null && isset($g['choices']['only'])) {
                    $payload['maps'][$stage][$key]='only';
                    $fresh[$key]['target']='only';
                }
            }
        }
        $complete=true;
        foreach ($fresh as $key=>$g) {
            if ($g['target']===null) { $complete=false; continue; }
            $payload['maps'][$stage][$key]=(string)$g['target'];
        }
        return [$payload,$complete];
    }

    /** Apply explicit type decisions for currently recognized, school-scoped source mappings. */
    public function reviewEvaluationTypes(School $school,array $old,array $payload,string $year,array $choices): array
    {
        $catalog=$this->catalog($school);
        $before=$this->groups(2,$old,$catalog,$year);
        $after=$this->groups(2,$payload,$catalog,$year);
        foreach ($choices as $key=>$choice) {
            if ($choice===null || $choice==='') continue;
            $g=$before[$key]??null;
            $current=$after[$key]??null;
            if (!$g || !$current || empty($g['typeMismatch']) || empty($current['typeMismatch']) ||
                $g['typeSignature']!==$current['typeSignature'] ||
                !in_array($choice,['keep:'.$g['typeSignature'],'apply:'.$g['typeSignature']],true)) {
                $this->fail('Een evaluatievorm of vakkoppeling is gewijzigd. Vernieuw de controlelijst.');
            }
            if (str_starts_with($choice,'keep:')) {
                $payload['evaluation_kept'][$key]=$g['typeSignature'];
                continue;
            }
            if ($current['typeChangeBlocked']) $this->fail('Dit vak heeft nog actieve lesgroepen. Behoud de evaluatievorm of controleer de groepen eerst via Lesgroepen.');
            $subject=$catalog['subjects']->get((int)$g['target']);
            $previous=$subject->evaluation_type;
            $subject->update(['evaluation_type'=>$g['suggestedType']]);
            unset($payload['evaluation_kept'][$key]);
            AccessAudit::record('education.subject.evaluation_type.updated',$school,null,['subject_id'=>$subject->id,'from'=>$previous,'to'=>$g['suggestedType']]);
        }
        $fresh=$this->groups(2,$payload,$this->catalog($school),$year);
        $complete=true;
        foreach ($fresh as $g) if (!empty($g['typeMismatch']) && empty($g['typeKept'])) $complete=false;
        return [$payload,$complete];
    }

    /** Revalidate every confirmed choice; never silently replace a stale target. */
    public function resolved(School $school,array $payload,string $year): array
    {
        $cat=$this->catalog($school);
        $byLine=[];
        for ($stage=1;$stage<=5;$stage++) {
            $groups=$this->groups($stage,$payload,$cat,$year);
            foreach ($groups as $key=>$g) {
                $stored=$payload['maps'][$stage][$key]??null;
                if ($stored===null || !$this->validTarget($stage,$g,(string)$stored,$cat)) $this->fail('Een koppeling in stap '.self::STEPS[$stage].' is niet meer geldig. Open die stap opnieuw.');
                foreach ($g['lines'] as $line) $byLine[$line][$stage]=(string)$stored;
            }
        }
        $rows=[];
        foreach ($payload['rows'] as $row) {
            $ids=$byLine[$row['line']];
            $subject=$cat['subjects']->get((int)$ids[2]);
            $rows[]=['source_line'=>$row['line'],'student_id'=>(int)$ids[5],'subject_id'=>(int)$ids[2],'domain_id'=>(int)$subject->education_domain_id,
                'location_id'=>(int)$ids[1],'teacher_id'=>(int)$ids[4],'grade_code'=>strtoupper($row['grade']),
                'grade_year_id'=>str_starts_with($ids[3],'year:')?(int)substr($ids[3],5):null]
                + (isset($row['lesson_id'])?['source'=>array_diff_key($row,['student'=>true,'first_name'=>true,'last_name'=>true,'number'=>true,'person_id'=>true,'line'=>true])]:[]);
        }
        return $rows;
    }

    /** Count real additions using the current database; never infer deletions from a partial file. */
    /** Additive subject-year configuration for rows actually processed by the final import. */
    private function subjectYearChanges(School $school,array $rows): array
    {
        $pairs=collect($rows)->map(fn($row)=>[
            'education_subject_id'=>(int)$row['subject_id'],'grade_code'=>strtoupper($row['grade_code']),
        ])->unique(fn($pair)=>$pair['education_subject_id'].'|'.$pair['grade_code'])->values();
        if ($pairs->isEmpty()) return [];
        $existing=DB::table('education_subject_grade_years')->where('school_id',$school->id)
            ->whereIn('education_subject_id',$pairs->pluck('education_subject_id')->unique())
            ->get()->keyBy(fn($record)=>$record->education_subject_id.'|'.$record->grade_code);
        return $pairs->filter(fn($pair)=>!($existing->get($pair['education_subject_id'].'|'.$pair['grade_code'])->is_active??false))
            ->map(fn($pair)=>$pair+['reactivate'=>$existing->has($pair['education_subject_id'].'|'.$pair['grade_code'])])
            ->values()->all();
    }

    public function plan(School $school,string $year,array $rows): array
    {
        $sy=StudentSchoolYear::where('school_id',$school->id)->where('school_year',$year)->get()->keyBy('student_id');
        $ids=$sy->pluck('id');
        $domains=StudentDomainEnrollment::where('school_id',$school->id)->whereIn('student_school_year_id',$ids)->get()->keyBy(fn ($e)=>$e->student_school_year_id.'|'.$e->education_domain_id);
        $programs=StudentProgramEnrollment::where('school_id',$school->id)->whereIn('student_school_year_id',$ids)->get()->keyBy(fn ($e)=>$e->student_school_year_id.'|'.$e->education_grade_year_id);
        $subjects=StudentSubjectEnrollment::where('school_id',$school->id)->whereIn('student_school_year_id',$ids)->get()->keyBy(fn ($e)=>$e->student_school_year_id.'|'.$e->education_subject_id);
        $assignments=StudentSubjectAssignment::where('school_id',$school->id)->whereIn('student_subject_enrollment_id',$subjects->pluck('id'))->get()->keyBy(fn ($e)=>$e->student_subject_enrollment_id.'|'.$e->teacher_user_id.'|'.$e->school_location_id.'|'.$e->grade_code);
        $counts=['school_years'=>0,'domains'=>0,'programs'=>0,'subjects'=>0,'assignments'=>0,'existing_assignments'=>0,'without_program'=>0,'existing_not_in_file'=>0,'inactive_domains'=>0,'inactive_programs'=>0];
        $seen=[];$matched=[];$issues=[];$rowStates=[];$manualConflicts=[];$protectedRows=[];
        $counts['ended_skipped']=0;$counts['manual_conflicts']=0;
        $managedYears=$assignments->filter(fn($a)=>$a->manually_managed)->map(fn($a)=>$subjects->firstWhere('id',$a->student_subject_enrollment_id)?->student_school_year_id)->filter()->unique()->flip();
        foreach ($rows as $r) {
            $student=$r['student_id'];$yearRecord=$sy->get($student);$sid=$yearRecord?->id;
            if ($yearRecord && $yearRecord->status!=='enrolled') $issues['year:'.$student]='Een geselecteerd leerlingdossier heeft een afgesloten schooljaar. Heropen het via leerlingenbeheer indien nodig.';
            $key=$student.'|'.$r['subject_id'];
            $subject=$sid?$subjects->get($sid.'|'.$r['subject_id']):null;
            $tail=$r['teacher_id'].'|'.$r['location_id'].'|'.$r['grade_code'];
            $assignmentIdentity=$key.'|'.$tail;
            $existing=$subject?$assignments->get($subject->id.'|'.$tail):null;
            if ($existing?->ended_at) {
                $rowStates[$r['source_line']]='ended';
                $protectedRows[]=$r['source_line'];
                if (!isset($seen['assignments'][$assignmentIdentity])) {$counts['ended_skipped']++;$seen['assignments'][$assignmentIdentity]=true;}
                continue;
            }
            if (!$existing && $sid && $managedYears->has($sid)) {
                $manualConflicts[]=$r['source_line'];
            }
            if ($subject && !$subject->is_active) $issues['subject:'.$key]='Een bestaande vakinschrijving is inactief. Controleer deze eerst via leerlingenbeheer.';
            foreach ([
                'school_years'=>[$student,$yearRecord],
                'domains'=>[$student.'|'.$r['domain_id'],$sid?$domains->get($sid.'|'.$r['domain_id']):null],
                'subjects'=>[$key,$subject],
            ] as $kind=>[$identity,$record]) {
                if (!isset($seen[$kind][$identity])) {
                    $seen[$kind][$identity]=true;
                    if (!$record) $counts[$kind]++;
                    elseif ($kind==='domains' && !$record->is_active) $counts['inactive_domains']++;
                }
            }
            if ($r['grade_year_id']) {
                $identity=$student.'|'.$r['grade_year_id'];
                if (!isset($seen['programs'][$identity])) {
                    $seen['programs'][$identity]=true;
                    $record=$sid?$programs->get($sid.'|'.$r['grade_year_id']):null;
                    if (!$record) $counts['programs']++;
                    elseif (!$record->is_active) $counts['inactive_programs']++;
                }
            } else $counts['without_program']++;
            if (isset($seen['assignments'][$assignmentIdentity])) { $rowStates[$r['source_line']]='duplicate'; continue; }
            $seen['assignments'][$assignmentIdentity]=true;
            if ($existing) { $counts['existing_assignments']++;$matched[$existing->id]=true;$rowStates[$r['source_line']]='existing'; }
            else { $counts['assignments']++;$rowStates[$r['source_line']]=in_array($r['source_line'],$manualConflicts,true)?'conflict':'new'; }
        }
        $counts['existing_not_in_file']=$assignments->filter(fn ($a)=>!$a->ended_at && !isset($matched[$a->id]))->count();
        $counts['manual_conflicts']=count($manualConflicts);
        $subjectYears=$this->subjectYearChanges($school,array_values(array_filter($rows,fn($row)=>!in_array($row['source_line'],$protectedRows,true))));
        $counts['subject_years_added']=count(array_filter($subjectYears,fn($pair)=>!$pair['reactivate']));
        $counts['subject_years_reactivated']=count(array_filter($subjectYears,fn($pair)=>$pair['reactivate']));
        $lessonPlan=app(Dko3LessonSynchronizer::class)->plan($school,$year,array_values(array_filter($rows,fn($row)=>!in_array($row['source_line'],$protectedRows,true))));
        $counts=array_merge($counts,$lessonPlan['counts']);
        $issues=array_values(array_unique(array_merge($issues,$lessonPlan['issues'])));
        return ['counts'=>$counts,'issues'=>$issues,'lessonWarnings'=>$lessonPlan['warnings'],'lessonReview'=>['sources'=>$lessonPlan['sources'],'groups'=>$lessonPlan['groups'],'groupAliases'=>$lessonPlan['groupAliases']??[],'existingSources'=>$lessonPlan['snapshot'][0]??[],'existingGroups'=>$lessonPlan['snapshot'][1]??[]],'rowStates'=>$rowStates,'protectedRows'=>$protectedRows,'manualConflicts'=>$manualConflicts,'hash'=>hash('sha256',json_encode([$rows,$counts,$issues,$rowStates,$protectedRows,$manualConflicts,$subjectYears,$lessonPlan],JSON_THROW_ON_ERROR))];
    }

    public function commit(School $school,string $year,array $rows): void
    {
        // Also cover drafts already past step 2 before this feature was deployed.
        $metadataSubjects=EducationSubject::where('school_id',$school->id)->whereIn('id',array_unique(array_column($rows,'subject_id')))->get()->keyBy('id');
        $metadataSeen=[];
        foreach ($rows as $r) {
            if (!isset($r['source']['subject_code'])) continue;
            $key=$r['subject_id'].'|'.$r['source']['subject_code'];
            if (isset($metadataSeen[$key])) continue;
            $metadataSeen[$key]=true;
            if ($model=$metadataSubjects->get($r['subject_id'])) Dko3SubjectMetadata::fill($school,$model,$r['source']);
        }
        $years=[];$domains=[];$programs=[];$subjects=[];$assignments=[];
        foreach ($rows as $r) {
            $student=$r['student_id'];
            $sy=$years[$student]??=StudentSchoolYear::firstOrCreate(['student_id'=>$student,'school_year'=>$year],['school_id'=>$school->id,'status'=>'enrolled']);
            if ((int)$sy->school_id!==(int)$school->id || $sy->status!=='enrolled') $this->fail('Schooljaarinschrijving is gewijzigd. Controleer de import opnieuw.');
            $dk=$student.'|'.$r['domain_id'];
            if (!isset($domains[$dk])) {
                StudentDomainEnrollment::updateOrCreate(['student_school_year_id'=>$sy->id,'education_domain_id'=>$r['domain_id']],['school_id'=>$school->id,'is_active'=>true]);
                $domains[$dk]=true;
            }
            $pk=$student.'|'.$r['grade_year_id'];
            if ($r['grade_year_id'] && !isset($programs[$pk])) {
                StudentProgramEnrollment::updateOrCreate(['student_school_year_id'=>$sy->id,'education_grade_year_id'=>$r['grade_year_id']],['school_id'=>$school->id,'is_active'=>true]);
                $programs[$pk]=true;
            }
            $sk=$student.'|'.$r['subject_id'];
            $enrollment=$subjects[$sk]??=StudentSubjectEnrollment::firstOrCreate(['student_school_year_id'=>$sy->id,'education_subject_id'=>$r['subject_id']],
                ['school_id'=>$school->id,'grade'=>$r['grade_code'],'study_year'=>$r['grade_code'],'is_active'=>true]);
            if ((int)$enrollment->school_id!==(int)$school->id || !$enrollment->is_active) $this->fail('Vakinschrijving is gewijzigd of inactief.');
            $ak=$sk.'|'.$r['teacher_id'].'|'.$r['location_id'].'|'.$r['grade_code'];
            if (isset($assignments[$ak])) continue;
            StudentSubjectAssignment::firstOrCreate(['student_subject_enrollment_id'=>$enrollment->id,'teacher_user_id'=>$r['teacher_id'],'school_location_id'=>$r['location_id'],'grade_code'=>$r['grade_code']],['school_id'=>$school->id]);
            $assignments[$ak]=true;
        }
        // Caller holds the school lock and final-import transaction; no changes during the wizard.
        $changes=$this->subjectYearChanges($school,$rows);
        $updates=array_map(fn($pair)=>[
            'school_id'=>$school->id,'education_subject_id'=>$pair['education_subject_id'],
            'grade_code'=>$pair['grade_code'],'is_active'=>true,'created_at'=>now(),'updated_at'=>now(),
        ],$changes);
        foreach (array_chunk($updates,200) as $chunk)
            DB::table('education_subject_grade_years')->upsert($chunk,['school_id','education_subject_id','grade_code'],['is_active','updated_at']);
        if ($updates) AccessAudit::record('education.subject_years.imported',$school,null,['school_year'=>$year,'count'=>count($updates)]);
        app(Dko3LessonSynchronizer::class)->commit($school,$year,$rows);
    }
}
