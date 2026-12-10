<?php

namespace App\Support;

use App\Models\School;
use Illuminate\Support\Facades\DB;

/** Read-only, live checks. A warning is not an instruction to delete or merge data. */
final class SchoolDataQuality
{
    public const CHECKS = [
        'no_assignment'=>['Leerlingen zonder actieve vaktoewijzing','warning','leerlingen','Actieve leerlingen met een lopende inschrijving in dit schooljaar, maar zonder bruikbare vaktoewijzing.'],
        'ungrouped'=>['KCJ-toewijzingen zonder passende lesgroep','warning','toewijzingen','Klassikale toewijzingen die nog niet in een passende actieve groep zitten. ICJ is hiervan uitgesloten.'],
        'empty_groups'=>['Lesgroepen zonder actieve leden','warning','lesgroepen','Niet-gearchiveerde groepen zonder passende actieve vaktoewijzingen. Een nieuwe, lege groep kan bewust zijn.'],
        'teacher_unavailable'=>['Vaktoewijzingen aan onbeschikbare leerkrachten','error','toewijzingen','Niet-beëindigde koppelingen met een ontbrekend, inactief of in DKO3 verborgen personeelsaccount.'],
        'invalid_assignments'=>['Andere ongeldige vaktoewijzingen','error','toewijzingen','Niet-beëindigde koppelingen met inactieve leerling, inschrijving, vak, domein of vestiging.'],
        'invalid_memberships'=>['Ongeldige groepslidmaatschappen','error','lidmaatschappen','Actieve groepsleden waarvan de vaktoewijzing niet meer actief of passend is bij de groep.'],
        'multiple_groups'=>['Vaktoewijzingen in meerdere lesgroepen','error','toewijzingen','Eenzelfde actuele KCJ-toewijzing zit in meer dan één actieve, passende groep.'],
        'grade'=>['Onbekende of ongeldige graad / leerjaar','warning','toewijzingen','Actieve toewijzingen zonder geldige graadcode in de actieve domeinstructuur.'],
        'subject_grade'=>['Leerjaar niet ingesteld bij vak','warning','toewijzingen','Actieve vaktoewijzingen met een leerjaar dat niet in de bevestigde vakconfiguratie staat. Nog niet ingestelde vakken worden niet als fout aangemerkt.'],
        'goals'=>['Vak- en graadcombinaties zonder leerdoelen','warning','combinaties','Gebruikte vakken en graden waarvoor geen actief toepasselijk leerdoel met actieve kerncompetentie bestaat. Algemene doelen tellen mee.'],
        'co_teaching'=>['Co-teaching herkend','info','leerling-vakmomenten','Dezelfde leerling volgt hetzelfde vak en leerjaar bij meerdere leerkrachten met hetzelfde eenduidige wekelijkse rooster, vestiging en lokaal.'],
        'parallel'=>['Meerdere leskoppelingen voor hetzelfde vak en leerjaar','info','combinaties','Kan bijvoorbeeld co-teaching of een vervanging zijn. Controleer of dit bewust is; verschillende graden of specialisatie worden niet als dubbel beschouwd.'],
    ];

    public function inspect(School $school,string $year): array
    {
        $results=array_fill_keys(array_keys(self::CHECKS),[]);
        if ($year==='') return ['results'=>$results,'students'=>0,'assignments'=>0,'groups'=>0];
        $id=$school->id;
        $current=TeachingAssignments::base($school)->where('y.school_year',$year)->whereNull('a.ended_at');
        $rows=(clone $current)->orderBy('s.last_name')->orderBy('s.first_name')->orderBy('a.id')->get([
            'a.id','a.grade_code','a.teacher_user_id','a.school_location_id','s.id as student_id','s.first_name','s.last_name',
            'v.id as subject_id','v.name as subject_name','v.discipline','v.evaluation_type','d.id as domain_id','d.name as domain_name',
            'l.name as location_name','t.first_name as teacher_first','t.last_name as teacher_last','t.is_active as teacher_active',
            'm.user_id as member_id','m.is_active as member_active','m.dko3_hidden_at as member_hidden',
            's.deleted_at','s.is_active as student_active','y.status as year_status','e.is_active as enrollment_active',
            'v.is_active as subject_active','d.is_active as domain_active','l.is_active as location_active',
        ]);
        $activeIds=TeachingAssignments::active(clone $current)->pluck('a.id')->map(fn($v)=>(int)$v)->flip();
        $active=$rows->filter(fn($a)=>$activeIds->has((int)$a->id));
        $pupils=DB::table('student_school_years as y')
            ->join('students as s',fn($j)=>$j->on('s.id','=','y.student_id')->on('s.school_id','=','y.school_id'))
            ->where('y.school_id',$id)->where('y.school_year',$year)->where('y.status','enrolled')
            ->where('s.is_active',true)->whereNull('s.deleted_at')->orderBy('s.last_name')->orderBy('s.first_name')
            ->get(['s.id','s.first_name','s.last_name']);
        $pupilsWithAssignments=$active->pluck('student_id')->map(fn($v)=>(int)$v)->flip();
        $row=fn($label,$detail,$route,$params,$studentId=null)=>compact('label','detail','route','params','studentId');
        $person=fn($a)=>trim($a->last_name.', '.$a->first_name,', ');
        $subject=fn($a)=>$a->subject_name.($a->discipline?' · '.$a->discipline:'');
        $context=fn($a)=>$subject($a).' · '.($a->grade_code?:'Graad onbekend').' · '.($a->location_name??'Vestiging onbekend').' · '.(trim(($a->teacher_last??'').', '.($a->teacher_first??''),', ')?:'Leerkracht onbekend');
        $assignmentRow=fn($a,$message='')=>$row($person($a),$context($a).($message?' — '.$message:''),'assignments.edit',['assignment'=>$a->id],$a->deleted_at?null:$a->student_id);
        foreach ($pupils as $p) {
            if (!$pupilsWithAssignments->has((int)$p->id)) $results['no_assignment'][]=$row($person($p),'Geen actieve vaktoewijzing','students.show',['student'=>$p->id,'school_year'=>$year],$p->id);
        }
        foreach ($rows as $a) {
            if (!$a->teacher_active || !$a->member_id || !$a->member_active || $a->member_hidden)
                $results['teacher_unavailable'][]=$assignmentRow($a,'Leerkracht niet actief/beschikbaar');
            $issues=[];
            if ($a->deleted_at || !$a->student_active) $issues[]='Leerling inactief/verwijderd';
            if ($a->year_status!=='enrolled') $issues[]='Schooljaar afgesloten';
            if (!$a->enrollment_active) $issues[]='Vakinschrijving inactief';
            if (!$a->subject_active || !$a->domain_active) $issues[]='Vak/domein inactief';
            if (!$a->location_active) $issues[]='Vestiging niet actief/beschikbaar';
            if ($issues) $results['invalid_assignments'][]=$assignmentRow($a,implode(' · ',$issues));
        }
        $groups=DB::table('lesson_groups as lg')
            ->leftJoin('education_subjects as v',fn($j)=>$j->on('v.id','=','lg.education_subject_id')->on('v.school_id','=','lg.school_id'))
            ->leftJoin('school_locations as l',fn($j)=>$j->on('l.id','=','lg.school_location_id')->on('l.school_id','=','lg.school_id'))
            ->where('lg.school_id',$id)->where('lg.school_year',$year)->whereNull('lg.archived_at')
            ->orderBy('lg.name')->get(['lg.id','lg.name','v.name as subject_name','l.name as location_name']);
        // Match every part of the tuple, not just the group ID or pupil ID.
        $valid=TeachingAssignments::memberships($school)->where('lg.school_year',$year)
            ->get(['gm.id','a.id as assignment_id','lg.id as group_id','lg.name as group_name']);
        $validByAssignment=$valid->groupBy('assignment_id');
        $validByGroup=$valid->groupBy('group_id');
        $validMemberIds=$valid->pluck('id')->map(fn($v)=>(int)$v)->flip();
        $recorded=DB::table('lesson_group_members as gm')
            ->join('lesson_groups as lg',fn($j)=>$j->on('lg.id','=','gm.lesson_group_id')->on('lg.school_id','=','gm.school_id'))
            ->where('gm.school_id',$id)->where('lg.school_year',$year)->whereNull('lg.archived_at')->whereNull('gm.ended_at')
            ->orderBy('lg.name')->orderBy('gm.id')->get(['gm.id','gm.student_subject_assignment_id','lg.id as group_id','lg.name as group_name']);
        $rowsById=$rows->keyBy('id');
        foreach ($recorded as $m) {
            if (!$validMemberIds->has((int)$m->id)) {
                $a=$rowsById->get($m->student_subject_assignment_id);
                $results['invalid_memberships'][]=$row($m->group_name,($a?$person($a):'Toewijzing #'.$m->student_subject_assignment_id).' — geen passende actieve koppeling','lesson-groups.show',['group'=>$m->group_id]);
            }
        }
        foreach ($groups as $g) {
            if (!$validByGroup->has($g->id)) $results['empty_groups'][]=$row($g->name,($g->subject_name??'Vak onbekend').' · '.($g->location_name??'Vestiging onbekend'),'lesson-groups.show',['group'=>$g->id]);
        }
        $grades=DB::table('education_domain_grades')->where('school_id',$id)->where('is_active',true)->get()
            ->keyBy(fn($g)=>$g->education_domain_id.'|'.strtoupper($g->grade_code));
        $goals=DB::table('learning_goals as goal')
            ->join('core_competencies as competency',fn($j)=>$j->on('competency.id','=','goal.core_competency_id')->on('competency.school_id','=','goal.school_id'))
            ->where('goal.school_id',$id)->where('goal.is_active',true)->where('competency.is_active',true)
            ->distinct()->get(['goal.education_domain_id','goal.education_subject_id','goal.grade_code','goal.evaluation_type']);
        $subjectYears=DB::table('education_subject_grade_years')->where('school_id',$id)->get()->groupBy('education_subject_id');
        $combinations=[];
        foreach ($active as $a) {
            $links=$validByAssignment->get($a->id,collect());
            if ($a->evaluation_type==='kcj' && $links->isEmpty()) $results['ungrouped'][]=$row($person($a),$context($a),'lesson-groups.index',['school_year'=>$year,'teacher_id'=>$a->teacher_user_id,'subject_id'=>$a->subject_id,'location_id'=>$a->school_location_id],$a->student_id);
            if ($links->count()>1) $results['multiple_groups'][]=$row($person($a),$context($a).' — '.$links->pluck('group_name')->implode(', '),'assignments.edit',['assignment'=>$a->id],$a->student_id);
            $code=strtoupper(trim($a->grade_code??''));
            $validCode=preg_match('/^([1-4CS])\.([1-9])$/D',$code,$parts);
            $config=$validCode?$grades->get($a->domain_id.'|'.$parts[1]):null;
            if (!$config || (int)$parts[2]>max((int)$config->years_youth,(int)$config->years_adult)) {
                $results['grade'][]=$assignmentRow($a,'Controleer Graden en leerjaren');
                continue;
            }
            $configured=$subjectYears->get($a->subject_id,collect());
            if ($configured->isNotEmpty() && !$configured->contains(fn($record)=>$record->is_active && $record->grade_code===$code))
                $results['subject_grade'][]=$assignmentRow($a,'Leerjaar niet ingesteld bij dit vak');
            $key=$a->subject_id.'|'.$parts[1].'|'.$a->evaluation_type;
            if (!isset($combinations[$key])) $combinations[$key]=['a'=>$a,'grade'=>$parts[1],'count'=>0];
            $combinations[$key]['count']++;
        }
        foreach ($combinations as $c) {
            $a=$c['a'];$grade=$c['grade'];
            $covered=$goals->contains(fn($g)=>
                ($g->education_domain_id===null || (int)$g->education_domain_id===(int)$a->domain_id) &&
                ($g->education_subject_id===null || (int)$g->education_subject_id===(int)$a->subject_id) &&
                ($g->grade_code===null || $g->grade_code===$grade) &&
                ($g->evaluation_type===null || $g->evaluation_type===$a->evaluation_type));
            if (!$covered) $results['goals'][]=$row($subject($a).' · graad '.$grade,$a->domain_name.' · '.strtoupper($a->evaluation_type).' · '.$c['count'].' actieve toewijzingen','education.goals',['domain'=>$a->domain_id,'grade'=>$grade,'type'=>$a->evaluation_type]);
        }
        $coTeaching=Dko3CoTeaching::fromStored($school,$year);
        foreach($coTeaching as $set) {
            $results['co_teaching'][]=$row($set['student'],$set['subject'].' · '.implode(' + ',$set['teacher_ids']).' · '.$set['location'].' · '.$set['schedule'],'data-quality.repair',['school_year'=>$year],$set['student_id']);
        }
        foreach ($active->filter(fn($a)=>trim($a->grade_code??'')!=='')->groupBy(fn($a)=>$a->student_id.'|'.$a->subject_id.'|'.strtoupper(trim($a->grade_code))) as $duplicates) {
            if ($duplicates->count()<2) continue;
            $ids=$duplicates->pluck('id')->map(fn($id)=>(int)$id)->all();
            // Suppress a generic parallel warning only when one actual simultaneous set covers every assignment.
            if (collect($coTeaching)->contains(fn($set)=>!array_diff($ids,array_keys($set['assignment_ids'])))) continue;
            $a=$duplicates->first();
            $results['parallel'][]=$row($person($a),$subject($a).' · '.$a->grade_code.' · '.$duplicates->count().' actieve koppelingen','assignments.index',['school_year'=>$year,'subject_id'=>$a->subject_id,'grade_code'=>$a->grade_code,'q'=>$a->last_name.' '.$a->first_name,'status'=>'active'],$a->student_id);
        }
        return ['results'=>$results,'students'=>$pupils->count(),'assignments'=>$active->count(),'groups'=>$groups->count()];
    }
}
