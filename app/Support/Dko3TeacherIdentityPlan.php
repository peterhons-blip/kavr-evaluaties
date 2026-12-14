<?php

namespace App\Support;

use App\Models\{School,User};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Dko3TeacherIdentityPlan
{
    private static function fail(array $row,string $message): never
    {
        throw ValidationException::withMessages(['file'=>'Rij '.$row['line'].' ('.$row['first_name'].' '.$row['last_name'].'): '.$message]);
    }

    private static function nameKey(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u',' ',$value)));
    }

    private static function matchesName(User $user,array $row): bool
    {
        return self::nameKey((string)$user->first_name)===self::nameKey($row['first_name'])
            && self::nameKey((string)$user->last_name)===self::nameKey($row['last_name']);
    }

    public static function preferredDomain(School $school,?string $configured=null): ?string
    {
        $code=preg_replace('/[^a-z0-9]/','',strtolower($school->code??''));
        if($code==='kavr')return 'ka-vr.be';
        return $configured ? strtolower($configured) : null;
    }

    public static function build(School $school,array $rows,?string $domain,string $mode): array
    {
        $members=DB::table('school_user')->where('school_id',$school->id)->get()->keyBy('user_id');
        $schoolUsers=User::whereIn('id',$members->keys())->get()->keyBy('id');
        $used=[];$plan=[];
        foreach($rows as $row){
            $number=$row['staff_number'];
            $numberMember=$number!==null?$members->first(fn($member)=>$member->dko3_staff_number===$number):null;
            $byNumber=$numberMember?$schoolUsers->get($numberMember->user_id):null;
            $actual=User::whereIn(DB::raw('LOWER(email)'),$domain?$row['source_emails']:[$row['email']])->get();
            $candidate=null;$reason='Nieuw account';$nameOnly=false;
            if($byNumber){
                if($actual->contains(fn($u)=>(int)$u->id!==(int)$byNumber->id))self::fail($row,'Stamboeknummer en e-mailadressen verwijzen naar verschillende accounts. Controleer de bestaande personeelsleden.');
                $candidate=$byNumber;$reason='Stamboeknummer';
            }elseif($actual->count()>1){
                self::fail($row,'De bronadressen horen bij meerdere bestaande accounts. Los dit eerst op in personeelsbeheer.');
            }elseif($actual->count()===1){
                $candidate=$actual->first();$reason='Bestaand bronadres';
                if($domain && !self::matchesName($candidate,$row))self::fail($row,'Het bestaande account op een bronadres heeft een andere naam. Controleer de identiteit eerst.');
            }elseif($domain){
                $same=$schoolUsers->filter(fn($user)=>self::matchesName($user,$row));
                if($same->count()>1)self::fail($row,'Meerdere personeelsleden met dezelfde naam. Controleer de identiteit eerst.');
                if($same->count()===1){$candidate=$same->first();$reason='Zelfde naam in deze academie; bevestiging vereist';$nameOnly=true;}
            }
            $member=$candidate?$members->get($candidate->id):null;
            if($number!==null && $member?->dko3_staff_number!==null && $number!==$member->dko3_staff_number)
                self::fail($row,'Het bestaande account heeft een ander stamboeknummer.');
            if($candidate && isset($used[$candidate->id]))self::fail($row,'Twee exportregels verwijzen naar hetzelfde account.');
            if($candidate)$used[$candidate->id]=true;
            $old=$candidate?mb_strtolower($candidate->email):null;
            $options=$row['email_options'];
            // A previously confirmed school address can be retained if absent in this export.
            $missingSchoolAddress=$domain && !collect($row['source_emails'])->contains(fn($email)=>str_ends_with($email,'@'.$domain));
            $existingSchoolAddress=$missingSchoolAddress && $old && str_ends_with($old,'@'.$domain);
            if($existingSchoolAddress && !in_array($old,$options,true))$options[]=$old;
            $otherSchools=$candidate?$candidate->schools()->where('schools.id','!=',$school->id)->count():0;
            $blockedChanges=$candidate && ($otherSchools>0 || $candidate->is_platform_admin);
            $unavailable=[];
            foreach($options as $option){
                $owner=User::whereRaw('LOWER(email) = ?',[$option])->first();
                if(($owner && (int)$owner->id!==(int)($candidate?->id??0)) || ($blockedChanges && $option!==$old))$unavailable[]=$option;
            }
            $options=array_values(array_diff($options,$unavailable));
            if(!$options)self::fail($row,'Geen veilig beschikbaar e-mailadres. Een bestaand account of andere schoolkoppeling verhindert de wijziging; controleer dit handmatig.');
            $default=$existingSchoolAddress?$old:$row['email'];
            if(!in_array($default,$options,true))$default='';
            // If several school addresses lack a clear match, the administrator must choose.
            $review=$row['email_review'] || $nameOnly || ($candidate && $default!==$old) || count($unavailable)>0 || $default==='';
            $plan[]=$row+['account_id'=>$candidate?->id,'old_email'=>$old,'account_reason'=>$reason,'review_required'=>(bool)$review,
                'available_emails'=>$options,'unavailable_emails'=>$unavailable,'default_email'=>$default,'other_schools'=>$otherSchools];
        }
        // DKO3 staff includes administration, teaching, coordination and school leadership.
        // Previously imported memberships remain in scope even after a manual role change.
        // Protect platform administrators and manually added non-staff accounts (e.g. jury/viewer).
        $current=DB::table('school_user as su')->join('users as u','u.id','=','su.user_id')
            ->where('su.school_id',$school->id)->where('u.is_platform_admin',false)
            ->where(fn($q)=>$q->whereIn('su.role',['teacher','administration','coordinator','director'])->orWhere('su.dko3_managed',true))
            ->whereNull('su.dko3_hidden_at')->orderBy('su.user_id')->get(['su.user_id','u.email','u.first_name','u.last_name','su.role','su.dko3_managed']);
        $missing=$mode==='full'?$current->reject(fn($user)=>isset($used[$user->user_id]))->values():collect();
        $stats=['total'=>count($plan),'new'=>count($plan)-count($used),'existing'=>count($used),'deactivate'=>$missing->count(),
            'review'=>count(array_filter($plan,fn($row)=>$row['review_required']))];
        $hash=hash('sha256',json_encode([$plan,$missing->all()],JSON_THROW_ON_ERROR));
        return compact('plan','missing','stats','hash');
    }

    public static function select(array $plan,array $choices,array $reviewed): array
    {
        $seen=[];$result=[];
        foreach($plan as $i=>$row){
            $chosen=$choices[$i]??$row['default_email'];
            if(!is_string($chosen) || !in_array($chosen,$row['available_emails'],true))self::fail($row,'Kies een geldig beschikbaar e-mailadres.');
            if(($row['review_required'] || $chosen!==$row['default_email']) && !in_array($reviewed[$i]??null,[1,'1'],true))self::fail($row,'Bevestig het gekozen adres en de accountkoppeling expliciet.');
            if(isset($seen[$chosen]))self::fail($row,'Het gekozen e-mailadres komt meermaals voor in de import.');
            $seen[$chosen]=true;
            $result[]=array_replace($row,['email'=>$chosen]);
        }
        return $result;
    }
}
