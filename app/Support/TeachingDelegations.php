<?php

namespace App\Support;

use App\Models\{School,User};
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class TeachingDelegations
{
    /** Dates are inclusive; no scheduled task is required to expire access. */
    public static function today(): string
    {
        return now(config('app.timezone'))->toDateString();
    }

    public static function canManage(?User $actor,School $school,bool $platform): bool
    {
        if (!$actor?->is_active || !$school->is_active) return false;
        if ($platform) return $actor->isPlatformAdmin();
        return SchoolAccess::allows($actor,$school,'users.manage')
            && SchoolAccess::allows($actor,$school,'students.manage')
            && (SchoolAccess::allows($actor,$school,'groups.manage') || SchoolAccess::allows($actor,$school,'school.settings'));
    }

    /** Active source groups, independently of whether a roster is already filled. */
    public static function groups(School $school): Builder
    {
        return DB::table('lesson_groups as lg')
            ->join('education_subjects as v',fn($j)=>$j->on('v.id','=','lg.education_subject_id')->on('v.school_id','=','lg.school_id'))
            ->join('education_domains as d',fn($j)=>$j->on('d.id','=','v.education_domain_id')->on('d.school_id','=','lg.school_id'))
            ->join('school_locations as l',fn($j)=>$j->on('l.id','=','lg.school_location_id')->on('l.school_id','=','lg.school_id'))
            ->join('school_user as owner',fn($j)=>$j->on('owner.user_id','=','lg.teacher_user_id')->on('owner.school_id','=','lg.school_id'))
            ->join('users as original','original.id','=','owner.user_id')
            ->where('lg.school_id',$school->id)->whereNull('lg.archived_at')
            ->where('v.is_active',true)->where('v.evaluation_type','kcj')->where('d.is_active',true)->where('l.is_active',true)
            ->where('owner.is_active',true)->whereNull('owner.dko3_hidden_at')->where('original.is_active',true);
    }

    public static function grants(School $school,User $person): Builder
    {
        $today=self::today();
        return DB::table('teaching_delegations as td')->where('td.school_id',$school->id)
            ->where('td.delegate_user_id',$person->id)->whereNull('td.revoked_at')
            ->where('td.starts_on','<=',$today)->where('td.ends_on','>=',$today)
            ->whereIn('td.kind',['replacement','co_teaching']);
    }

    private static function individualGrants(School $school,User $person): Builder
    {
        return self::grants($school,$person)->whereNotNull('td.assignment_id')->whereNull('td.group_id')
            ->whereColumn('td.original_user_id','a.teacher_user_id')->whereColumn('td.school_year','y.school_year')
            ->whereColumn('td.assignment_id','a.id');
    }

    private static function groupGrants(School $school,User $person): Builder
    {
        return self::grants($school,$person)->whereNotNull('td.group_id')->whereNull('td.assignment_id')
            ->whereColumn('td.original_user_id','lg.teacher_user_id')->whereColumn('td.school_year','lg.school_year')
            ->whereColumn('td.group_id','lg.id');
    }

    public static function personalGroups(School $school,User $person): Builder
    {
        $query=self::groups($school);
        if (!SchoolAccess::allows($person,$school,'groups.view')) return $query->whereRaw('1 = 0');
        if (!SchoolAccess::allows($person,$school,'students.view')) return $query->where('lg.teacher_user_id',$person->id);
        return $query->where(fn($q)=>$q->where('lg.teacher_user_id',$person->id)
            ->orWhereIn('lg.id',TeachingAssignments::memberships($school)->where('a.teacher_user_id',$person->id)->select('lg.id'))
            ->orWhereExists(self::groupGrants($school,$person)->selectRaw('1')));
    }

    public static function personalAssignments(School $school,User $person): Builder
    {
        $query=TeachingAssignments::active(TeachingAssignments::base($school));
        if (!SchoolAccess::allows($person,$school,'students.view')) return $query->whereRaw('1 = 0');
        $canGroups=SchoolAccess::allows($person,$school,'groups.view');
        return $query->where(function($q)use($school,$person,$canGroups){
            $q->where('a.teacher_user_id',$person->id)
                ->orWhere(fn($i)=>$i->where('v.evaluation_type','icj')->whereExists(self::individualGrants($school,$person)->selectRaw('1')));
            if ($canGroups) {
                // Use canonical matching membership, not simply the pupil ID or subject.
                // The subquery uses separate aliases for its outer correlation.
                $ids=TeachingAssignments::memberships($school)
                    ->whereExists(self::groupGrants($school,$person)->selectRaw('1'))->select('a.id');
                $q->orWhereIn('a.id',$ids);
            }
        });
    }

    public static function personalMemberships(School $school,User $person): Builder
    {
        $query=TeachingAssignments::memberships($school);
        if (!SchoolAccess::allows($person,$school,'students.view') || !SchoolAccess::allows($person,$school,'groups.view'))
            return $query->whereRaw('1 = 0');
        return $query->where(fn($q)=>$q->where('a.teacher_user_id',$person->id)
            ->orWhereExists(self::groupGrants($school,$person)->selectRaw('1')));
    }

    /** A terminated assignment must not silently regain a grant on restoration. */
    public static function revokeSource(School $school,string $column,int $id,string $reason): void
    {
        abort_unless(in_array($column,['assignment_id','group_id'],true),500);
        $query=DB::table('teaching_delegations')->where('school_id',$school->id)->where($column,$id)->whereNull('revoked_at')->where('ends_on','>=',self::today());
        foreach ((clone $query)->get(['id','delegate_user_id']) as $row)
            AccessAudit::record('teaching.delegation.revoked',$school,$row->delegate_user_id,['delegation_id'=>$row->id,'reason'=>$reason]);
        $query->update(['revoked_at'=>now(),'revoked_by'=>auth()->id(),'revoke_reason'=>$reason,'updated_at'=>now()]);
    }
}
