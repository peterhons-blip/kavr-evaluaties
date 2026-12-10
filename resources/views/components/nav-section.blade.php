@props(['label','icon','section','active'=>false])
<details class="nav-section{{ $active?' nav-section-active':'' }}" data-nav-section="{{ $section }}" name="artelynx-navigation" @if($active) open @endif>
    <summary class="nav-section-summary">
        <span class="nav-section-icon">@include('partials.navigation-icon',['kind'=>$section])</span>
        <span class="nav-section-title">{{ $label }}</span>
        <svg class="nav-section-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
    </summary>
    <div class="nav-section-links">{{ $slot }}</div>
</details>
