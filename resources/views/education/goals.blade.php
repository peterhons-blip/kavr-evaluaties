@extends($layout)
@section('title','Kerncompetenties en leerdoelen')
@section('page-title','Kerncompetenties en leerdoelen')
@section('content')
<div class="page-header">
    <h1>Kerncompetenties en leerdoelen</h1>
    <p>Beheer de doelbibliotheek van {{ $school->name }}. Kerncompetenties zijn algemeen per academie. Beheer de leerdoelen per graad, met eventueel een specifiek domein, vak of evaluatievorm.</p>
</div>

@if(session('success'))
    <div class="lg-success">{{ session('success') }}</div>
@endif
@if($errors->any())
    <div class="lg-error"><strong>Niet opgeslagen.</strong>
    @foreach($errors->all() as $error)
        <p>{{ $error }}</p>
    @endforeach
    </div>
@endif

@if($platform)
<form method="GET" action="{{ route('platform.education.goals') }}" class="card lg-school">
    <label>Academie
        <select name="school_id" onchange="this.form.submit()">
            @foreach(\App\Models\School::orderBy('name')->get() as $academy)
                <option value="{{ $academy->id }}" @selected($academy->id===$school->id)>{{ $academy->name }}</option>
            @endforeach
        </select>
    </label>
    <noscript><button class="btn">Academie kiezen</button></noscript>
</form>
@endif

<details class="card lg-section lg-competency-settings" @if($competencies->isEmpty()) open @endif>
    <summary style="cursor:pointer;font-size:15px;font-weight:650">Kerncompetenties beheren ({{ $competencies->count() }})</summary>
    <div class="lg-heading">
        <div>
            <h2>Kerncompetenties</h2>
            <p>Deze competenties vormen de vaste categorieën. Ze zijn niet aan een specifiek domein of leerjaar gekoppeld.</p>
        </div>
        <span>{{ $competencies->count() }} competenties</span>
    </div>
    @forelse($competencies as $competency)
    <details class="lg-competency" id="competency-{{ $competency->id }}">
        <summary>
            <strong>{{ $competency->name }}</strong>
            <small>{{ $competency->goals_count ?? \App\Models\LearningGoal::where('school_id',$school->id)->where('core_competency_id',$competency->id)->count() }} doelen</small>
            <span class="lg-status">{{ $competency->is_active ? 'Actief' : 'Inactief' }}</span>
        </summary>
        <form class="lg-fields" method="POST" action="{{ route($platform ? 'platform.education.competencies.update' : 'school.education.competencies.update', ($platform ? ['school_id'=>$school->id] : []) + ['competency'=>$competency->id]) }}">
            @csrf @method('PUT')
            <input type="hidden" name="return_grade" value="{{ $filters['grade'] ?? '' }}">
            <input type="hidden" name="return_domain" value="{{ $filters['domain'] ?? '' }}">
            <label class="lg-grow">Naam<input name="name" value="{{ $competency->name }}" required maxlength="200"></label>
            <label class="lg-wide">Omschrijving<textarea name="description" rows="2" placeholder="Optionele toelichting">{{ $competency->description }}</textarea></label>
            <label>Volgorde<input name="sort_order" type="number" min="0" max="999" value="{{ $competency->sort_order }}"></label>
            <label>Status<select name="is_active"><option value="1" @selected($competency->is_active)>Actief</option><option value="0" @selected(!$competency->is_active)>Inactief</option></select></label>
            <button type="submit" class="btn">Competentie bewaren</button>
        </form>
    </details>
    @empty
        <p class="lg-empty">Deze academie heeft nog geen kerncompetenties. Voeg hieronder een eigen kerncompetentie toe.</p>
    @endforelse
    <details class="lg-add">
        <summary>Nieuwe kerncompetentie toevoegen</summary>
        <form class="lg-fields" method="POST" action="{{ route($platform ? 'platform.education.competencies.store' : 'school.education.competencies.store', $platform ? ['school_id'=>$school->id] : []) }}">
            @csrf
            <input type="hidden" name="return_grade" value="{{ $filters['grade'] ?? '' }}">
            <input type="hidden" name="return_domain" value="{{ $filters['domain'] ?? '' }}">
            <label class="lg-grow">Naam<input name="name" placeholder="Naam competentie" required maxlength="200"></label>
            <label class="lg-wide">Omschrijving<textarea name="description" rows="2"></textarea></label>
            <label>Volgorde<input name="sort_order" type="number" min="0" max="999"></label>
            <button type="submit" class="btn">Competentie toevoegen</button>
        </form>
    </details>
</details>

<div class="card lg-section">
    <div class="lg-heading">
        <div><h2>Leerdoelen per domein en graad</h2><p>Kies domein en graad. Plak de officiële doelen en evaluatiezinnen per kerncompetentie.</p></div>
        
    </div>

    <div class="lg-nav-label">1. Domein</div>
    <nav class="lg-grade-tabs lg-domain-tabs" aria-label="Leerdoelen per domein">
        @php($domainBase = ($platform ? ['school_id'=>$school->id] : []) + \Illuminate\Support\Arr::only($filters, ['q','competency','type','status','grade']))
        <a class="{{ empty($filters['domain']) ? 'lg-grade-selected' : '' }}" href="{{ route($platform ? 'platform.education.goals' : 'school.education.goals', $domainBase) }}">Alle domeinen</a>
        @foreach($domains as $domain)
            <a class="{{ (string)($filters['domain'] ?? '') === (string)$domain->id ? 'lg-grade-selected' : '' }}" href="{{ route($platform ? 'platform.education.goals' : 'school.education.goals', $domainBase + ['domain'=>$domain->id]) }}">{{ $domain->name }}</a>
        @endforeach
        <a class="{{ ($filters['domain'] ?? '') === 'general' ? 'lg-grade-selected' : '' }}" href="{{ route($platform ? 'platform.education.goals' : 'school.education.goals', $domainBase + ['domain'=>'general']) }}">Domeinoverstijgend</a>
    </nav>
    <div class="lg-nav-label">2. Graad</div>
    <nav class="lg-grade-tabs" aria-label="Leerdoelen per graad">
        @php($gradeBase = ($platform ? ['school_id'=>$school->id] : []) + \Illuminate\Support\Arr::only($filters, ['q','competency','domain','type','status']) + ($curriculum['version']?['version_id'=>$curriculum['version']->id]:[]))
        <a class="{{ empty($filters['grade']) ? 'lg-grade-selected' : '' }}" href="{{ route($platform ? 'platform.education.goals' : 'school.education.goals', $gradeBase) }}">Alle</a>
        @foreach($gradeLabels as $gradeKey=>$gradeLabel)
            <a class="{{ (string)($filters['grade'] ?? '') === (string)$gradeKey ? 'lg-grade-selected' : '' }}" href="{{ route($platform ? 'platform.education.goals' : 'school.education.goals', $gradeBase + ['grade'=>$gradeKey]) }}">{{ $gradeLabel }}</a>
        @endforeach
    </nav>

    @include('education.partials.curriculum-inline')

    <details class="lg-legacy" @if($goals->total() || old('_goal_create')) open @endif>
    <summary style="cursor:pointer;font-weight:650;color:#30586a;margin:15px 0">Losse leerdoelen ({{ $goals->total() }})</summary>
    @if($competencies->isNotEmpty())
    <details class="lg-add" id="nieuw-leerdoel" @if(old('_goal_create')) open @endif>
        <summary>Nieuw leerdoel toevoegen</summary>
        <form class="lg-fields" method="POST" action="{{ route($platform ? 'platform.education.goals.store' : 'school.education.goals.store', $platform ? ['school_id'=>$school->id] : []) }}">
            @csrf
            <input type="hidden" name="_goal_create" value="1">
            <input type="hidden" name="return_grade" value="{{ $filters['grade'] ?? '' }}">
            <input type="hidden" name="return_domain" value="{{ $filters['domain'] ?? '' }}">
            <label>Kerncompetentie<select name="core_competency_id" required>
                @foreach($competencies as $competency)
                    <option value="{{ $competency->id }}" @selected((string)(old('_goal_create') ? old('core_competency_id') : ($filters['competency'] ?? ''))===(string)$competency->id)>{{ $competency->name }}</option>
                @endforeach
            </select></label>
            <label class="lg-wide">Leerdoelen (één per regel)
                <textarea name="description" rows="7" required maxlength="300000" placeholder="Je oefent zelfstandig.&#10;Je luistert aandachtig.&#10;Je werkt nauwkeurig.">{{ old('_goal_create') ? old('description') : '' }}</textarea>
                <span style="font-weight:400">Plak één of meerdere leerdoelen (maximaal 100). Alle regels krijgen dezelfde kerncompetentie, domein, graad, vak en evaluatievorm. Lege regels en bestaande identieke doelen worden overgeslagen.</span>
            </label>
            <label>Domein<select name="education_domain_id"><option value="">Alle domeinen</option>
                @foreach($domains as $domain)
                    <option value="{{ $domain->id }}" @selected((string)(old('_goal_create') ? old('education_domain_id') : ($filters['domain'] ?? ''))===(string)$domain->id)>{{ $domain->name }}</option>
                @endforeach
            </select></label>
            <label>Graad<select name="grade_code"><option value="">Algemeen (alle graden)</option>
                @foreach($gradeLabels as $grade=>$label)
                    @continue($grade === 'general')
                    <option value="{{ $grade }}" @selected((string)(old('_goal_create') ? old('grade_code') : ($filters['grade'] ?? '')) === (string)$grade)>{{ $label }}</option>
                @endforeach
            </select></label>
            <label>Vak<select name="education_subject_id"><option value="">Alle vakken</option>
                @foreach($subjects as $subject)
                    <option value="{{ $subject->id }}" @selected(old('_goal_create') && (string)old('education_subject_id')===(string)$subject->id)>{{ $subject->domain?->name }} · {{ $subject->name }}{{ $subject->discipline ? ' — '.$subject->discipline : '' }}</option>
                @endforeach
            </select></label>
            <label>Evaluatievorm<select name="evaluation_type"><option value="">ICJ en KCJ</option><option value="icj" @selected(old('_goal_create') && old('evaluation_type')==='icj')>ICJ</option><option value="kcj" @selected(old('_goal_create') && old('evaluation_type')==='kcj')>KCJ</option></select></label>
            <label>Bron<input name="source" maxlength="255" value="{{ old('_goal_create') ? old('source') : '' }}" placeholder="Optioneel, bijv. leerplan"></label>
            <label>Volgorde<input name="sort_order" type="number" min="0" max="999" value="{{ old('_goal_create') ? old('sort_order') : '' }}"></label>
            <button type="submit" class="btn">Leerdoel(en) toevoegen</button>
        </form>
    </details>

    @else
        <p>Voeg eerst een kerncompetentie toe om leerdoelen te kunnen beheren.</p>
    @endif

    <form method="GET" class="lg-filters" action="{{ route($platform ? 'platform.education.goals' : 'school.education.goals', $platform ? ['school_id'=>$school->id] : []) }}">
        @if($platform)<input type="hidden" name="school_id" value="{{ $school->id }}">@endif
        <label>Zoeken<input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Zoek in leerdoelen"></label>
        <label>Competentie<select name="competency"><option value="">Alle competenties</option>
            @foreach($competencies as $competency)<option value="{{ $competency->id }}" @selected(($filters['competency'] ?? '')==$competency->id)>{{ $competency->name }}</option>@endforeach
        </select></label>
        <label>Evaluatievorm<select name="type"><option value="">Alle vormen</option><option value="icj" @selected(($filters['type'] ?? '')==='icj')>ICJ (incl. algemene)</option><option value="kcj" @selected(($filters['type'] ?? '')==='kcj')>KCJ (incl. algemene)</option></select></label>
        <label>Status<select name="status"><option value="all" @selected($filters['status']==='all')>Alle</option><option value="active" @selected($filters['status']==='active')>Actief</option><option value="inactive" @selected($filters['status']==='inactive')>Inactief</option></select></label>
        <input type="hidden" name="grade" value="{{ $filters['grade'] ?? '' }}">
        <input type="hidden" name="domain" value="{{ $filters['domain'] ?? '' }}">
        <button class="btn" type="submit">Filteren</button>
        <a class="btn btn-secondary" href="{{ route($platform ? 'platform.education.goals' : 'school.education.goals', ($platform ? ['school_id'=>$school->id] : []) + \Illuminate\Support\Arr::only($filters,['grade','domain'])) }}">Wissen</a>
    </form>

    @forelse($goals->getCollection()->groupBy('core_competency_id') as $group)
    @php($groupCompetency = $group->first()->competency)
    <section class="lg-group">
        <header class="lg-group-heading">
            <h3>{{ $groupCompetency?->name ?? 'Onbekende kerncompetentie' }}</h3>
            <span>{{ $group->count() }} {{ $group->count()===1 ? 'doel' : 'doelen' }} op deze pagina</span>
        </header>
        <div class="lg-goal-columns"><span>Leerdoel</span><span>Toepassing</span><span></span></div>
        @foreach($group as $goal)
        <details class="lg-goal lg-compact-goal">
            <summary>
                <span class="lg-goal-description">{{ $goal->description }}</span>
                <span class="lg-goal-meta">
                    @if(empty($filters['domain'])){{ $goal->domain?->name ?? 'Domeinoverstijgend' }} · @endif
                    @if(empty($filters['grade'])){{ $gradeLabels[$goal->grade_code ?? 'general'] ?? $goal->grade_code }} · @endif
                    {{ $goal->subject?->name ? $goal->subject->name.' · ' : '' }}{{ strtoupper($goal->evaluation_type ?? 'ICJ/KCJ') }}
                    @unless($goal->is_active)<span class="lg-inactive">Inactief</span>@endunless
                </span>
                <span class="lg-edit-label">Bewerken <span aria-hidden="true">⌄</span></span>
            </summary>
        <form class="lg-fields" method="POST" action="{{ route($platform ? 'platform.education.goals.update' : 'school.education.goals.update', ($platform ? ['school_id'=>$school->id] : []) + ['goal'=>$goal->id]) }}">
            @csrf @method('PUT')
            <input type="hidden" name="return_grade" value="{{ $filters['grade'] ?? '' }}">
            <input type="hidden" name="return_domain" value="{{ $filters['domain'] ?? '' }}">
            <label>Competentie<select name="core_competency_id" required>
                @foreach($competencies as $competency)<option value="{{ $competency->id }}" @selected($goal->core_competency_id===$competency->id)>{{ $competency->name }}</option>@endforeach
            </select></label>
            <label class="lg-wide">Leerdoel<textarea name="description" rows="3" required>{{ $goal->description }}</textarea></label>
            <label>Domein<select name="education_domain_id"><option value="">Alle domeinen</option>
                @foreach($domains as $domain)<option value="{{ $domain->id }}" @selected($goal->education_domain_id===$domain->id)>{{ $domain->name }}</option>@endforeach
            </select></label>
            <label>Graad<select name="grade_code"><option value="">Algemeen (alle graden)</option>
                @foreach($gradeLabels as $grade=>$label)
                    @continue($grade === 'general')
                    <option value="{{ $grade }}" @selected((string)$goal->grade_code === (string)$grade)>{{ $label }}</option>
                @endforeach
            </select></label>
            <label>Vak<select name="education_subject_id"><option value="">Alle vakken</option>
                @foreach($subjects as $subject)<option value="{{ $subject->id }}" @selected($goal->education_subject_id===$subject->id)>{{ $subject->name }}{{ $subject->discipline ? ' — '.$subject->discipline : '' }}</option>@endforeach
            </select></label>
            <label>Evaluatievorm<select name="evaluation_type"><option value="">ICJ en KCJ</option><option value="icj" @selected($goal->evaluation_type==='icj')>ICJ</option><option value="kcj" @selected($goal->evaluation_type==='kcj')>KCJ</option></select></label>
            <label>Status<select name="is_active"><option value="1" @selected($goal->is_active)>Actief</option><option value="0" @selected(!$goal->is_active)>Inactief</option></select></label>
            <label>Bron<input name="source" value="{{ $goal->source }}" maxlength="255"></label>
            <label>Volgorde<input name="sort_order" type="number" min="0" max="999" value="{{ $goal->sort_order }}"></label>
            <button type="submit" class="btn">Wijzigingen bewaren</button>
        </form>
        </details>
        @endforeach
    </section>
    @empty
        <p class="lg-empty">Nog geen leerdoelen gevonden.</p>
    @endforelse
    <div class="lg-pagination">{{ $goals->links() }}</div>
    @if($legacyReset && $legacyReset['count']>0)
    <details style="margin-top:16px;border:1px solid #e7c9cb;border-radius:8px;padding:12px">
        <summary style="cursor:pointer;color:#a63d43;font-weight:650">Oude leerdoelen wissen</summary>
        <p>Verwijder alle {{ $legacyReset['count'] }} oude, losse leerdoelen van {{ $school->name }}, ongeacht de gekozen filters. Kerncompetenties, officiële doelen en gekoppelde evaluatiezinnen blijven behouden. Dit kan niet ongedaan worden gemaakt zonder back-up.</p>
        <form method="POST" action="{{ route($platform?'platform.education.goals.reset-legacy':'school.education.goals.reset-legacy',$platform?['school_id'=>$school->id]:[]) }}" onsubmit="return confirm('Alle {{ $legacyReset['count'] }} oude leerdoelen van deze academie definitief wissen?')" style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
            @csrf
            <input type="hidden" name="reset_hash" value="{{ $legacyReset['hash'] }}">
            <input type="hidden" name="return_domain" value="{{ $filters['domain']??'' }}">
            <input type="hidden" name="return_grade" value="{{ $filters['grade']??'' }}">
            <label style="font-size:12px"><input type="checkbox" name="confirm" value="1" required> Ik bevestig de definitieve verwijdering.</label>
            <button type="submit" class="btn btn-secondary" style="color:#a63d43;border-color:#e7c9cb">Oude leerdoelen wissen</button>
        </form>
    </details>
    @endif
    </details>
</div>

{{-- CSV-import tijdelijk verborgen; route en importfunctionaliteit blijven beschikbaar. --}}

@endsection
@push('styles')
<style>
.lg-grade-tabs{display:flex;flex-wrap:wrap;gap:8px;margin:12px 0 18px}.lg-grade-tabs a{display:inline-flex;align-items:center;gap:8px;padding:9px 12px;border:1px solid #d5e5ea;border-radius:8px;background:#f7fafb;color:#30586a;text-decoration:none;font-size:12px;font-weight:700}.lg-grade-tabs a small{font-weight:500;opacity:.8}.lg-grade-tabs a.lg-grade-selected{background:#e2f1ef;border-color:#76b5af;color:#176b70}.lg-grade-tabs a:hover{border-color:#76b5af}
.lg-section{margin-bottom:20px;min-width:0}.lg-section h2{margin:0 0 7px;font-size:18px}.lg-section p{color:#617489;font-size:12px;line-height:1.75}.lg-heading{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:16px}.lg-heading>span{font-size:12px;color:#57748b}.lg-competency,.lg-goal,.lg-add{border:1px solid #dce7ed;border-radius:10px;margin-bottom:9px;min-width:0}.lg-competency summary,.lg-goal summary{display:flex;align-items:center;gap:10px;flex-wrap:wrap;padding:13px 15px;cursor:pointer}.lg-add summary{padding:14px;color:#187f83;font-weight:800;font-size:12px;cursor:pointer}.lg-competency-code{flex:0 1 155px;overflow-wrap:anywhere;padding:5px 8px;border-radius:7px;background:#e6f4f3;color:#226c75;font-size:11px;font-weight:800}.lg-competency summary strong{font-size:13px;flex:1}.lg-competency summary small,.lg-status{font-size:11px;color:#6b7b90}.lg-goal-description{font-size:12px;min-width:190px;flex:2;line-height:1.7}.lg-goal-meta{font-size:10px;color:#657c91;flex:1;min-width:155px}.lg-fields{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;padding:16px;border-top:1px solid #e6eef3;background:#f8fbfc}.lg-fields label,.lg-filters label,.lg-import label,.lg-school label{display:flex;flex:1;flex-direction:column;gap:5px;min-width:150px;font-size:11px;font-weight:700;color:#5a7187}.lg-fields label.lg-wide{flex-basis:100%}.lg-fields label.lg-grow{flex:2}.lg-fields input,.lg-fields select,.lg-fields textarea,.lg-filters input,.lg-filters select,.lg-import input,.lg-school select{width:100%;min-width:0;padding:9px;border:1px solid #d1e0e9;border-radius:8px;color:#17364a;background:#fff;font:inherit;font-size:12px;box-sizing:border-box}.lg-fields textarea{resize:vertical;min-height:75px}.lg-filters{display:flex;align-items:flex-end;flex-wrap:wrap;gap:10px;margin:12px 0 20px}.lg-filters label{min-width:130px}.lg-filters label:first-child{min-width:200px;flex:2}.lg-import{display:flex;align-items:end;flex-wrap:wrap;gap:15px}.lg-import label{min-width:230px}.lg-success,.lg-error{padding:14px;border-radius:8px;margin-bottom:16px;background:#e9f7ee;color:#216d48}.lg-error{background:#fff0f0;color:#94333f}.lg-empty{padding:16px;background:#f5f8fa;border-radius:9px}.lg-pagination{margin-top:15px}.lg-school{margin-bottom:20px}.lg-school label{max-width:400px}.lg-section code{font-size:11px}
.lg-nav-label{font-size:12px;font-weight:800;color:#30586a;margin-top:12px}.lg-nav-label small{font-weight:400;color:#657c91}.lg-domain-tabs a{font-size:13px;padding:10px 16px}.lg-group{border:1px solid #dce7ed;border-radius:10px;margin:14px 0;overflow:hidden}.lg-group-heading{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:11px 15px;background:#e6f4f3;color:#226c75}.lg-group-heading h3{margin:0;font-size:14px;font-weight:800}.lg-group-heading>span{font-size:11px;white-space:nowrap}.lg-goal-columns,.lg-compact-goal>summary{display:grid;grid-template-columns:minmax(0,1fr) minmax(115px,24%) 86px;align-items:center;gap:12px;padding:9px 15px}.lg-goal-columns{font-size:10px;font-weight:700;color:#657c91;background:#f8fbfc;border-bottom:1px solid #e6eef3}.lg-compact-goal{border:0;border-bottom:1px solid #e6eef3;border-radius:0;margin:0}.lg-compact-goal:last-child{border-bottom:0}.lg-compact-goal>summary{list-style:none}.lg-compact-goal>summary::-webkit-details-marker{display:none}.lg-compact-goal>summary:hover,.lg-compact-goal[open]>summary{background:#f3f8fa}.lg-compact-goal .lg-goal-description,.lg-compact-goal .lg-goal-meta{min-width:0;overflow-wrap:anywhere}.lg-compact-goal .lg-goal-meta{font-size:11px}.lg-edit-label{font-size:11px;color:#187f83;font-weight:700;text-align:right}.lg-inactive{display:inline-block;color:#94333f;background:#fff0f0;border-radius:4px;padding:2px 5px;margin-left:4px}.lg-compact-goal .lg-fields{padding:14px}.lg-filters label{min-width:120px}@media(max-width:700px){.lg-goal-columns{display:none}.lg-compact-goal>summary{grid-template-columns:minmax(0,1fr) 80px;gap:5px 10px}.lg-compact-goal .lg-goal-description{grid-column:1}.lg-compact-goal .lg-goal-meta{grid-column:1;grid-row:2}.lg-edit-label{grid-column:2;grid-row:1 / span 2}.lg-group-heading{flex-wrap:wrap}}
</style>
@endpush
