<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Support\TeachingAccess;
use Illuminate\Http\Request;

class TeachingPreviewSelectorController extends Controller
{
    public function __invoke(Request $request)
    {
        $platform=$request->routeIs('platform.teaching.choose');
        $actor=$request->user();
        abort_unless($actor?->is_active,403);
        if ($platform) {
            abort_unless($actor->isPlatformAdmin(),403);
            $schools=School::where('is_active',true)->orderBy('name')->get();
        } else {
            // School administration never silently switches the active tenant.
            $current=School::findOrFail($request->session()->get('active_school_id'));
            abort_unless(TeachingAccess::canPreview($actor,$current,false),403);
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
            abort_unless(TeachingAccess::canPreview($actor,$school,$platform),403);
            if (isset($filters['teacher_id'])) {
                $person=$school->users()->where('users.id',$filters['teacher_id'])->firstOrFail();
                abort_unless(TeachingAccess::eligible($person,$school),403);
                return redirect()->route($platform?'platform.teaching.preview':'school.teaching.preview',
                    ['user'=>$person->id]+($platform?['school_id'=>$school->id]:[]));
            }
            // Load only on this dedicated page; no directory query on other pages.
            $teachers=$school->users()->where('users.is_active',true)
                ->wherePivot('is_active',true)->wherePivotNull('dko3_hidden_at')
                ->orderBy('last_name')->orderBy('first_name')->orderBy('users.id')->get()
                ->filter(fn($person)=>TeachingAccess::eligible($person,$school))->values();
        } elseif (isset($filters['teacher_id'])) {
            abort(422,'Kies eerst een academie.');
        }

        $layout=$platform?'layouts.platform':'layouts.school';
        $chooseRoute=$platform?'platform.teaching.choose':'school.teaching.choose';
        $back=$platform?route('platform.users.index',$school?['school_id'=>$school->id]:[]):route('school.members.index');
        // On the school layout the current school must always be present.
        return response()->view('school.teaching-preview-selector',compact('platform','schools','school','teachers','layout','chooseRoute','back'))
            ->header('Cache-Control','private, no-store');
    }
}
