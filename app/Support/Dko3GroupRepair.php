<?php

namespace App\Support;

use App\Models\School;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Additive repair based on actual persisted source lessons, not inferred names or grades. */
final class Dko3GroupRepair
{
    public function inspect(School $school,string $year): array
    {
        $base=TeachingAssignments::active(TeachingAssignments::base($school))->where('y.school_year',$year)->where('v.evaluation_type','kcj');
        $rows=(clone $base)->orderBy('a.id')->get(['a.id','s.id as student_id','s.first_name','s.last_name','v.id as subject_id','v.name as subject_name','a.grade_code','a.teacher_user_id','a.school_location_id','t.first_name as teacher_first','t.last_name as teacher_last','l.name as location_name'])->keyBy('id');
        $valid=TeachingAssignments::memberships($school)->where('y.school_year',$year)->pluck('a.id')->flip();
        $missing=$rows->reject(fn($r)=>$valid->has($r->id));
        $lessons=DB::table('dko3_lessons')->where('school_id',$school->id)->where('school_year',$year)->orderBy('id')->get()->keyBy('id');
        $links=DB::table('dko3_lesson_assignments')->where('school_id',$school->id)->whereIn('assignment_id',$rows->keys())->orderBy('id')->get()->groupBy('assignment_id');
        $groups=DB::table('lesson_groups')->where('school_id',$school->id)->where('school_year',$year)->orderBy('id')->get()->keyBy('id');
        $members=DB::table('lesson_group_members')->where('school_id',$school->id)->whereIn('lesson_group_id',$groups->keys())->orderBy('id')->get();
        $byGroup=$members->groupBy('lesson_group_id');
        $byAssignment=$members->whereNull('ended_at')->groupBy('student_subject_assignment_id');
        $outside=DB::table('lesson_group_members as gm')->join('lesson_groups as lg','lg.id','=','gm.lesson_group_id')
            ->whereIn('gm.student_subject_assignment_id',$rows->keys())->whereNull('gm.ended_at')->whereNull('lg.archived_at')
            ->where(fn($q)=>$q->where('lg.school_id','<>',$school->id)->orWhere('gm.school_id','<>',$school->id)->orWhere('lg.school_year','<>',$year))
            ->pluck('gm.student_subject_assignment_id')->flip();
        $buckets=[];$unresolved=[];
        foreach($rows as $row){
            $sourceLinks=$links->get($row->id,collect());
            $matching=$sourceLinks->map(fn($l)=>$lessons->get($l->dko3_lesson_id))->filter(fn($l)=>$l && (int)$l->teacher_user_id===(int)$row->teacher_user_id && (int)$l->school_location_id===(int)$row->school_location_id);
            foreach($matching as $source) $buckets[$source->id.'|'.$row->subject_id]['rows'][]=$row;
            if($missing->has($row->id) && $matching->isEmpty()) {
                $reason=$sourceLinks->isEmpty()?'Geen DKO3-bronles gekoppeld (mogelijk oude import of manuele toewijzing).':'Bronles en toewijzing verschillen van schooljaar, leerkracht of vestiging.';
                $key=$row->subject_id.'|'.$row->teacher_user_id.'|'.$row->school_location_id.'|'.$reason;
                $unresolved[$key]['reason']=$reason;$unresolved[$key]['rows'][]=$row;
            }
        }
        $items=[];$safeCount=0;
        foreach($buckets as $key=>$bucket){
            [$lessonId,$subjectId]=explode('|',$key);
            $lesson=$lessons->get((int)$lessonId);$set=collect($bucket['rows'])->unique('id')->values();
            $need=$set->filter(fn($r)=>$missing->has($r->id))->values();
            if($need->isEmpty()) continue;
            $first=$set->first();$ids=$set->pluck('id')->map(fn($id)=>(int)$id)->all();
            $linked=$groups->first(fn($g)=>(int)$g->dko3_lesson_id===(int)$lessonId && (int)$g->education_subject_id===(int)$subjectId);
            $overlaps=$set->flatMap(fn($r)=>$byAssignment->get($r->id,collect()))->pluck('lesson_group_id')->unique()
                ->map(fn($id)=>$groups->get($id))->filter(fn($g)=>$g&&!$g->archived_at);
            $matches=fn($g)=>(int)$g->education_subject_id===(int)$subjectId && (int)$g->teacher_user_id===(int)$lesson->teacher_user_id && (int)$g->school_location_id===(int)$lesson->school_location_id;
            $meeting=Dko3LessonSynchronizer::singleMeeting($lesson->schedule);
            $candidates=$groups->filter(fn($g)=>!$g->archived_at && $matches($g))->values();
            $reason=null;$action=$linked?'add':'create';$target=$linked;
            if($set->contains(fn($row)=>$outside->has($row->id))) $reason='Een groepslidmaatschap verwijst naar een andere school of ander schooljaar. Controleer de gegevens.';
            elseif($set->contains(fn($row)=>$links->get($row->id,collect())->count()!==1)) $reason='Minstens één vaktoewijzing heeft meerdere bronlessen. Controleer de lesindeling.';
            elseif($linked && ($linked->archived_at||!$matches($linked))) $reason='De bronles is gekoppeld aan een gearchiveerde of afwijkende groep.';
            elseif($overlaps->contains(fn($g)=>!$linked || (int)$g->id!==(int)$linked->id)) $reason='Leerlingen behoren al tot een andere actieve groep. Bestaande groepsindeling blijft behouden.';
            elseif($linked && $byGroup->get($linked->id,collect())->contains(fn($m)=>in_array((int)$m->student_subject_assignment_id,$ids,true) && $m->ended_at)) $reason='Een eerder beëindigd groepslidmaatschap wordt niet automatisch heropend.';
            elseif(!$linked) {
                // A manual empty group at the same known weekly time is an explicit, safe candidate only
                // if there is exactly one, it has no history and no other source group needs it.
                $emptyMatches=$candidates->filter(fn($g)=>!$g->dko3_lesson_id && $meeting['weekday']!==null &&
                    (int)$g->weekday===$meeting['weekday'] && (string)$g->starts_at===$meeting['starts_at'] && (string)$g->ends_at===$meeting['ends_at'] && $byGroup->get($g->id,collect())->isEmpty());
                $possible=$candidates->filter(fn($g)=>!$g->dko3_lesson_id && ($meeting['weekday']===null || !$g->weekday || ((int)$g->weekday===$meeting['weekday'] && (!$g->starts_at || (string)$g->starts_at===$meeting['starts_at']))));
                if($emptyMatches->count()===1 && $possible->count()===1 && $lesson->room===null){$target=$emptyMatches->first();$action='adopt';}
                elseif($possible->isNotEmpty()) $reason='Er bestaat een mogelijk passende handmatige groep. Controleer de samenstelling voordat je een nieuwe groep maakt.';
            }
            $items[$key]=['key'=>$key,'lesson'=>$lesson,'subject'=>$first->subject_name,'rows'=>$set->all(),'missing'=>$need->all(),
                'action'=>$reason?'review':$action,'reason'=>$reason,'group'=>$target,'candidates'=>$candidates->all()];
        }
        // Never allow two source lessons to claim the same unlinked empty group.
        $adoptions=collect($items)->where('action','adopt')->groupBy(fn($i)=>$i['group']->id);
        foreach($adoptions as $matches) if($matches->count()>1) foreach($matches as $key=>$item) {
            $items[$item['key']]['action']='review';$items[$item['key']]['reason']='Dezelfde bestaande groep past bij meerdere bronlessen.';
        }
        foreach($items as $item) if($item['action']!=='review')$safeCount+=count($item['missing']);
        $coTeaching=Dko3CoTeaching::fromStored($school,$year);
        // Fingerprint only school/year scoped state, with stable order and no timestamps generated at read time.
        $hash=hash('sha256',json_encode([$school->id,$year,$rows->values()->all(),$lessons->values()->all(),$links->all(),$groups->values()->all(),$members->all(),$items,$unresolved],JSON_THROW_ON_ERROR));
        return compact('items','unresolved','safeCount','hash','coTeaching')+['missingCount'=>$missing->count()];
    }

    /** Caller holds the school lock and validates the displayed plan fingerprint. */
    public function apply(School $school,string $year,array $plan,?string $key): array
    {
        $selected=$key===null?array_filter($plan['items'],fn($i)=>$i['action']!=='review'):array_filter($plan['items'],fn($i)=>$i['key']===$key && $i['action']!=='review');
        if($key!==null && !$selected) throw ValidationException::withMessages(['repair'=>'Deze groepskoppeling is niet meer veilig beschikbaar.']);
        $created=0;$added=0;
        foreach($selected as $item){
            $lesson=$item['lesson'];$first=$item['rows'][0];$group=$item['group'];$id=$group?->id;
            if($item['action']==='create'){
                $id=DB::table('lesson_groups')->insertGetId(['school_id'=>$school->id,'school_year'=>$year,'dko3_lesson_id'=>$lesson->id,
                    'education_subject_id'=>$first->subject_id,'teacher_user_id'=>$lesson->teacher_user_id,'school_location_id'=>$lesson->school_location_id,
                    'name'=>mb_substr($lesson->name?:($item['subject'].' – '.$lesson->schedule),0,150),'created_at'=>now(),'updated_at'=>now()]+Dko3LessonSynchronizer::singleMeeting($lesson->schedule));
                $created++;
            } elseif($item['action']==='adopt'){
                DB::table('lesson_groups')->where('school_id',$school->id)->where('id',$id)->whereNull('dko3_lesson_id')->update(['dko3_lesson_id'=>$lesson->id,'updated_at'=>now()]);
            }
            $exists=DB::table('lesson_group_members')->where('school_id',$school->id)->where('lesson_group_id',$id)->pluck('student_subject_assignment_id')->flip();
            foreach($item['missing'] as $row){
                if($exists->has($row->id))throw ValidationException::withMessages(['repair'=>'Een groepslid is ondertussen gewijzigd. Vernieuw de controle.']);
                DB::table('lesson_group_members')->insert(['school_id'=>$school->id,'lesson_group_id'=>$id,'student_subject_assignment_id'=>$row->id,'created_at'=>now(),'updated_at'=>now()]);
                $added++;
            }
            AccessAudit::record('dko3.group.repaired',$school,null,['school_year'=>$year,'group_id'=>$id,'action'=>$item['action'],'added'=>count($item['missing'])]);
        }
        return compact('created','added');
    }
}
