@extends($layout)
@section('title','Lesopdrachten')
@section('page-title','Lesopdrachten')
@section('content')
@php
    $yearParams=$params+($year?['school_year'=>$year]:[]);
    $fmt=fn($n)=>number_format((int)$n,0,',','.');
@endphp
<div class="page-header"><h1>Lesopdrachten</h1><p>Bekijk de lesopdracht per personeelslid, met leerlingen, vakken, vestigingen en groepen.</p></div>
<div class="ad-metrics">
    @foreach([['staff','Personeelsleden','Alle schoolkoppelingen'],['teaching','Met actieve lesopdracht','In het gekozen schooljaar'],['groups','Lesgroepen','Niet-gearchiveerd'],['pending','KCJ nog in te delen','Vaktoewijzingen zonder passende groep']] as [$key,$label,$note])
        <div class="ad-metric"><small>{{ $note }}</small><strong>{{ $fmt($stats[$key]) }}</strong><span>{{ $label }}</span></div>
    @endforeach
</div>
<div class="card sti-card">
    <form method="GET" action="{{ route($prefix.'.staff-teaching.index') }}" class="sti-filters">
        @if($platform)<label>Academie<select name="school_id" id="sti-school">@foreach($schools as $choice)<option value="{{ $choice->id }}" @selected($school?->id===$choice->id)>{{ $choice->name }}{{ $choice->is_active?'':' (inactief)' }}</option>@endforeach</select></label>@endif
        <label>Schooljaar<select name="school_year" id="sti-year">@forelse($years as $choice)<option value="{{ $choice }}" @selected($choice===$year)>{{ $choice }}</option>@empty<option value="">Nog geen schooljaar</option>@endforelse</select></label>
        <label>Zoeken<input name="q" type="search" value="{{ $search }}" placeholder="Naam, rol, vak of vestiging"></label>
        <label>Status<select name="status"><option value="all" @selected($status==='all')>Alle personeelsleden</option><option value="teaching" @selected($status==='teaching')>Met lesopdracht</option><option value="without" @selected($status==='without')>Actief zonder lesopdracht</option><option value="attention" @selected($status==='attention')>Te controleren</option><option value="inactive" @selected($status==='inactive')>Inactief</option></select></label>
        <label>Vak<select name="subject_id"><option value="">Alle vakken</option>@foreach($subjects as $s)<option value="{{ $s->subject_id }}" @selected((string)($f['subject_id']??'')===(string)$s->subject_id)>{{ $s->subject_name }}{{ $s->discipline?' · '.$s->discipline:'' }}</option>@endforeach</select></label>
        <label>Vestiging<select name="location_id"><option value="">Alle vestigingen</option>@foreach($locations as $l)<option value="{{ $l->location_id }}" @selected((string)($f['location_id']??'')===(string)$l->location_id)>{{ $l->location_name }}</option>@endforeach</select></label>
        <label>Sorteren<select name="sort">@foreach(['name'=>'Lesgevenden eerst / naam','students'=>'Meeste leerlingen','assignments'=>'Meeste toewijzingen','groups'=>'Meeste groepen','pending'=>'Meeste nog in te delen'] as $value=>$label)<option value="{{ $value }}" @selected($sort===$value)>{{ $label }}</option>@endforeach</select></label>
        <div class="sti-buttons"><button class="btn" type="submit">Filteren</button><a class="btn btn-secondary" href="{{ route($prefix.'.staff-teaching.index',$yearParams) }}">Wissen</a></div>
    </form>
    <div class="sti-head"><div><h2>{{ $school?->name??'Geen academie' }}</h2><p>{{ $rows->total() }} personeelsleden gevonden · {{ $year?:'Nog geen schooljaar' }}</p></div></div>
    <p class="sti-note">De cijfers per personeelslid gelden voor de volledige lesopdracht in het gekozen schooljaar. Vak- en vestigingsfilters selecteren personen met die combinatie. Leerlingen kunnen bij meerdere leerkrachten voorkomen.</p>
    <div class="sti-scroll"><table class="sti-table"><thead><tr><th>Personeelslid</th><th>Vakken en vestigingen</th><th>Leerlingen</th><th>ICJ / KCJ</th><th>Groepen</th><th>Groepsindeling / koppelingen</th><th>Actie</th></tr></thead><tbody>
    @forelse($rows as $row)
        @php
            $p=$row['person'];
            $detail=route($prefix.'.staff-teaching.show',$yearParams+['user'=>$p->id]);
        @endphp
        <tr>
            <td><div class="sti-person"><span class="sti-avatar">{{ mb_strtoupper(mb_substr($p->first_name?:$p->name?:'P',0,1)) }}</span><div><a class="sti-name" href="{{ $detail }}">{{ $p->full_name?:$p->name }}</a><small>{{ $row['role'] }} @if(!$row['active']) · <span class="ad-warn">Inactief</span>@endif</small></div></div></td>
            <td>
                @if($row['subjects']->isNotEmpty())
                    <div class="sti-tags">@foreach($row['subjects']->take(3) as $s)<span>{{ $s->subject_name }}{{ $s->discipline?' · '.$s->discipline:'' }} <b class="sti-subject-type" title="{{ $s->evaluation_type==='icj'?'Individueel':($s->evaluation_type==='kcj'?'Klassikaal':'Onbekend') }}">{{ strtoupper($s->evaluation_type??'—') }}</b></span>@endforeach</div>
                    @if($row['subjects']->count()>3)<small>+ {{ $row['subjects']->count()-3 }} andere vakken</small>@endif
                    <small>{{ $row['locations']->take(3)->pluck('location_name')->implode(', ') }}@if($row['locations']->count()>3) + {{ $row['locations']->count()-3 }}@endif</small>
                @else<span class="sti-muted">Geen actieve lesopdracht</span>@endif
            </td>
            <td class="sti-number"><strong>{{ $fmt($row['students']) }}</strong></td>
            <td><div class="sti-type"><span>ICJ <b>{{ $fmt($row['icj']) }}</b></span><span>KCJ <b>{{ $fmt($row['kcj']) }}</b></span></div></td>
            <td class="sti-number">{{ $fmt($row['groups']) }}</td>
            <td>
                @if($row['pending'])<a class="ad-warn sti-status" href="{{ route($prefix.'.assignments.index',$yearParams+['teacher_id'=>$p->id,'group_status'=>'ungrouped','status'=>'active']) }}">{{ $fmt($row['pending']) }} nog in te delen</a>@endif
                @if($row['attention'])<a class="ad-bad sti-status" href="{{ route($prefix.'.assignments.index',$yearParams+['teacher_id'=>$p->id,'status'=>'attention']) }}">{{ $fmt($row['attention']) }} ongeldige koppelingen</a>@endif
                @if(!$row['pending']&&!$row['attention'])<span class="sti-muted">{{ $row['assignments']?'Geen openstaande indeling':'—' }}</span>@endif
            </td>
            <td><a class="ad-link" href="{{ $detail }}">Lesopdracht ›</a></td>
        </tr>
    @empty<tr><td colspan="7" class="sti-empty">Geen personeelsleden gevonden volgens deze filters.</td></tr>@endforelse
    </tbody></table></div>
    {{ $rows->links('vendor.pagination.artelynx') }}
    @if($school)<p class="sti-note">Voor alle consistentiecontroles, waaronder ongeldige groepslidmaatschappen, ga naar <a href="{{ route($prefix.'.data-quality.index',$yearParams) }}">Gegevenscontrole</a>.</p>@endif
</div>
@endsection
@push('styles')
@include('partials.admin-dashboard-styles')
<style>
.sti-card{min-width:0}.sti-filters{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,165px),1fr));align-items:end;gap:12px;padding:12px;background:#f6fafb;border:1px solid #e3ecf0;border-radius:10px;margin-bottom:16px}.sti-filters label{display:flex;flex-direction:column;gap:5px;font-weight:650;font-size:12px;color:#475d73;min-width:0}.sti-filters input,.sti-filters select{box-sizing:border-box;width:100%;min-width:0;padding:9px;border:1px solid #cddbe4;border-radius:8px;color:#17364a;background:#fff;font:inherit}.sti-buttons{display:flex;gap:6px;flex-wrap:wrap}.sti-head h2{font-size:17px;margin:0 0 5px}.sti-head p,.sti-note{font-size:12px;color:#607588;line-height:1.55}.sti-scroll{overflow:auto}.sti-table{border-collapse:collapse;width:100%;font-size:12px;table-layout:auto}.sti-table th,.sti-table td{padding:10px 8px;text-align:left;border-bottom:1px solid #e8edf1;vertical-align:middle;overflow-wrap:anywhere}.sti-table th{color:#607588;font-size:10px;text-transform:uppercase;letter-spacing:.3px;background:#f6fafb}.sti-person{display:flex;align-items:center;gap:8px}.sti-avatar{display:grid;place-items:center;background:#e4f2f1;color:#246f72;font-weight:800;border-radius:50%;width:30px;height:30px;flex-shrink:0}.sti-name{font-weight:750;color:#18364f;text-decoration:none}.sti-name:hover,.sti-status:hover{text-decoration:underline}.sti-table small{display:block;color:#607588;font-size:11px;margin-top:3px}.sti-tags{display:flex;flex-wrap:wrap;gap:4px}.sti-tags span{background:#edf5f5;color:#32696d;font-size:11px;padding:3px 6px;border-radius:5px}.sti-subject-type{font-size:10px;font-weight:700;color:#17364a;margin-left:3px;white-space:nowrap}.sti-type{display:flex;flex-wrap:wrap;gap:4px 8px;color:#607588;font-size:11px}.sti-type b{color:#17364a}.sti-number{font-variant-numeric:tabular-nums}.sti-status{display:block;font-weight:650;text-decoration:none;font-size:11px;margin:3px 0}.sti-muted{color:#718496;font-size:11px}.sti-empty{text-align:center!important;padding:25px!important;color:#607588}.sti-note a{color:#187f83;font-weight:650}
@media(max-width:850px){.sti-table{min-width:690px}}
</style>
@endpush
@push('scripts')
<script>
document.getElementById('sti-school')?.addEventListener('change',e=>{
    const url=new URL(e.target.form.action,location.origin);url.searchParams.set('school_id',e.target.value);location.assign(url.href);
});
document.getElementById('sti-year')?.addEventListener('change',e=>{
    const form=e.target.form;form.elements.namedItem('subject_id').value='';form.elements.namedItem('location_id').value='';form.submit();
});
</script>
@endpush
