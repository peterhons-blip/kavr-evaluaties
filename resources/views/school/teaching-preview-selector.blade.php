@extends($layout)
@section('title',$preview?'Inloggen als':'Lesopdrachten')
@section('page-title',$preview?'Inloggen als':'Lesopdrachten')
@section('content')
<div class="page-header"><h1>{{ $preview?'Inloggen als':'Lesopdrachten' }}</h1><p>{{ $preview?'Bekijk Mijn onderwijs zoals een gekozen leerkracht het ziet.':'Bekijk en beheer de lesopdracht per personeelslid.' }}</p></div>
<div class="card tps-card">
    @if($preview)<p class="tps-note">Alleen-lezen voorbeeldmodus. Je blijft zelf aangemeld; de raadpleging wordt geregistreerd.</p>@endif
    <form method="GET" action="{{ route($chooseRoute) }}">
        <div class="tps-fields">
            <label>Academie
                @if($platform)
                    <input type="search" id="tps-school-search" placeholder="Zoek academie..." aria-label="Zoek academie" autocomplete="off">
                    <select id="tps-school" name="school_id" required>
                        <option value="">Kies academie</option>
                        @foreach($schools as $choice)<option value="{{ $choice->id }}" @selected($school?->id===$choice->id)>{{ $choice->name }}</option>@endforeach
                    </select>
                @else
                    <input value="{{ $school->name }}" readonly>
                    <input type="hidden" name="school_id" value="{{ $school->id }}">
                @endif
            </label>
            @if($school)
                <label>{{ $preview?'Leerkracht':'Personeelslid' }}
                    <input type="search" id="tps-person-search" placeholder="Zoek op naam..." aria-label="Zoek personeelslid" autocomplete="off">
                    <select name="teacher_id" id="tps-person" required>
                        <option value="">Kies {{ $preview?'leerkracht':'personeelslid' }}</option>
                        @foreach($teachers as $person)
                            <option value="{{ $person->id }}">{{ trim($person->last_name.', '.$person->first_name,', ') ?: $person->name }}{{ !$person->is_active || !$person->pivot->is_active || $person->pivot->dko3_hidden_at ? ' (inactief)' : '' }}</option>
                        @endforeach
                    </select>
                    <small id="tps-person-count">{{ $teachers->count() }} beschikbaar</small>
                </label>
            @endif
        </div>
        @if($school && $teachers->isEmpty())<p>Geen {{ $preview?'bevoegde actieve leerkrachten':'personeelsleden' }} gevonden in deze academie.</p>@endif
        <div class="tps-actions">
            <a class="btn btn-secondary" href="{{ $back }}">Terug</a>
            <button type="submit" class="btn" @disabled($school && $teachers->isEmpty())>{{ $school?($preview?'Bekijken als leerkracht':'Lesopdracht openen'):'Academie kiezen' }}</button>
        </div>
    </form>
</div>
@endsection
@push('styles')
<style>
.tps-card{max-width:780px}.tps-card p{font-size:13px;color:#52677e;line-height:1.55}.tps-note{background:#fff8e9;border:1px solid #eddfbd;border-radius:8px;padding:12px;color:#795819!important}.tps-fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,240px),1fr));gap:18px;margin:18px 0}.tps-fields label{display:flex;flex-direction:column;gap:7px;font-size:13px;font-weight:650;color:#475d73}.tps-fields input,.tps-fields select{box-sizing:border-box;width:100%;min-width:0;padding:10px;border:1px solid #cddbe4;border-radius:8px;background:#fff;color:#17364a;font:inherit}.tps-fields input[readonly]{background:#f6fafb}.tps-fields small{font-weight:400;color:#718496;font-size:11px}.tps-actions{display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap}
</style>
@endpush
@push('scripts')
<script>
(()=>{
    const norm=s=>s.normalize('NFD').replace(/\p{Diacritic}/gu,'').toLowerCase().trim();
    function searchable(searchId,selectId,countId){
        const search=document.getElementById(searchId),select=document.getElementById(selectId),count=document.getElementById(countId);
        if(!search||!select)return;
        const options=Array.from(select.options).map(o=>o.cloneNode(true));
        search.addEventListener('input',()=>{
            const old=select.value,terms=norm(search.value).split(/\s+/).filter(Boolean);
            const matches=options.filter(o=>!o.value||terms.every(t=>norm(o.textContent).includes(t)));
            select.replaceChildren(...matches.map(o=>o.cloneNode(true)));
            select.value=matches.some(o=>o.value===old)?old:'';
            if(count)count.textContent=matches.filter(o=>o.value).length+' beschikbaar';
        });
    }
    searchable('tps-school-search','tps-school');
    searchable('tps-person-search','tps-person','tps-person-count');
    document.getElementById('tps-school')?.addEventListener('change',e=>{
        if(!e.target.value)return;
        const url=new URL(e.target.form.action,location.origin);
        url.searchParams.set('school_id',e.target.value);
        location.assign(url.href);
    });
})();
</script>
@endpush
