<?php

namespace App\Support;

use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SchoolAccess
{
    public static function allows(?User $user, School|int $school, string $permission): bool
    {
        if (! $user || ! $user->is_active || ! array_key_exists($permission, SchoolRoleCatalog::PERMISSIONS)) {
            return false;
        }

        $schoolId = $school instanceof School ? $school->id : $school;

        // Cache only within this HTTP GET request. Never share across users,
        // schools, requests or write operations. Keep write checks fresh.
        $request = app()->bound('request') ? app('request') : null;
        $cacheable = $request && $request->isMethod('GET') && $request->route() !== null;
        $key = 'artelynx.school_access.'.(int)$user->id.'.'.(int)$schoolId;
        if ($cacheable && $request->attributes->has($key)) {
            $access = $request->attributes->get($key);
            return $access !== null && (array_key_exists($permission,$access['overrides'])
                ? $access['overrides'][$permission] : in_array($permission,$access['permissions'],true));
        }

        // Platformbeheer is een afzonderlijke bevoegdheid, geen inzagerecht
        // in vertrouwelijke evaluatiegegevens.
        $pivot = DB::table('school_user')
            ->join('schools', 'schools.id', '=', 'school_user.school_id')
            ->where('school_user.user_id', $user->id)
            ->where('school_user.school_id', $schoolId)
            ->where('school_user.is_active', true)
            ->whereNull('school_user.dko3_hidden_at')
            ->where('schools.is_active', true)
            ->select('school_user.role')
            ->first();

        if (! $pivot) {
            if ($cacheable) $request->attributes->set($key,null);
            return false;
        }

        $role = DB::table('school_roles')
            ->where('school_id', $schoolId)
            ->where('slug', $pivot->role)
            ->first();

        if (! $role) {
            if ($cacheable) $request->attributes->set($key,null);
            return false;
        }

        if ($cacheable) {
            $overrides = DB::table('school_user_permissions')->where('school_id',$schoolId)
                ->where('user_id',$user->id)->pluck('allowed','permission')
                ->map(fn ($value)=>(bool)$value)->all();
            $permissions = json_decode($role->permissions,true) ?: [];
            $request->attributes->set($key,compact('overrides','permissions'));
            return array_key_exists($permission,$overrides)
                ? $overrides[$permission] : in_array($permission,$permissions,true);
        }

        // Individuele afwijkingen krijgen voorrang op het rollenprofiel,
        // maar alleen binnen een actieve koppeling met de gevraagde school.
        $override = DB::table('school_user_permissions')
            ->where('school_id', $schoolId)
            ->where('user_id', $user->id)
            ->where('permission', $permission)
            ->first();

        if ($override !== null) {
            return (bool) $override->allowed;
        }

        return in_array($permission, json_decode($role->permissions, true) ?: [], true);
    }
}
