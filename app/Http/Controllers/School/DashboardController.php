<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Support\{SchoolAccess,SchoolDashboardSummary};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        // Middleware active.school has already verified the membership.
        $school = School::query()
            ->with('settings')
            ->withCount(['locations', 'roles'])
            ->findOrFail($request->session()->get('active_school_id'));

        $canViewUsers = SchoolAccess::allows($request->user(), $school, 'users.view')
            || SchoolAccess::allows($request->user(), $school, 'users.manage');
        $canViewStudents = SchoolAccess::allows($request->user(), $school, 'students.manage');
        // A teaching-only user starts in the personal workspace, not a school-wide pupil overview.
        if (!$canViewStudents && !$canViewUsers &&
            !SchoolAccess::allows($request->user(),$school,'school.settings') &&
            !SchoolAccess::allows($request->user(),$school,'roles.manage') &&
            \App\Support\TeachingAccess::eligible($request->user(),$school)) {
            return app(\App\Http\Controllers\MyTeachingController::class)->index($request);
        }
        $canManageEducation=$canViewStudents && (SchoolAccess::allows($request->user(),$school,'groups.manage') || SchoolAccess::allows($request->user(),$school,'school.settings'));
        $canViewCatalog=SchoolAccess::allows($request->user(),$school,'groups.view') || SchoolAccess::allows($request->user(),$school,'school.settings');
        $education=$canManageEducation?app(SchoolDashboardSummary::class)->education($school):null;
        $catalog=$canViewCatalog?[
            'subjects'=>DB::table('education_subjects')->where('school_id',$school->id)->where('is_active',true)->count(),
            'goals'=>DB::table('learning_goals as g')->join('core_competencies as c',fn($j)=>$j->on('c.id','=','g.core_competency_id')->on('c.school_id','=','g.school_id'))->where('g.school_id',$school->id)->where('g.is_active',true)->where('c.is_active',true)->count(),
        ]:null;
        $activeMembers=$canViewUsers?$school->users()->where('users.is_active',true)->wherePivot('is_active',true)->wherePivotNull('dko3_hidden_at')->count():null;
        // Tellingsquery los van de Eloquent pivot. Dit vermijdt ambiguiteit
        // bij joins en houdt de schoolgrens expliciet.
        $school->users_count = $canViewUsers ? DB::table('school_user')
            ->where('school_id', $school->id)
            ->whereNull('dko3_hidden_at')
            ->count() : null;

        $school->students_count = $canViewStudents
            ? $school->students()->where('is_active', true)->count()
            : null;

        $canManageStudents = SchoolAccess::allows($request->user(), $school, 'students.manage');

        $canManageSettings = SchoolAccess::allows($request->user(), $school, 'school.settings');
        $canManageRoles = SchoolAccess::allows($request->user(), $school, 'roles.manage');

        // Gevoelige gebruikers-/auditinformatie alleen ophalen voor beheerders.
        $recentMembers = $canViewUsers
            ? $school->users()
                ->whereNull('school_user.dko3_hidden_at')
                ->orderBy('school_user.created_at', 'desc')
                ->limit(4)
                ->get(['users.id', 'users.name', 'users.first_name', 'users.last_name', 'users.email'])
            : collect();

        $recentEvents = $canManageRoles
            ? DB::table('access_audit_events')
                ->where('school_id', $school->id)
                ->orderByDesc('created_at')
                ->limit(5)
                ->get(['action', 'created_at'])
            : collect();

        return response()->view('dashboard', compact(
            'school', 'canViewUsers', 'canViewStudents', 'canManageStudents', 'canManageSettings', 'canManageRoles', 'recentMembers', 'recentEvents', 'canManageEducation','canViewCatalog','education','catalog','activeMembers'
        ))->header('Cache-Control','private, no-store');
    }
}
