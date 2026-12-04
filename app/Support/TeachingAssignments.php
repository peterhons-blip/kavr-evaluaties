<?php

namespace App\Support;

use App\Models\School;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Canonical live assignment and matching group membership queries. */
final class TeachingAssignments
{
    public static function base(School $school): Builder
    {
        return DB::table('student_subject_assignments as a')
            ->join('student_subject_enrollments as e',fn ($j)=>$j->on('e.id','=','a.student_subject_enrollment_id')->on('e.school_id','=','a.school_id'))
            ->join('student_school_years as y',fn ($j)=>$j->on('y.id','=','e.student_school_year_id')->on('y.school_id','=','a.school_id'))
            ->join('students as s',fn ($j)=>$j->on('s.id','=','y.student_id')->on('s.school_id','=','a.school_id'))
            ->join('education_subjects as v',fn ($j)=>$j->on('v.id','=','e.education_subject_id')->on('v.school_id','=','a.school_id'))
            ->join('education_domains as d',fn ($j)=>$j->on('d.id','=','v.education_domain_id')->on('d.school_id','=','a.school_id'))
            ->leftJoin('school_locations as l',fn ($j)=>$j->on('l.id','=','a.school_location_id')->on('l.school_id','=','a.school_id'))
            ->leftJoin('school_user as m',fn ($j)=>$j->on('m.user_id','=','a.teacher_user_id')->on('m.school_id','=','a.school_id'))
            ->leftJoin('users as t','t.id','=','m.user_id')
            ->where('a.school_id',$school->id);
    }

    public static function active(Builder $q): Builder
    {
        return $q->whereNull('a.ended_at')->whereNull('s.deleted_at')->where('s.is_active',true)->where('y.status','enrolled')
            ->where('e.is_active',true)->where('v.is_active',true)->where('d.is_active',true)
            ->where('l.is_active',true)->where('m.is_active',true)->whereNull('m.dko3_hidden_at')->where('t.is_active',true);
    }

    /** A membership only counts when every part of the actual lesson matches. */
    public static function memberships(School $school): Builder
    {
        return self::active(self::base($school))
            ->join('lesson_group_members as gm',fn($j)=>$j->on('gm.student_subject_assignment_id','=','a.id')->on('gm.school_id','=','a.school_id'))
            ->join('lesson_groups as lg',fn($j)=>$j->on('lg.id','=','gm.lesson_group_id')->on('lg.school_id','=','a.school_id'))
            ->whereNull('gm.ended_at')->whereNull('lg.archived_at')->where('v.evaluation_type','kcj')
            ->whereColumn('lg.school_year','y.school_year')
            ->whereColumn('lg.education_subject_id','v.id')
            ->whereColumn('lg.teacher_user_id','a.teacher_user_id')
            ->whereColumn('lg.school_location_id','a.school_location_id');
    }

    public static function groupStatus(School $school,Builder $query,string $status): Builder
    {
        $ids=self::memberships($school)->select('a.id');
        if ($status==='grouped') return self::active($query)->where('v.evaluation_type','kcj')->whereIn('a.id',$ids);
        if ($status==='ungrouped') return self::active($query)->where('v.evaluation_type','kcj')->whereNotIn('a.id',$ids);
        return $query;
    }
}
