<?php

namespace App\Http\Controllers;

use App\Models\{School,User};
use App\Support\{AccessAudit,SchoolAccess};
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StaffArchiveController extends Controller
{
    private function change(Request $request,User $user,bool $restore): RedirectResponse
    {
        $platform=$request->routeIs('platform.users.*');
        $data=$request->validate(['confirm'=>['required','accepted'],'school_id'=>[$platform?'required':'nullable','integer']]);
        $school=School::findOrFail($platform?$data['school_id']:$request->session()->get('active_school_id'));
        if($platform)abort_unless($request->user()->is_active && $request->user()->isPlatformAdmin(),403);
        else abort_unless(SchoolAccess::allows($request->user(),$school,'users.manage'),403);
        abort_unless($school->is_active,403);
        DB::transaction(function()use($request,$school,$user,$restore,$platform){
            $locked=School::whereKey($school->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->is_active,403);
            if(!$platform)abort_unless(SchoolAccess::allows($request->user(),$locked,'users.manage'),403);
            $member=DB::table('school_user')->where('school_id',$school->id)->where('user_id',$user->id)->lockForUpdate()->first();
            abort_unless($member,404);
            $person=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if($person->is($request->user()) || $person->isPlatformAdmin())throw ValidationException::withMessages(['user'=>'Je eigen account en platformbeheerders kunnen niet via deze functie verwijderd of hersteld worden.']);
            if($restore){
                abort_unless($member->dko3_hidden_at!==null,409);
                DB::table('school_user')->where('id',$member->id)->update(['is_active'=>true,'dko3_hidden_at'=>null,'staff_manually_archived_at'=>null,'updated_at'=>now()]);
            }else{
                abort_if($member->dko3_hidden_at!==null,409);
                DB::table('school_user')->where('id',$member->id)->update(['is_active'=>false,'dko3_hidden_at'=>now(),'staff_manually_archived_at'=>now(),'updated_at'=>now()]);
            }
            AccessAudit::record($restore?'school.member.restored':'school.member.archived',$school,$person);
        });
        return redirect()->route($platform?'platform.users.index':'school.members.index',$platform?['school_id'=>$school->id]:[])
            ->with('success',$restore?'Personeelslid hersteld in deze academie.':'Personeelslid verwijderd uit de huidige personeelslijst. De historiek blijft bewaard.');
    }

    public function archive(Request $request,User $user): RedirectResponse {return $this->change($request,$user,false);}
    public function restore(Request $request,User $user): RedirectResponse {return $this->change($request,$user,true);}
}
