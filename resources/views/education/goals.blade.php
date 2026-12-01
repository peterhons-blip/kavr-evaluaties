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

<div class="card lg-section">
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
            <label class="lg-grow">Naam<input name="name" placeholder="Naam competentie" required maxlength="200"></label>
            <label class="lg-wide">Omschrijving<textarea name="description" rows="2"></textarea></label>
            <label>Volgorde<input name="sort_order" type="number" min="0" max="999"></label>
            <button type="submit" class="btn">Competentie toevoegen</button>
        </form>
    </details>
</div>

<div class="card lg-section">
    <div class="lg-heading">
        <div><h2>Leerdoelen per graad</h2><p>Kies een graad om de bijbehorende leerdoelen te beheren. Algemene doelen staan in een aparte categorie.</p></div>
        <span>{{ $goals->total() }} gevonden</span>
    </div>

    <nav class="lg-grade-tabs" aria-label="Leerdoelen per graad">
        @php($gradeBase = ($platform ? ['school_id'=>$school->id] : []) + \Illuminate\Support\Arr::except($filters, ['grade']))
        <a class="{{ empty($filters['grade']) ? 'lg-grade-selected' : '' }}" href="{{ route($platform ? 'platform.education.goals' : 'school.education.goals', $gradeBase) }}">Alle <small>{{ $gradeCounts->sum() }}</small></a>
        @foreach($gradeLabels as $gradeKey=>$gradeLabel)
            <a class="{{ (string)($filters['grade'] ?? '') === (string)$gradeKey ? 'lg-grade-selected' : '' }}" href="{{ route($platform ? 'platform.education.goals' : 'school.education.goals', $gradeBase + ['grade'=>$gradeKey]) }}">{{ $gradeLabel }} <small>{{ $gradeCounts->get($gradeKey,0) }}</small></a>
        @endforeach
    </nav>

    @if($competencies->isNotEmpty())
    <details class="lg-add" id="nieuw-leerdoel">
        <summary>Nieuw leerdoel toevoegen</summary>
        <form class="lg-fields" method="POST" action="{{ route($platform ? 'platform.education.goals.store' : 'school.education.goals.store', $platform ? ['school_id'=>$school->id] : []) }}">
            @csrf
            <input type="hidden" name="return_grade" value="{{ $filters['grade'] ?? '' }}">
            <label>Kerncompetentie<select name="core_competency_id" required>
                @foreach($competencies as $competency)
                    <option value="{{ $competency->id }}">{{ $competency->name }}</option>
                @endforeach
            </select></label>
            <label class="lg-wide">Leerdoel<textarea name="description" rows="3" required placeholder="De leerling ... / Je ..."></textarea></label>
            <label>Domein<select name="education_domain_id"><option value="">Alle domeinen</option>
                @foreach($domains as $domain)
                    <option value="{{ $domain->id }}">{{ $domain->name }}</option>
                @endforeach
            </select></label>
            <label>Graad<select name="grade_code"><option value="">Algemeen (alle graden)</option>
                @foreach($gradeLabels as $grade=>$label)
                    @continue($grade === 'general')
                    <option value="{{ $grade }}" @selected((string)old('grade_code',$filters['grade'] ?? '') === (string)$grade)>{{ $label }}</option>
                @endforeach
            </select></label>
            <label>Vak<select name="education_subject_id"><option value="">Alle vakken</option>
                @foreach($subjects as $subject)
                    <option value="{{ $subject->id }}">{{ $subject->domain?->name }} · {{ $subject->name }}{{ $subject->discipline ? ' — '.$subject->discipline : '' }}</option>
                @endforeach
            </select></label>
            <label>Evaluatievorm<select name="evaluation_type"><option value="">ICJ en KCJ</option><option value="icj">ICJ</option><option value="kcj">KCJ</option></select></label>
            <label>Bron<input name="source" placeholder="Optioneel, bijv. leerplan"></label>
            <label>Volgorde<input name="sort_order" type="number" min="0" max="999"></label>
            <button type="submit" class="btn">Leerdoel toevoegen</button>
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
        <input type="hidden" name="grade" value="{{ $filters['grade'] ?? '' }}">
        <button class="btn" type="submit">Filteren</button>
        <a class="btn btn-secondary" href="{{ route($platform ? 'platform.education.goals' : 'school.education.goals', ($platform ? ['school_id'=>$school->id] : []) + (!empty($filters['grade']) ? ['grade'=>$filters['grade']] : [])) }}">Wissen</a>
        <details class="lg-more-filters" @if(!empty($filters['domain']) || !empty($filters['type']) || ($filters['status'] ?? 'active') !== 'active') open @endif>
            <summary>Meer filters</summary>
            <div class="lg-advanced-fields">
        <label>Domein<select name="domain"><option value="">Alle domeinen</option>
            @foreach($domains as $domain)<option value="{{ $domain->id }}" @selected(($filters['domain'] ?? '')==$domain->id)>{{ $domain->name }}</option>@endforeach
        </select></label>
        <label>Vorm<select name="type"><option value="">ICJ en KCJ</option><option value="icj" @selected(($filters['type'] ?? '')==='icj')>ICJ</option><option value="kcj" @selected(($filters['type'] ?? '')==='kcj')>KCJ</option></select></label>
        <label>Status<select name="status"><option value="all" @selected(($filters['status'] ?? 'active')==='all')>Alle</option><option value="active" @selected(($filters['status'] ?? 'active')==='active')>Actief</option><option value="inactive" @selected(($filters['status'] ?? '')==='inactive')>Inactief</option></select></label>
                <button class="btn btn-secondary" type="submit">Filters toepassen</button>
            </div>
        </details>
    </form>

    @forelse($goals as $goal)
    <details class="lg-goal">
        <summary>
            <span class="lg-competency-code">{{ $goal->competency?->name }}</span>
            <span class="lg-goal-description">{{ $goal->description }}</span>
            <span class="lg-goal-meta">{{ $goal->domain?->name ?? 'Alle domeinen' }} · {{ $gradeLabels[$goal->grade_code ?? 'general'] ?? $goal->grade_code }} · {{ strtoupper($goal->evaluation_type ?? 'ICJ/KCJ') }}</span>
            @unless($goal->is_active)<span class="lg-status">Inactief</span>@endunless
        </summary>
        <form class="lg-fields" method="POST" action="{{ route($platform ? 'platform.education.goals.update' : 'school.education.goals.update', ($platform ? ['school_id'=>$school->id] : []) + ['goal'=>$goal->id]) }}">
            @csrf @method('PUT')
            <input type="hidden" name="return_grade" value="{{ $filters['grade'] ?? '' }}">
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
    @empty
        <p class="lg-empty">Nog geen leerdoelen gevonden.</p>
    @endforelse
    <div class="lg-pagination">{{ $goals->links() }}</div>
</div>

{{-- CSV-import tijdelijk verborgen; route en importfunctionaliteit blijven beschikbaar. --}}

@endsection
@push('styles')
<style>
.lg-more-filters{flex:1 0 100%;min-width:0}.lg-more-filters>summary{cursor:pointer;color:#187f83;font-size:12px;font-weight:700;width:max-content;padding:6px 0}.lg-advanced-fields{display:flex;flex-wrap:wrap;align-items:end;gap:12px;padding:12px;background:#f7fafb;border:1px solid #dce7ed;border-radius:8px;margin-top:5px}.lg-advanced-fields label{flex:1;min-width:140px}.lg-filters>label{max-width:380px}
.lg-grade-tabs{display:flex;flex-wrap:wrap;gap:8px;margin:12px 0 18px}.lg-grade-tabs a{display:inline-flex;align-items:center;gap:8px;padding:9px 12px;border:1px solid #d5e5ea;border-radius:8px;background:#f7fafb;color:#30586a;text-decoration:none;font-size:12px;font-weight:700}.lg-grade-tabs a small{font-weight:500;opacity:.8}.lg-grade-tabs a.lg-grade-selected{background:#e2f1ef;border-color:#76b5af;color:#176b70}.lg-grade-tabs a:hover{border-color:#76b5af}
.lg-section{margin-bottom:20px;min-width:0}.lg-section h2{margin:0 0 7px;font-size:18px}.lg-section p{color:#617489;font-size:12px;line-height:1.75}.lg-heading{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:16px}.lg-heading>span{font-size:12px;color:#57748b}.lg-competency,.lg-goal,.lg-add{border:1px solid #dce7ed;border-radius:10px;margin-bottom:9px;min-width:0}.lg-competency summary,.lg-goal summary{display:flex;align-items:center;gap:10px;flex-wrap:wrap;padding:13px 15px;cursor:pointer}.lg-add summary{padding:14px;color:#187f83;font-weight:800;font-size:12px;cursor:pointer}.lg-competency-code{flex:0 1 155px;overflow-wrap:anywhere;padding:5px 8px;border-radius:7px;background:#e6f4f3;color:#226c75;font-size:11px;font-weight:800}.lg-competency summary strong{font-size:13px;flex:1}.lg-competency summary small,.lg-status{font-size:11px;color:#6b7b90}.lg-goal-description{font-size:12px;min-width:190px;flex:2;line-height:1.7}.lg-goal-meta{font-size:10px;color:#657c91;flex:1;min-width:155px}.lg-fields{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;padding:16px;border-top:1px solid #e6eef3;background:#f8fbfc}.lg-fields label,.lg-filters label,.lg-import label,.lg-school label{display:flex;flex:1;flex-direction:column;gap:5px;min-width:150px;font-size:11px;font-weight:700;color:#5a7187}.lg-fields label.lg-wide{flex-basis:100%}.lg-fields label.lg-grow{flex:2}.lg-fields input,.lg-fields select,.lg-fields textarea,.lg-filters input,.lg-filters select,.lg-import input,.lg-school select{width:100%;min-width:0;padding:9px;border:1px solid #d1e0e9;border-radius:8px;color:#17364a;background:#fff;font:inherit;font-size:12px;box-sizing:border-box}.lg-fields textarea{resize:vertical;min-height:75px}.lg-filters{display:flex;align-items:flex-end;flex-wrap:wrap;gap:10px;margin:12px 0 20px}.lg-filters label{min-width:130px}.lg-filters label:first-child{min-width:200px;flex:2}.lg-import{display:flex;align-items:end;flex-wrap:wrap;gap:15px}.lg-import label{min-width:230px}.lg-success,.lg-error{padding:14px;border-radius:8px;margin-bottom:16px;background:#e9f7ee;color:#216d48}.lg-error{background:#fff0f0;color:#94333f}.lg-empty{padding:16px;background:#f5f8fa;border-radius:9px}.lg-pagination{margin-top:15px}.lg-school{margin-bottom:20px}.lg-school label{max-width:400px}.lg-section code{font-size:11px}
</style>
@endpush
