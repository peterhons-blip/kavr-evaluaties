<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\User;
use App\Support\AccessAudit;
use App\Support\Dko3TeacherSpreadsheet;
use App\Support\Dko3TeacherIdentityPlan;
use App\Support\SchoolRoleCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class Dko3TeacherImportController extends Controller
{
    public function create(): View
    {
        $schools = School::orderByDesc('is_active')->orderBy('name')->get();
        return view('platform.users.import', compact('schools'));
    }

    public function preview(Request $request): \Illuminate\Http\Response|RedirectResponse
    {
        $data = $request->validate([
            'school_id' => ['required','integer','exists:schools,id'],
            'mode' => ['required', \Illuminate\Validation\Rule::in(['update_only', 'full'])],
            'file' => ['required','file','max:5120','mimes:xlsx,csv,txt'],
            'preferred_domain'=>['nullable','string','max:253','regex:/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/iD'],
        ]);
        $school = School::findOrFail($data['school_id']);
        abort_unless($school->is_active,403);
        $domain=Dko3TeacherIdentityPlan::preferredDomain($school,$data['preferred_domain']??null);
        $mode = $data['mode'];
        $file = $data['file'];
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, ['xlsx','csv'], true)) {
            throw ValidationException::withMessages(['file' => 'Upload een Excelbestand (.xlsx) of CSV-bestand (.csv).']);
        }

        $parsed = Dko3TeacherSpreadsheet::read($file->getRealPath(), $extension,$domain);
        if ($parsed['total_errors'] || count($parsed['rows']) === 0) {
            return back()->withInput()->withErrors([
                'file' => 'De import bevat '.$parsed['total_errors'].' fouten. Er is niets gewijzigd.',
            ])->with('import_errors', $parsed['errors']);
        }

        $rows=[];
        foreach($parsed['rows'] as $i=>$row)$rows[]=$row+$parsed['details'][$i];
        try {$preview=Dko3TeacherIdentityPlan::build($school,$rows,$domain,$mode);}
        catch(ValidationException $e){return back()->withInput()->withErrors($e->errors());}
        // Opruimen van achtergelaten persoonlijke gegevens uit oudere previews.
        $disk = Storage::disk('local');
        foreach ($disk->files('dko3-imports') as $stale) {
            if ($disk->lastModified($stale) < now()->subDay()->timestamp) {
                $disk->delete($stale);
            }
        }
        $previousToken = (string) $request->session()->get('dko3_import_token', '');
        if (preg_match('/^[A-Za-z0-9]{48}$/', $previousToken)) {
            $disk->delete('dko3-imports/'.$previousToken.'.json');
        }

        // Bestanden staan tijdelijk buiten public; nooit pushen naar Git.
        $token = Str::random(48);
        $path = 'dko3-imports/'.$token.'.json';
        Storage::disk('local')->put($path, Crypt::encryptString(json_encode([
            'school_id' => $school->id,
            'actor_id'=>$request->user()->id,
            'mode' => $mode,
            'domain'=>$domain,
            'created_at' => now()->timestamp,
            'rows' => $rows,
            'hash'=>$preview['hash'],
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)));

        $request->session()->put('dko3_import_token', $token);
        return $this->renderPreview($school,$preview,$token,$mode,$domain);
    }

    private function snapshot(Request $request,string $token): array
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{48}$/D',$token) && hash_equals((string)$request->session()->get('dko3_import_token',''),$token),419);
        $disk=Storage::disk('local');$path='dko3-imports/'.$token.'.json';
        abort_unless($disk->exists($path),419);
        try {$snapshot=json_decode(Crypt::decryptString($disk->get($path)),true,512,JSON_THROW_ON_ERROR);}
        catch(\Throwable $e){abort(419,'Importvoorbeeld niet meer geldig. Upload het bestand opnieuw.');}
        if(now()->timestamp-($snapshot['created_at']??0)>3600){$disk->delete($path);abort(419,'Importvoorbeeld verlopen. Upload het bestand opnieuw.');}
        abort_unless((int)($snapshot['actor_id']??0)===(int)$request->user()->id,419);
        return $snapshot;
    }

    private function renderPreview(School $school,array $preview,string $token,string $mode,?string $domain): \Illuminate\Http\Response
    {
        $rows=$preview['plan'];$stats=$preview['stats'];$missing=$preview['missing'];
        return response()->view('platform.users.import-preview',compact('school','stats','rows','missing','token','mode','domain'))->header('Cache-Control','private, no-store');
    }

    public function review(Request $request): \Illuminate\Http\Response|RedirectResponse
    {
        $token=(string)$request->session()->get('dko3_import_token','');
        $snapshot=$this->snapshot($request,$token);
        $school=School::findOrFail($snapshot['school_id']);abort_unless($school->is_active,403);
        try{$preview=Dko3TeacherIdentityPlan::build($school,$snapshot['rows'],$snapshot['domain'],$snapshot['mode']);}
        catch(ValidationException $e){return redirect()->route('platform.users.import')->withErrors($e->errors());}
        if(!hash_equals($snapshot['hash'],$preview['hash']))return redirect()->route('platform.users.import')->withErrors(['file'=>'De accountgegevens zijn veranderd sinds de preview. Upload het bestand opnieuw.']);
        return $this->renderPreview($school,$preview,$token,$snapshot['mode'],$snapshot['domain']);
    }

    public function commit(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required','string','size:48'],
            'confirm' => ['required','accepted'],
            'email_choices'=>['sometimes','array','max:20000'],'email_choices.*'=>['nullable','string','max:255'],
            'reviewed'=>['sometimes','array','max:20000'],'reviewed.*'=>['in:1'],
        ]);
        $snapshot=$this->snapshot($request,$data['token']);
        $school=School::findOrFail($snapshot['school_id']);
        $mode=$snapshot['mode'];
        abort_unless(in_array($mode,['update_only','full'],true) && $snapshot['rows'],422);
        $disk=Storage::disk('local');$path='dko3-imports/'.$data['token'].'.json';
        try {
        $report = DB::transaction(function () use ($school, $snapshot, $data, $mode) {
            SchoolRoleCatalog::ensureFor($school);
            $locked=School::whereKey($school->id)->lockForUpdate()->firstOrFail();abort_unless($locked->is_active,403);
            $preview=Dko3TeacherIdentityPlan::build($locked,$snapshot['rows'],$snapshot['domain'],$mode);
            if(!hash_equals($snapshot['hash'],$preview['hash']))throw ValidationException::withMessages(['file'=>'De accountgegevens zijn gewijzigd. Upload het bestand opnieuw.']);
            $rows=Dko3TeacherIdentityPlan::select($preview['plan'],$data['email_choices']??[],$data['reviewed']??[]);

            $present = [];
            $created = 0;
            $updated = 0;
            $corrected=0;
            foreach ($rows as $item) {
                $email = mb_strtolower($item['email']);
                $user=$item['account_id']?User::whereKey($item['account_id'])->lockForUpdate()->firstOrFail():null;
                $owner=User::whereRaw('LOWER(email) = ?',[$email])->lockForUpdate()->first();
                if(($owner && (int)$owner->id!==(int)($user?->id??0)) || ($user && mb_strtolower($user->email)!==$item['old_email']))throw ValidationException::withMessages(['file'=>'Een e-mailadres is ondertussen in gebruik of gewijzigd. Upload opnieuw.']);
                if (! $user) {
                    $user = User::create([
                        'name' => trim($item['first_name'].' '.$item['last_name']),
                        'first_name' => $item['first_name'],
                        'last_name' => $item['last_name'],
                        'email' => $email,
                        'password' => Str::random(64),
                        'is_active' => true,
                        'must_change_password' => true,
                        'phone' => $item['phone'] ?: null,
                    ]);
                    $created++;
                } else {
                    // Behoud globale accountstatus en wachtwoord. Namen bijwerken.
                    $updates = [
                        'name' => trim($item['first_name'].' '.$item['last_name']),
                        'first_name' => $item['first_name'],
                        'last_name' => $item['last_name'],
                    ];
                    // Lege telefoongegevens uit DKO3 wissen een bestaande
                    // handmatige waarde niet.
                    if (! empty($item['phone'])) {
                        $updates['phone'] = $item['phone'];
                    }
                    if(mb_strtolower($user->email)!==$email){
                        if($user->is_platform_admin || $user->schools()->where('schools.id','!=',$school->id)->exists())
                            throw ValidationException::withMessages(['file'=>'Een globaal account met andere schoolkoppelingen of platformrechten kan hier niet van e-mailadres veranderen.']);
                        DB::table('password_reset_tokens')->whereIn('email',[$user->email,$email])->delete();
                        $user->email=$email;
                        $user->email_verified_at=null;
                        $user->setRememberToken(Str::random(60));
                        $corrected++;
                        AccessAudit::record('dko3.teacher.email_corrected',$school,$user,['user_id'=>$user->id]);
                    }
                    $user->fill($updates)->save();
                    $updated++;
                }

                $present[] = $user->id;

                // DKO3-administratie krijgt op een NIEUWE schoolkoppeling
                // de juiste rol. Bestaande rollen blijven altijd behouden.
                $dko3RoleNames = mb_strtolower((string) ($item['dko3_roles'] ?? ''));
                $newSchoolRole = preg_match('/\\badministrati(?:e|ef)\\b/u', $dko3RoleNames)
                    ? 'administration'
                    : 'teacher';

                $profile = [];
                if($item['staff_number']!==null)$profile['dko3_staff_number']=$item['staff_number'];
                foreach ([
                    'dko3_roles', 'dko3_active_assignments',
                    'dko3_subject_groups', 'dko3_locations', 'dko3_subjects',
                ] as $field) {
                    // CSV's zonder deze velden behouden bestaande DKO3-info.
                    if (! empty($item[$field])) {
                        $profile[$field] = $item[$field];
                    }
                }
                $membership = DB::table('school_user')
                    ->where('school_id', $school->id)->where('user_id', $user->id)->first();

                if ($membership) {
                    // Rol van directie of administratie nooit overschrijven.
                    DB::table('school_user')
                        ->where('id',$membership->id)
                        ->update([
                            'is_active' => true,
                            'dko3_hidden_at' => null,
                            'staff_manually_archived_at'=>null,
                            'dko3_managed' => true,
                            'dko3_synced_at' => now(),
                            'updated_at' => now(),
                        ] + $profile);
                } else {
                    DB::table('school_user')->insert([
                        'school_id' => $school->id,
                        'user_id' => $user->id,
                        'role' => $newSchoolRole,
                        'is_active' => true,
                        'dko3_hidden_at' => null,
                            'staff_manually_archived_at'=>null,
                        'dko3_managed' => true,
                        'dko3_synced_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ] + $profile);
                }
            }

            // Apply exactly the departures shown in the reviewed preview, never a separate role filter.
            $missingIds=$preview['missing']->pluck('user_id')->all();
            $deactivated=0;
            if($mode==='full' && $missingIds){
                $deactivated=DB::table('school_user')
                    ->where('school_id',$school->id)->whereIn('user_id',$missingIds)
                    ->whereNotIn('user_id',$present)
                    ->whereNotIn('user_id',User::query()->where('is_platform_admin',true)->select('id'))
                    ->whereNull('dko3_hidden_at')->update([
                        'is_active'=>false,'dko3_hidden_at'=>now(),'updated_at'=>now(),
                    ]);
                if($deactivated!==count($missingIds))throw ValidationException::withMessages(['file'=>'De uitstroomlijst is ondertussen gewijzigd. Controleer de import opnieuw.']);
            }

            AccessAudit::record('dko3.teachers.imported', $school, null, [
                'created' => $created,
                'updated' => $updated,
                'email_corrected'=>$corrected,
                'hidden' => $deactivated,
                'total' => count($rows),
                'mode' => $mode,
            ]);
            return compact('created','updated','deactivated','corrected');
        });
        } catch(ValidationException $e){return redirect()->route('platform.users.import.review')->withErrors($e->errors())->withInput();}

        $disk->delete($path);
        $request->session()->forget('dko3_import_token');

        return redirect()->route('platform.users.index',['school_id'=>$school->id])
            ->with('success', "DKO3-import voltooid: {$report['created']} nieuw, {$report['updated']} bijgewerkt (waarvan {$report['corrected']} e-mailcorrecties), {$report['deactivated']} niet meer aanwezig (schoolkoppeling gedeactiveerd en als DKO3-uitstroom gemarkeerd).");
    }
}
