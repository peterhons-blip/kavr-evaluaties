<div class="um-results-heading">
    <strong>{{ number_format($users->total(), 0, ',', '.') }} {{ $users->total() === 1 ? 'personeelslid' : 'personeelsleden' }}</strong>
    <span>gevonden</span>
</div>
<div class="um-table-scroll">
    <table class="um-table">
        <thead>
            <tr>
                <th><input type="checkbox" id="um-select-all" aria-label="Selecteer alle personeelsleden op deze pagina"></th>
                <th><button type="button" class="um-sort" data-sort="name" aria-label="Sorteer op Personeelslid">Personeelslid <span class="um-sort-arrow" aria-hidden="true">{{ $sort === 'name' ? ($direction === 'asc' ? '▲' : '▼') : '↕' }}</span></button></th>
                <th><button type="button" class="um-sort" data-sort="role" aria-label="Sorteer op School / rol">School / rol <span class="um-sort-arrow" aria-hidden="true">{{ $sort === 'role' ? ($direction === 'asc' ? '▲' : '▼') : '↕' }}</span></button></th>
                <th><button type="button" class="um-sort" data-sort="platform" aria-label="Sorteer op Platform">Platform <span class="um-sort-arrow" aria-hidden="true">{{ $sort === 'platform' ? ($direction === 'asc' ? '▲' : '▼') : '↕' }}</span></button></th>
                <th><button type="button" class="um-sort" data-sort="account" aria-label="Sorteer op Toegang / account">Toegang / account <span class="um-sort-arrow" aria-hidden="true">{{ $sort === 'account' ? ($direction === 'asc' ? '▲' : '▼') : '↕' }}</span></button></th>
                <th><button type="button" class="um-sort" data-sort="password" aria-label="Sorteer op Wachtwoord">Wachtwoord <span class="um-sort-arrow" aria-hidden="true">{{ $sort === 'password' ? ($direction === 'asc' ? '▲' : '▼') : '↕' }}</span></button></th>
                <th>Acties</th>
            </tr>
        </thead>
        <tbody>
            @forelse($users as $user)
                <tr>
                    <td><input type="checkbox" form="um-bulk-form" class="um-person-check" name="user_ids[]" value="{{ $user->id }}" aria-label="Selecteer {{ $user->full_name ?: $user->name }}"></td>
                    <td>
                        <strong>{{ $user->full_name ?: $user->name }}</strong>
                        <small>{{ $user->email }}</small>
                    </td>
                    <td>
                        @forelse($user->schools as $school)
                            @php
                                $displayRole = $roles->first(
                                    fn ($r) => (int) $r->school_id === (int) $school->id && $r->slug === $school->pivot->role
                                );
                            @endphp
                            <div class="um-membership">
                                <strong>{{ $school->name }}</strong>
                                <span>{{ $displayRole?->name ?? $school->pivot->role }}</span>
                                @if($school->pivot->dko3_hidden_at)
                                    <em>{{ $school->pivot->staff_manually_archived_at?'Manueel verwijderd (gearchiveerd)':'Niet meer in DKO3 (gearchiveerd)' }}</em>
                                @elseif(! $school->pivot->is_active)
                                    <em>Schoolkoppeling inactief</em>
                                @endif
                            </div>
                        @empty
                            <span class="um-muted">Geen schoolkoppelingen</span>
                        @endforelse
                    </td>
                    <td>
                        @if($user->is_platform_admin)
                            <span class="um-tag">Platformadmin</span>
                        @else
                            <span class="um-muted">—</span>
                        @endif
                    </td>
                    <td>
                        @php
                            // Een actieve globale user kan een inactieve schoolkoppeling hebben.
                            // Toon bij een schoolfilter de feitelijke toegang tot die school.
                            $selectedMembership = $schoolId !== null
                                ? $user->schools->first(fn ($school) => (int) $school->id === (int) $schoolId)
                                : null;
                            $selectedSchoolAccess = $selectedMembership
                                && $selectedMembership->pivot->is_active
                                && ! $selectedMembership->pivot->dko3_hidden_at;
                            $hasActiveSchool = $user->schools->contains(fn ($school) =>
                                (bool) $school->pivot->is_active && ! $school->pivot->dko3_hidden_at
                            );
                        @endphp
                        @if(! $user->is_active)
                            <span class="um-tag um-off">Account inactief</span>
                        @elseif($selectedMembership && ! $selectedSchoolAccess)
                            <span class="um-tag um-off">Geen schooltoegang</span>
                            <small class="um-muted">Account bestaat nog</small>
                        @elseif($selectedMembership)
                            <span class="um-tag um-on">Schooltoegang actief</span>
                        @elseif(! $hasActiveSchool && ! $user->is_platform_admin && $user->schools->isNotEmpty())
                            <span class="um-tag um-off">Geen actieve schooltoegang</span>
                            <small class="um-muted">Account bestaat nog</small>
                        @else
                            <span class="um-tag um-on">Account actief</span>
                        @endif
                    </td>
                    <td>
                        @if($user->must_change_password)
                            <span class="um-tag um-off">Nog instellen</span>
                        @elseif($user->password_set_at)
                            <span class="um-tag um-on">Ingesteld</span>
                            <small class="um-password-date">Sinds {{ $user->password_set_at->format('d/m/Y') }}</small>
                        @else
                            <span class="um-tag" title="Account bestaat van vóór de wachtwoordregistratie">Onbekend (oud account)</span>
                        @endif
                    </td>
                    <td>
                        <div class="um-actions">
                            <a class="btn btn-secondary" href="{{ route('platform.users.edit', $user) }}">Bewerken</a>
                            @if($user->schools->isNotEmpty())
                                <a class="btn btn-secondary" href="{{ route('platform.staff-teaching.show',['user'=>$user->id]+($selectedMembership?['school_id'=>$selectedMembership->id]:[])) }}">Lesopdracht</a>
                            @endif
                            @if(!$user->is(auth()->user()) && !$user->is_platform_admin)
                                @if($selectedMembership)
                                    @include('partials.staff-archive-action',['person'=>$user,'academy'=>$selectedMembership,'archived'=>(bool)$selectedMembership->pivot->dko3_hidden_at,'platformArchive'=>true])
                                @elseif($user->schools->count()===1)
                                    @include('partials.staff-archive-action',['person'=>$user,'academy'=>$user->schools->first(),'archived'=>(bool)$user->schools->first()->pivot->dko3_hidden_at,'platformArchive'=>true])
                                @endif
                            @endif
                            <form method="POST" action="{{ route('platform.users.setup-link', $user) }}"
                                  onsubmit="return confirm('Een beveiligde instellink versturen?');">
                                @csrf
                                <button class="btn btn-secondary" type="submit">Instellink</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="um-empty">Geen gebruikers gevonden. Pas je zoekterm of filters aan.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="um-pagination">{{ $users->links('vendor.pagination.artelynx') }}</div>
