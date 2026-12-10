<?php

namespace App\Support;

use App\Models\School;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Source lessons are independent of subject-specific KCJ evaluation groups. */
final class Dko3LessonSynchronizer
{
    private function identity($student,$subject,$teacher,$location,$grade): string
    {
        return implode('|',[$student,$subject,$teacher,$location,strtoupper((string)$grade)]);
    }

    /** Only project an unambiguous single weekly meeting into the legacy fields. */
    public static function singleMeeting(string $schedule): array
    {
        $empty=['weekday'=>null,'starts_at'=>null,'ends_at'=>null];
        if (!preg_match('/^(ma|di|wo|do|vr|za|zo)\s+([0-2]\d:[0-5]\d)-([0-2]\d:[0-5]\d)\s+\(wekelijks\)$/iu',trim($schedule),$m)) return $empty;
        if ($m[2]>='24:00'||$m[3]>='24:00'||$m[2]>=$m[3]) return $empty;
        return ['weekday'=>array_search(strtolower($m[1]),['ma','di','wo','do','vr','za','zo'],true)+1,'starts_at'=>$m[2].':00','ends_at'=>$m[3].':00'];
    }

    /** Read schedules only from an already authorized, active assignment query. */
    public static function lessonRows(\Illuminate\Database\Query\Builder $assignments): \Illuminate\Support\Collection
    {
        return (clone $assignments)
            ->join('dko3_lesson_assignments as dla',fn($j)=>$j->on('dla.assignment_id','=','a.id')->on('dla.school_id','=','a.school_id'))
            ->join('dko3_lessons as dl',fn($j)=>$j->on('dl.id','=','dla.dko3_lesson_id')->on('dl.school_id','=','a.school_id')
                ->on('dl.school_year','=','y.school_year')->on('dl.teacher_user_id','=','a.teacher_user_id')->on('dl.school_location_id','=','a.school_location_id'))
            ->orderBy('dl.id')->get(['a.id as assignment_id','s.id as student_id','dl.id as lesson_id','dl.source_id','dl.name','dl.schedule','dl.room','v.name as subject_name','v.evaluation_type','l.name as location_name']);
    }

    /** Source lesson overview (one row per actual lesson; mixed subjects are kept together). */
    public static function timetable(\Illuminate\Support\Collection $rows): \Illuminate\Support\Collection
    {
        return $rows->groupBy('lesson_id')->map(function($set){
            $first=$set->first();
            return ['name'=>$first->name,'source_id'=>$first->source_id,'schedule'=>$first->schedule,'room'=>$first->room,
                'location'=>$first->location_name,'subjects'=>$set->pluck('subject_name')->unique()->sort()->implode(' · '),
                'evaluation_types'=>$set->pluck('evaluation_type')->filter(fn($type)=>in_array($type,['icj','kcj'],true))->unique()->sort()->values()->all(),
                'students'=>$set->pluck('student_id')->unique()->count(),'sort'=>self::singleMeeting($first->schedule)];
        })->sortBy(fn($r)=>sprintf('%02d|%s|%s',$r['sort']['weekday']??8,$r['sort']['starts_at']??'99:99:99',$r['schedule']))->values();
    }

    public function plan(School $school,string $year,array $rows): array
    {
        $counts=['lessons_new'=>0,'lessons_updated'=>0,'lesson_groups_new'=>0,'lesson_groups_existing'=>0,'lesson_groups_adopted'=>0,'lesson_members_new'=>0,'lesson_groups_review'=>0,'lesson_members_preserved'=>0];
        $rows=array_values(array_filter($rows,fn($r)=>isset($r['source']['lesson_id'])));
        if (!$rows) return ['counts'=>$counts,'issues'=>[],'warnings'=>[],'sources'=>[],'groups'=>[],'groupAliases'=>[],'snapshot'=>[]];
        $sources=[];$wanted=[];$issues=[];$warnings=[];
        $subjects=DB::table('education_subjects')->where('school_id',$school->id)->whereIn('id',array_unique(array_column($rows,'subject_id')))->get()->keyBy('id');
        $assignments=TeachingAssignments::base($school)->where('y.school_year',$year)->get(['a.id','a.ended_at','s.id as student_id','v.id as subject_id','a.teacher_user_id','a.school_location_id','a.grade_code'])
            ->keyBy(fn($a)=>$this->identity($a->student_id,$a->subject_id,$a->teacher_user_id,$a->school_location_id,$a->grade_code));
        $existing=DB::table('dko3_lessons')->where('school_id',$school->id)->where('school_year',$year)->orderBy('id')->get()->keyBy('source_id');
        $groups=DB::table('lesson_groups')->where('school_id',$school->id)->where('school_year',$year)->orderBy('id')->get()->keyBy('id');
        $members=DB::table('lesson_group_members')->where('school_id',$school->id)->whereIn('lesson_group_id',$groups->keys())->orderBy('id')->get();
        $aliases=DB::table('lesson_group_source_aliases')->where('school_id',$school->id)->whereIn('lesson_group_id',$groups->keys())->orderBy('id')->get();
        $byGroup=$members->groupBy('lesson_group_id');
        $byAssignment=$members->whereNull('ended_at')->groupBy('student_subject_assignment_id');
        $sourceLinks=DB::table('dko3_lesson_assignments')->where('school_id',$school->id)->whereIn('dko3_lesson_id',$existing->pluck('id'))->orderBy('id')->get();
        $assignmentSources=[];
        foreach($rows as $r){
            $s=$r['source'];$id=$s['lesson_id'];$subject=$subjects->get($r['subject_id']);
            if (!$subject) {$issues[]='Een vak uit de lessenexport is niet meer beschikbaar.';continue;}
            $metadata=['school_location_id'=>(int)$r['location_id'],'teacher_user_id'=>(int)$r['teacher_id'],
                'name'=>$s['lesson_name']?:null,'room'=>$s['room']?:null,'schedule'=>$s['schedule'],
                'teachers_regular'=>$s['teachers_regular']?:null,'teachers_current'=>$s['teachers_current']?:null];
            if (isset($sources[$id]) && $sources[$id]!==$metadata) $issues[]='Les-ID '.$id.': de gekoppelde leerkracht of vestiging verschilt per rij.';
            $sources[$id]=$metadata;
            $identity=$this->identity($r['student_id'],$r['subject_id'],$r['teacher_id'],$r['location_id'],$r['grade_code']);
            if ($subject->evaluation_type!=='kcj') continue;
            $key=$id.'|'.$r['subject_id'];
            $wanted[$key]['source_id']=$id;$wanted[$key]['subject_id']=(int)$r['subject_id'];
            $wanted[$key]['identities'][$identity]=$assignments->get($identity)?->id;
            $assignmentSources[$identity][$key]=true;
        }
        foreach($sources as $id=>$meta){
            $old=$existing->get($id);
            if (!$old) $counts['lessons_new']++;
            elseif (collect($meta)->contains(fn($value,$key)=>(string)$old->$key!==(string)$value)) $counts['lessons_updated']++;
        }
        // Find existing groups by either the primary source or a confirmed co-teaching alias.
        $linkedByKey=[];
        foreach($wanted as $key=>$w){
            $source=$existing->get($w['source_id']);
            if(!$source)continue;
            $primary=$groups->first(fn($g)=>(int)$g->dko3_lesson_id===(int)$source->id && (int)$g->education_subject_id===$w['subject_id']);
            $alias=$aliases->first(fn($a)=>(int)$a->dko3_lesson_id===(int)$source->id && (int)$a->education_subject_id===$w['subject_id']);
            if($primary || $alias)$linkedByKey[$key]=$primary??$groups->get($alias->lesson_group_id);
        }
        $clusters=Dko3CoTeaching::clusters(array_values(array_filter($rows,fn($r)=>$subjects->get($r['subject_id'])?->evaluation_type==='kcj')));
        $groupAliases=[];$blocked=[];
        foreach($clusters as $keys){
            $existingGroups=collect($keys)->map(fn($key)=>$linkedByKey[$key]??null)->filter()->unique('id')->values();
            if($existingGroups->count()>1){
                foreach($keys as $key)$blocked[$key]='Co-teaching: meerdere bestaande groepen; niet automatisch samenvoegen';
                continue;
            }
            $canonical=$keys[0];
            if($existingGroups->isNotEmpty()){
                $existingGroup=$existingGroups->first();
                $canonical=collect($keys)->first(fn($key)=>(int)($existing->get($wanted[$key]['source_id'])?->id??0)===(int)$existingGroup->dko3_lesson_id);
                if(!$canonical){foreach($keys as $key)$blocked[$key]='Co-teaching: primaire bronles ontbreekt in deze export';continue;}
                $oldSourceIds=$aliases->where('lesson_group_id',$existingGroup->id)->pluck('dko3_lesson_id')->map(fn($id)=>(int)$id)->all();
                $sourceIds=collect($keys)->map(fn($key)=>(int)($existing->get($wanted[$key]['source_id'])?->id??0))->all();
                if(array_diff($oldSourceIds,$sourceIds)){foreach($keys as $key)$blocked[$key]='Co-teaching: bestaande bronkoppelingen verschillen van de export';continue;}
            }
            $combined=[];
            foreach($keys as $key)$combined+=$wanted[$key]['identities'];
            // A single assignment in two genuinely different lessons is not safe to group.
            $ambiguous=collect(array_keys($combined))->contains(fn($identity)=>count($assignmentSources[$identity])!==1);
            if($ambiguous){foreach($keys as $key)$blocked[$key]='Co-teaching: een vaktoewijzing heeft meerdere bronlessen';continue;}
            $wanted[$canonical]['identities']=$combined;
            $wanted[$canonical]['co_source_ids']=array_values(array_map(fn($key)=>$wanted[$key]['source_id'],array_filter($keys,fn($key)=>$key!==$canonical)));
            foreach($keys as $key)if($key!==$canonical){$groupAliases[$key]=$canonical;unset($wanted[$key]);}
        }
        $actions=[];$used=[];
        foreach($wanted as $key=>$w){
            $id=$w['source_id'];$meta=$sources[$id];$old=$existing->get($id);
            $subject=$subjects->get($w['subject_id']);
            $ids=collect($w['identities'])->filter(fn($v)=>$v!==null)->map(fn($v)=>(int)$v)->values()->all();
            $linked=$linkedByKey[$key]??null;
            $overlaps=collect($ids)->flatMap(fn($aid)=>$byAssignment->get($aid,collect()))->pluck('lesson_group_id')->unique()
                ->map(fn($gid)=>$groups->get($gid))->filter(fn($g)=>$g&&!$g->archived_at);
            $matching=fn($g)=>(int)$g->education_subject_id===$w['subject_id']&&(int)$g->teacher_user_id===$meta['teacher_user_id']&&(int)$g->school_location_id===$meta['school_location_id'];
            $group=$linked;$action=$linked?'existing':'new';$reason=$blocked[$key]??null;
            $coSources=$w['co_source_ids']??[];
            if($linked && $aliases->contains('lesson_group_id',$linked->id) && !$coSources)
                $reason='Co-teaching: niet alle bronlessen of groepsleden komen overeen in deze export';
            if($linked && $coSources){
                $activeRoster=$byGroup->get($linked->id,collect())->whereNull('ended_at')->pluck('student_subject_assignment_id')->map(fn($n)=>(int)$n)->all();
                if(array_diff($activeRoster,$ids))$reason='Co-teaching: bestaande groep bevat andere actieve leden';
                if($byGroup->get($linked->id,collect())->contains(fn($m)=>$m->ended_at && in_array((int)$m->student_subject_assignment_id,$ids,true)))
                    $reason='Co-teaching: beëindigde groepsleden worden niet heropend';
            }
            if ($linked && ($linked->archived_at||!$matching($linked))) $reason='bestaande groep is gearchiveerd of leerkracht/vestiging gewijzigd';
            if (!$linked && $overlaps->count()===1) {
                $candidate=$overlaps->first();
                $roster=$byGroup->get($candidate->id,collect())->whereNull('ended_at')->pluck('student_subject_assignment_id')->map(fn($n)=>(int)$n)->all();
                if (!$candidate->dko3_lesson_id && $matching($candidate) && count($ids)===count($w['identities']) && !array_diff($roster,$ids) && !array_diff($ids,$roster)) {
                    $group=$candidate;$action='adopted';
                } else $reason='leerlingen zitten al in een andere of afwijkende groep';
            } elseif (!$linked && $overlaps->count()>1) $reason='leerlingen zitten al in meerdere groepen';
            if ($group && $overlaps->contains(fn($g)=>(int)$g->id!==(int)$group->id)) $reason='leerlingen zitten ook in een andere groep';
            if ($group && isset($used[$group->id])) $reason='dezelfde bestaande groep past bij meer dan één DKO3-les';
            foreach(array_keys($w['identities']) as $identity) if (count($assignmentSources[$identity])>1) $reason='dezelfde vaktoewijzing komt in meerdere DKO3-lessen voor';
            if ($reason) {
                $counts['lesson_groups_review']++;
                $warnings[]='Les-ID '.$id.' · '.$subject->name.': '.$reason.'. Brongegevens worden opgeslagen, groepsindeling blijft ongewijzigd.';
                continue;
            }
            if ($group) $used[$group->id]=true;
            $roster=$group?$byGroup->get($group->id,collect()):collect();
            $historical=$roster->keyBy('student_subject_assignment_id');
            $counts['lesson_members_preserved']+=$roster->whereNull('ended_at')->filter(fn($m)=>!in_array((int)$m->student_subject_assignment_id,$ids,true))->count();
            $counts['lesson_members_new']+=collect($w['identities'])->filter(fn($aid)=>$aid===null||!$historical->has($aid))->count();
            $counts['lesson_groups_'.$action]++;
            $actions[$key]=['source_id'=>$id,'subject_id'=>$w['subject_id'],'group_id'=>$group?->id,'action'=>$action,'identities'=>array_keys($w['identities']),'co_source_ids'=>$coSources];
        }
        return ['counts'=>$counts,'issues'=>array_values(array_unique($issues)),'warnings'=>$warnings,'sources'=>$sources,'groups'=>$actions,'groupAliases'=>$groupAliases,
            'snapshot'=>[$existing->values()->all(),$groups->values()->all(),$members->all(),$sourceLinks->all(),$aliases->all()]];
    }

    /** Must be called under the wizard's school lock and final transaction. */
    public function commit(School $school,string $year,array $rows): void
    {
        $plan=$this->plan($school,$year,$rows);
        if ($plan['issues']) throw ValidationException::withMessages(['wizard'=>implode(' ',$plan['issues'])]);
        if (!$plan['sources']) return;
        $sources=[];$previousSources=[];
        foreach($plan['sources'] as $sourceId=>$meta){
            $key=['school_id'=>$school->id,'school_year'=>$year,'source_id'=>(string)$sourceId];
            $old=DB::table('dko3_lessons')->where($key)->first();
            if ($old) {
                $previousSources[$sourceId]=$old;
                if (collect($meta)->contains(fn($value,$k)=>(string)$old->$k!==(string)$value))
                    DB::table('dko3_lessons')->where($key)->update($meta+['updated_at'=>now()]);
                $sources[$sourceId]=$old->id;
            } else $sources[$sourceId]=DB::table('dko3_lessons')->insertGetId($key+$meta+['created_at'=>now(),'updated_at'=>now()]);
        }
        $assignments=TeachingAssignments::active(TeachingAssignments::base($school))->where('y.school_year',$year)
            ->get(['a.id','s.id as student_id','v.id as subject_id','a.teacher_user_id','a.school_location_id','a.grade_code'])
            ->keyBy(fn($a)=>$this->identity($a->student_id,$a->subject_id,$a->teacher_user_id,$a->school_location_id,$a->grade_code));
        $links=[];
        foreach($rows as $r){
            if (!isset($r['source']['lesson_id'])) continue;
            $s=$r['source'];$aid=$assignments->get($this->identity($r['student_id'],$r['subject_id'],$r['teacher_id'],$r['location_id'],$r['grade_code']))?->id;
            if (!$aid) throw ValidationException::withMessages(['wizard'=>'Een lesinschrijving heeft geen geldige actieve vaktoewijzing.']);
            $meta=array_intersect_key($s,array_flip(['subject_code','official_subject','section','option','trajectory','program','administrative_code','administrative_name','administrative_official','enrollment_date','withdrawal_date','grade_section','alternative_context','end_of_grade']));
            $links[]=['school_id'=>$school->id,'dko3_lesson_id'=>$sources[$s['lesson_id']],'assignment_id'=>$aid,'source_metadata'=>json_encode($meta,JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()];
        }
        foreach(array_chunk($links,200) as $chunk) DB::table('dko3_lesson_assignments')->upsert($chunk,['dko3_lesson_id','assignment_id'],['source_metadata','updated_at']);
        $subjectNames=DB::table('education_subjects')->where('school_id',$school->id)->pluck('name','id');
        foreach($plan['groups'] as $g){
            $meta=$plan['sources'][$g['source_id']];$sourceId=$sources[$g['source_id']];
            $meeting=self::singleMeeting($meta['schedule']);
            $name=mb_substr($meta['name']?:($subjectNames->get($g['subject_id']).' – '.$meta['schedule']),0,150);
            $id=$g['group_id'];
            if (!$id) {
                $id=DB::table('lesson_groups')->insertGetId(['school_id'=>$school->id,'school_year'=>$year,'dko3_lesson_id'=>$sourceId,'education_subject_id'=>$g['subject_id'],
                    'teacher_user_id'=>$meta['teacher_user_id'],'school_location_id'=>$meta['school_location_id'],'name'=>$name,'created_at'=>now(),'updated_at'=>now()]+$meeting);
            } elseif ($g['action']==='adopted') {
                // Preserve manually maintained name and meeting details when adopting an exact roster.
                DB::table('lesson_groups')->where('school_id',$school->id)->where('id',$id)->update(['dko3_lesson_id'=>$sourceId,'updated_at'=>now()]);
            } else {
                // Refresh imported legacy timing only if nobody has manually changed it.
                $previous=$previousSources[$g['source_id']]??null;
                $record=DB::table('lesson_groups')->where('school_id',$school->id)->where('id',$id)->first();
                if ($previous && $record) {
                    $before=self::singleMeeting($previous->schedule);
                    if (collect($before)->every(fn($value,$key)=>(string)$record->$key===(string)$value))
                        DB::table('lesson_groups')->where('school_id',$school->id)->where('id',$id)->update($meeting+['updated_at'=>now()]);
                }
            }
            foreach($g['co_source_ids']??[] as $aliasSource){
                $key=['school_id'=>$school->id,'dko3_lesson_id'=>$sources[$aliasSource],'education_subject_id'=>$g['subject_id']];
                $alias=DB::table('lesson_group_source_aliases')->where($key)->first();
                if($alias && (int)$alias->lesson_group_id!==(int)$id)throw ValidationException::withMessages(['wizard'=>'Co-teaching bronles is al aan een andere groep gekoppeld.']);
                if(!$alias)DB::table('lesson_group_source_aliases')->insert($key+['lesson_group_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);
            }
            $existingMembers=DB::table('lesson_group_members')->where('school_id',$school->id)->where('lesson_group_id',$id)->pluck('student_subject_assignment_id')->flip();
            $new=[];
            foreach($g['identities'] as $identity){
                $aid=$assignments->get($identity)?->id;
                if (!$aid) throw ValidationException::withMessages(['wizard'=>'Groepslid ontbreekt na import.']);
                if (!$existingMembers->has($aid)) $new[]=['school_id'=>$school->id,'lesson_group_id'=>$id,'student_subject_assignment_id'=>$aid,'created_at'=>now(),'updated_at'=>now()];
            }
            foreach(array_chunk($new,200) as $chunk) DB::table('lesson_group_members')->insert($chunk);
        }
        AccessAudit::record('dko3.lessons.synchronized',$school,null,['school_year'=>$year,'lessons'=>count($sources),'groups'=>count($plan['groups']),'groups_review'=>$plan['counts']['lesson_groups_review']]);
    }
}
