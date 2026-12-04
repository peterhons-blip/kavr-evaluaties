<?php

namespace App\Support;

use App\Models\{School,User};
use Illuminate\Support\Facades\DB;

final class TeachingAccess
{
    /** A teacher role identifies teaching intent, but never grants pupils by itself.
     * Other roles (including a director who teaches) may also have real assignments.
     */
    public static function eligible(?User $user,School $school): bool
    {
        if (!$user || !$school->is_active ||
            !(SchoolAccess::allows($user,$school,'students.view') || SchoolAccess::allows($user,$school,'groups.view'))) return false;
        $role=DB::table('school_user')->where('school_id',$school->id)->where('user_id',$user->id)
            ->where('is_active',true)->whereNull('dko3_hidden_at')->value('role');
        if (in_array($role,['teacher','coordinator'],true)) return true;
        return TeachingDelegations::personalAssignments($school,$user)->exists()
            || TeachingDelegations::personalGroups($school,$user)->exists();
    }

    /** Preview is an administrative read-only operation, never a login or role switch. */
    public static function canPreview(?User $actor,School $school,bool $platform): bool
    {
        if (!$actor || !$actor->is_active || !$school->is_active) return false;
        if ($platform) return $actor->isPlatformAdmin();
        return SchoolAccess::allows($actor,$school,'users.manage')
            && SchoolAccess::allows($actor,$school,'students.manage')
            && (SchoolAccess::allows($actor,$school,'groups.manage') || SchoolAccess::allows($actor,$school,'school.settings'));
    }
}
