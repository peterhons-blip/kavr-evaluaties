@php
    $cu=$curriculum;
    $cuRoute=($platform?'platform':'school').'.education.goals';
    $cuScope=$platform?['school_id'=>$school->id]:[];
    $cuVersion=$cu['version'];$cuDomain=$cu['domain'];$cuTrack=$cu['track'];
    $cuBase=$cuScope+['domain'=>$cuDomain?->id,'grade'=>$cu['grade']]+($cuVersion?['version_id'=>$cuVersion->id]:[]);
    $cuContext=$cuBase+['track_name'=>$cu['trackName']];
    $cuWrite=$cu['canWrite'] && !$cuVersion?->published_at;
    $cuById=$cu['objects']->keyBy('id');
    $cuCovered=$cu['links']->flatten(1)->pluck('curriculum_objective_id')->unique();
@endphp
@if($cuDomain && $cu['trackName'])
<div class="cu-inline">
    <div class="cu-head">
        <h3>{{ $cuDomain->name }} · {{ $gradeLabels[$cu['grade']] }}</h3>
        <span>{{ $cu['objects']->count() }} officiële doelen · {{ $cu['reports']->count() }} evaluatiezinnen</span>
    </div>
    @if(count($cu['trackNames'])>1)
    <nav class="lg-grade-tabs" aria-label="Traject">
        @foreach($cu['trackNames'] as $name)
            <a class="{{ $cu['trackName']===$name?'lg-grade-selected':'' }}" href="{{ route($cuRoute,$cuBase+['track_name'=>$name]) }}">{{ $name }}</a>
        @endforeach
    </nav>
    @endif
    <details class="cu-version" @if(old('_cu_version')) open @endif>
        <summary>Leerplanversie: {{ $cuVersion ? $cuVersion->framework.' '.$cuVersion->version_label : $cu['framework'].' '.$cu['label'] }} @if($cuVersion?->published_at) · Gepubliceerd @endif</summary>
        <div class="cu-version-body">
            @if($cu['versions']->count()>1)
            <form method="GET" action="{{ route($cuRoute) }}" class="lg-fields">
                @foreach($cuScope+['domain'=>$cuDomain->id,'grade'=>$cu['grade']] as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                <label>Versie<select name="version_id">@foreach($cu['versions'] as $option)<option value="{{ $option->id }}" @selected($cuVersion?->id===$option->id)>{{ $option->framework }} {{ $option->version_label }}{{ $option->published_at?' · Gepubliceerd':'' }}</option>@endforeach</select></label><button class="btn btn-secondary">Kiezen</button>
            </form>
            @endif
            @if(!$cuVersion)<p>De versie en graad worden automatisch aangemaakt bij de eerste invoer.</p>@endif
            @if($cu['canWrite'])
            <details><summary>Nieuwe versie aanmaken</summary>
                <form method="POST" class="lg-fields" action="{{ route($cuRoute.'.curriculum.store',$cuScope) }}">@csrf
                    <input type="hidden" name="_cu_version" value="1"><input type="hidden" name="education_domain_id" value="{{ $cuDomain->id }}"><input type="hidden" name="return_grade" value="{{ $cu['grade'] }}">
                    <label>Bron / leerplan<input name="framework" value="{{ old('framework',$cu['framework']) }}" maxlength="100" required></label>
                    <label>Versie<input name="version_label" placeholder="2027" value="{{ old('version_label') }}" maxlength="80" required></label>
                    <button class="btn">Aanmaken</button>
                </form>
            </details>
            @if($cuVersion && !$cuVersion->published_at)
                <details><summary>Extra traject toevoegen</summary>
                    <form method="POST" class="lg-fields" action="{{ route($cuRoute.'.curriculum.tracks',$cuScope+['version'=>$cuVersion->id]) }}">@csrf
                        <input type="hidden" name="grade_code" value="{{ $cu['grade'] }}"><label>Naam traject<input name="name" required maxlength="120"></label><label>Verwacht aantal doelen (optioneel)<input type="number" name="expected_objectives" min="1" max="9999"></label><button class="btn">Toevoegen</button>
                    </form>
                </details>
                <form method="POST" class="lg-fields" action="{{ route($cuRoute.'.curriculum.publish',$cuScope+['version'=>$cuVersion->id]) }}">@csrf
                    <label class="cu-check"><input type="checkbox" name="confirm" value="1" required> Ik heb de volledige versie gecontroleerd en wil ze vastzetten.</label><button class="btn btn-secondary">Publiceren</button>
                </form>
            @elseif($cuVersion)
                <p>Vastgelegde schooljaren: {{ $cu['years']->pluck('school_year')->implode(', ')?:'geen' }}.</p>
                <form method="POST" class="lg-fields" action="{{ route($cuRoute.'.curriculum.year',$cuScope+['version'=>$cuVersion->id]) }}">@csrf
                    <label>Schooljaar<input name="school_year" placeholder="2026-2027" required maxlength="9"></label><label class="cu-check"><input type="checkbox" name="confirm" value="1" required> Versie vastleggen</label><button class="btn btn-secondary">Bewaren</button>
                </form>
            @endif
            @endif
        </div>
    </details>
    <p>Plak per kerncompetentie de officiële doelen links en de evaluatiezinnen rechts. Laat de nummers en verwijzingen tussen haakjes staan. Klik op een doelnummertje om de koppeling te bekijken.</p>
    @foreach($competencies as $comp)
        @php
            $official=$cu['objects']->where('core_competency_id',$comp->id);
            $report=$cu['reports']->where('core_competency_id',$comp->id);
            $editing=(string)old('core_competency_id')===(string)$comp->id && old('_cu_inline');
        @endphp
        <details class="cu-competency" @if($editing || (string)$cu['openCompetency']===(string)$comp->id || (!$cu['openCompetency'] && $loop->first)) open @endif>
            <summary><strong>{{ $comp->name }}</strong><small>{{ $official->count() }} doelen · {{ $report->count() }} zinnen</small></summary>
            <div class="cu-body">
            <div class="cu-grid">
                <div>
                    <h4>Officiële leerplandoelen</h4>
                    @forelse($official as $obj)
                        <div class="cu-line cu-objective" id="cu-objective-{{ $obj->id }}" tabindex="-1">
                            <span class="cu-num">{{ $obj->number }}</span><div>{{ $obj->description }}
                            @php($linkedSentences=$report->filter(fn($sentence)=>$cu['links']->get($sentence->id,collect())->contains('curriculum_objective_id',$obj->id)))
                            @if($linkedSentences->isEmpty())<small>Nog geen gekoppelde evaluatiezin</small>@else
                                <small class="cu-refs">Evaluatiezinnen: @foreach($linkedSentences as $linked)<a href="#cu-sentence-{{ $linked->id }}" aria-label="Bekijk evaluatiezin {{ $linked->number }}">{{ $linked->number }}</a>@endforeach</small>
                            @endif
                            </div>
                        </div>
                    @empty<p class="cu-empty">Nog geen officiële doelen.</p>@endforelse
                </div>
                <div>
                    <h4>Evaluatiezinnen</h4>
                    @forelse($report as $sentence)
                        @php($refs=$cu['links']->get($sentence->id,collect())->map(fn($link)=>$cuById->get($link->curriculum_objective_id))->filter()->sortBy('number'))
                        <div class="cu-line cu-objective" id="cu-sentence-{{ $sentence->id }}" tabindex="-1"><span class="cu-num">{{ $sentence->number }}.</span><div>{{ $sentence->description }}
                            <small class="cu-refs">Doelen: {{ $refs->pluck('number')->implode(', ') }}
                                @foreach($refs as $ref)<a data-cu-ref href="#cu-objective-{{ $ref->id }}" aria-label="Bekijk officieel doel {{ $ref->number }}">{{ $ref->number }}</a>@endforeach
                            </small>
                            @if($sentence->evaluation_type)<small>{{ strtoupper($sentence->evaluation_type) }}</small>@endif
                        </div></div>
                    @empty<p class="cu-empty">Nog geen evaluatiezinnen.</p>@endforelse
                </div>
            </div>
            @if($cuWrite && $comp->is_active)
            <details class="cu-paste" @if($editing || ($official->isEmpty() && $report->isEmpty())) open @endif>
                <summary>+ Doelen en evaluatiezinnen plakken</summary>
                <form method="POST" class="cu-paste-form" action="{{ route($cuRoute.'.curriculum.inline',$cuScope) }}">@csrf
                    <input type="hidden" name="_cu_inline" value="1">
                    @foreach(['education_domain_id'=>$cuDomain->id,'grade_code'=>$cu['grade'],'track_name'=>$cu['trackName'],'core_competency_id'=>$comp->id,'version_id'=>$cuVersion?->id] as $key=>$value)
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endforeach
                    <div class="cu-grid">
                        <label>Officiële leerplandoelen<textarea name="objectives" rows="6" maxlength="300000" placeholder="1 toont aandacht.&#10;2 toont nieuwsgierigheid.">{{ $editing?old('objectives'):'' }}</textarea></label>
                        <label>Evaluatiezinnen<textarea name="sentences" rows="6" maxlength="300000" placeholder="1. Je luistert met aandacht. (1, 2)">{{ $editing?old('sentences'):'' }}</textarea></label>
                    </div>
                    <div class="cu-actions"><label>Evaluatievorm<select name="evaluation_type"><option value="">ICJ en KCJ</option><option value="icj" @selected($editing && old('evaluation_type')==='icj')>ICJ</option><option value="kcj" @selected($editing && old('evaluation_type')==='kcj')>KCJ</option></select></label><button class="btn">Opslaan</button></div>
                    <small>Je kunt één of beide velden invullen. Bestaande nummers worden bijgewerkt, andere blijven behouden.</small>
                </form>
            </details>
            @endif
            </div>
        </details>
    @endforeach
</div>
@else
<p class="cu-empty">Kies een specifiek domein en een graad om officiële leerplandoelen en evaluatiezinnen toe te voegen.</p>
@endif
<style>
.cu-inline{margin:18px 0 24px}.cu-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}.cu-head h3{margin:0;font-size:16px;color:#234c60}.cu-head>span{font-size:12px;color:#617489}.cu-version{margin:10px 0 14px;border:1px solid #e0e9ed;border-radius:8px;padding:8px 12px;color:#617489;font-size:12px}.cu-version summary,.cu-paste summary{cursor:pointer;font-weight:650}.cu-version-body{padding-top:8px}.cu-version-body details{margin:8px 0}.cu-competency{border:1px solid #dce7ed;border-radius:9px;margin:9px 0;overflow:hidden}.cu-competency>summary{display:flex;align-items:center;justify-content:space-between;gap:10px;cursor:pointer;background:#eaf4f3;padding:12px;color:#226c75;font-size:13px}.cu-competency>summary small{font-weight:400}.cu-body{padding:14px}.cu-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.cu-grid h4{margin:0 0 10px;color:#45657b;font-size:13px}.cu-line{display:flex;gap:9px;padding:10px 6px;border-top:1px solid #e6eef3;font-size:13px;line-height:1.55;border-radius:5px;overflow-wrap:anywhere}.cu-num{color:#176b70;font-weight:700;min-width:24px}.cu-line small{display:block;color:#607588;font-size:11px;margin-top:3px}.cu-objective{scroll-margin-top:100px}.cu-objective:target,.cu-objective:focus{background:#e2f1ef;outline:2px solid #76b5af}.cu-refs a{display:inline-block;margin-left:4px;padding:1px 6px;border:1px solid #b6d6d3;background:#e6f4f3;color:#176b70;text-decoration:none;border-radius:5px;font-weight:700}.cu-refs a:focus-visible{outline:2px solid #187f83}.cu-empty{padding:10px;background:#f5f8fa;border-radius:7px}.cu-paste{margin-top:12px;border-top:1px solid #e6eef3;padding-top:12px}.cu-paste summary{color:#187f83;font-size:13px}.cu-paste-form{padding:12px 0 0}.cu-paste-form label{display:flex;flex-direction:column;gap:6px;color:#45657b;font-size:12px;font-weight:650}.cu-paste-form textarea,.cu-paste-form select{width:100%;padding:9px;border:1px solid #d1e0e9;border-radius:8px;box-sizing:border-box;font:inherit;background:white;color:#17364a}.cu-actions{display:flex;align-items:flex-end;justify-content:flex-end;gap:10px;margin:10px 0}.cu-paste-form>small{font-size:11px;color:#657c91}.lg-fields .cu-check{flex-direction:row;align-items:center}.lg-fields .cu-check input{width:auto}.lg-competency-settings .lg-heading{margin-top:12px}@media(max-width:850px){.cu-grid{grid-template-columns:1fr}}
</style>
