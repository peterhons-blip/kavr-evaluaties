<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\{School,User,Student,SchoolLocation};
use App\Services\ArtelynxOperationsStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request,ArtelynxOperationsStatus $ops)
    {
        abort_unless($request->user()?->is_active && $request->user()->isPlatformAdmin(),403);
        $activeSchools=School::where('is_active',true)->select('id');
        $stats=[
            'schools_total'=>School::count(),
            'schools_active'=>School::where('is_active',true)->count(),
            'users_total'=>User::count(),
            'users_active'=>User::where('is_active',true)->count(),
            'students_active'=>Student::where('is_active',true)->whereIn('school_id',clone $activeSchools)->count(),
            'locations_total'=>SchoolLocation::whereIn('school_id',clone $activeSchools)->where('is_active',true)->count(),
        ];
        // Registrations are not unique people across multiple academies.
        $logins=DB::table('login_events')->where('event','login_success')->where('created_at','>=',now()->subDays(7));
        $stats['logins_7d']=(clone $logins)->count();
        $stats['users_7d']=(clone $logins)->distinct()->count('user_id');
        $recentSchools=School::query()->withCount([
            'students as active_students_count'=>fn($q)=>$q->where('students.is_active',true),
            'locations as active_locations_count'=>fn($q)=>$q->where('school_locations.is_active',true),
            'users as active_members_count'=>fn($q)=>$q->where('users.is_active',true)->where('school_user.is_active',true)->whereNull('school_user.dko3_hidden_at'),
        ])->orderByDesc('is_active')->orderBy('name')->limit(8)->get();
        // Bounded to the academies shown on the dashboard, each with its own latest school year.
        $educationBySchool=$recentSchools->filter(fn($school)=>$school->is_active)
            ->mapWithKeys(fn($school)=>[$school->id=>app(\App\Support\SchoolDashboardSummary::class)->education($school)]);
        $recentEvents=DB::table('access_audit_events as a')->leftJoin('schools as s','s.id','=','a.school_id')
            ->orderByDesc('a.created_at')->orderByDesc('a.id')->limit(6)->get(['a.action','a.created_at','s.name as school_name']);
        $health=$ops->health();
        $backup=$ops->backup();
        $tasks=$ops->scheduledTasks();
        $healthFresh=$health && $health['age']<=900;
        $backupFresh=$backup && $backup['age']<=max(1,(int)config('artelynx_operations.backup_max_age_hours',26))*3600;
        $tasksFresh=$tasks && $tasks['age']<=900;
        return response()->view('platform.dashboard',compact('stats','recentSchools','educationBySchool','recentEvents','health','backup','tasks','healthFresh','backupFresh','tasksFresh'))
            ->header('Cache-Control','private, no-store');
    }
}
