<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Support\{TeachingAccess,SchoolAccess};
use Illuminate\Http\Request;

class TeachingPreviewSelectorController extends Controller
{
    public function __invoke(Request $request)
    {
        $platform=$request->routeIs('platform.*');
        $preview=$request->routeIs('*.teaching.choose');
        $allowed=fn($actor,$school)=>$preview?TeachingAccess::canPreview($actor,$school,$platform):($platform?($actor->is_active && $actor->isPlatformAdmin()): (SchoolAccess::allows($actor,$school,'users.view') && SchoolAccess::allows($actor,$school,'students.manage') && (SchoolAccess::allows($actor,$school,'groups.manage') || SchoolAccess::allows($actor,$school,'school.settings'))));
        $actor=$request->user();
        abort_unless($actor?->is_active,403);
        if ($platform) {
            abort_unless($actor->isPlatformAdmin(),403);
            $schools=School::where('is_active',true)->orderBy('name')->get();
        } else {
            // School administration never silently switches the active tenant.
            $current=School::findOrFail($request->session()->get('active_school_id'));
            abort_unless($allowed($actor,$current),403);
            $schools=collect([$current]);
        }

        $filters=$request->validate([
            'school_id'=>['nullable','integer','min:1'],
            'teacher_id'=>['nullable','integer','min:1'],
        ]);
        $school=isset($filters['school_id'])
            ? ($schools->firstWhere('id',(int)$filters['school_id'])??abort(404))
            : ($schools->count()===1?$schools->first():null);
        $teachers=collect();
        if ($school) {
            abort_unless($allowed($actor,$school),403);
            if (isset($filters['teacher_id'])) {
                $person=$school->users()->where('users.id',$filters['teacher_id'])->firstOrFail();
                if ($preview) abort_unless(TeachingAccess::eligible($person,$school),403);
                return redirect()->route(($platform?'platform':'school').($preview?'.teaching.preview':'.staff-teaching.show'),
                    ['user'=>$person->id]+($platform?['school_id'=>$school->id]:[]));
            }
            // Load only on this dedicated page; no directory query on other pages.
            $teachers=$school->users()
                ->when($preview,fn($q)=>$q->where('users.is_active',true)->where('school_user.is_active',true)->whereNull('school_user.dko3_hidden_at'))
                ->orderBy('last_name')->orderBy('first_name')->orderBy('users.id')->get();
            if ($preview) $teachers=$teachers->filter(fn($person)=>TeachingAccess::eligible($person,$school))->values();
        } elseif (isset($filters['teacher_id'])) {
            abort(422,'Kies eerst een academie.');
        }

        if ($preview && $request->expectsJson()) {
            $roles=$school?$school->roles()->pluck('name','slug'):collect();
            return response()->json([
                'schools'=>$schools->map(fn($choice)=>['id'=>$choice->id,'name'=>$choice->name])->values(),
                'school_id'=>$school?->id,
                'teachers'=>$teachers->map(fn($person)=>[
                    'id'=>$person->id,
                    'name'=>trim($person->last_name.', '.$person->first_name,', ') ?: $person->name,
                    'role'=>$roles->get($person->pivot->role,$person->pivot->role),
                    'url'=>route($platform?'platform.teaching.preview':'school.teaching.preview',
                        ['user'=>$person->id]+($platform?['school_id'=>$school->id]:[])),
                ])->values(),
            ])->header('Cache-Control','private, no-store');
        }

        $layout=$platform?'layouts.platform':'layouts.school';
        $chooseRoute=($platform?'platform':'school').($preview?'.teaching.choose':'.staff-teaching.index');
        $back=$platform?route('platform.users.index',$school?['school_id'=>$school->id]:[]):route('school.members.index');
        // On the school layout the current school must always be present.
        return response()->view('school.teaching-preview-selector',compact('platform','schools','school','teachers','layout','chooseRoute','back','preview'))
            ->header('Cache-Control','private, no-store');
    }
}
