<button type="button" class="ec-source-trigger" data-source-dialog="ec-source-{{ $subject->id }}" title="Officiële vaknaam en kenmerken" aria-label="Vakgegevens van {{ $subject->name }}">{{-- compact details action --}}<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/></svg></button>
<dialog id="ec-source-{{ $subject->id }}" class="ec-source-dialog" aria-labelledby="ec-source-title-{{ $subject->id }}">
    <div class="ec-source-head"><div><h3 id="ec-source-title-{{ $subject->id }}">Vakgegevens</h3><p>{{ $subject->name }} · {{ $subject->domain?->name }}</p></div><button type="button" class="ec-source-close" data-source-close aria-label="Sluiten">×</button></div>
    <div class="ec-source-body">
        <div class="ec-source-original"><span>Officiële DKO3-vaknaam</span><strong>{{ $subject->dko3_official_name ?: 'Nog niet geïmporteerd' }}</strong>@if($subject->dko3_subject_code)<small>Bronvakcode: {{ $subject->dko3_subject_code }}</small>@endif</div>
        <div class="ec-source-fields">
        @foreach(['subject_category'=>'Vakcategorie','music_style'=>'Muziekstijl','instrument_name'=>'Instrument (classificatie)'] as $field=>$label)
            <label>{{ $label }}
                @if($canManage)<input form="ec-subject-{{ $subject->id }}" name="{{ $field }}" value="{{ $subject->$field }}" maxlength="150" placeholder="Niet ingevuld">
                @else<strong>{{ $subject->$field ?: '—' }}</strong>@endif
            </label>
        @endforeach
        </div>
        <p>De officiële bronnaam komt uit DKO3. De lokale vaknaam en evaluatievorm blijven afzonderlijk instelbaar.</p>
    </div>
    <div class="ec-source-footer"><button type="button" class="btn btn-secondary" data-source-close>{{ $canManage?'Annuleren':'Sluiten' }}</button>@if($canManage)<button type="button" class="btn" data-source-save="ec-subject-{{ $subject->id }}">Opslaan</button>@endif</div>
</dialog>
