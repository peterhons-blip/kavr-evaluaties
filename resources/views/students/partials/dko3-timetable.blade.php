@if($lessonSchedule->isNotEmpty())
<div class="card" style="margin-bottom:16px;min-width:0">
    <h2 style="font-size:17px;margin:0 0 8px">Lesrooster uit DKO3</h2>
    <p style="font-size:12px;color:#607588">Actuele gekoppelde lessen voor het gekozen schooljaar. Een bronles met verschillende vakken verschijnt één keer. Afwijkende lesmomenten worden integraal getoond.</p>
    <div style="overflow:auto"><table style="width:100%;border-collapse:collapse;font-size:12px;text-align:left">
        <thead><tr style="background:#f6fafb;color:#475d73">
            @foreach(['Lesmoment','Les / vakken','Type','Vestiging','Lokaal','Leerlingen'] as $label)<th scope="col" style="padding:10px">{{ $label }}</th>@endforeach
        </tr></thead>
        <tbody>
        @foreach($lessonSchedule as $lesson)
            <tr style="border-bottom:1px solid #e8edf1;vertical-align:top">
                <td style="padding:10px">{{ $lesson['schedule'] }}</td>
                <td style="padding:10px"><strong>{{ $lesson['name']?:$lesson['subjects'] }}</strong><br><small style="color:#607588">{{ $lesson['subjects'] }} · DKO3 {{ $lesson['source_id'] }}</small></td>
                <td style="padding:10px">@forelse($lesson['evaluation_types'] as $type)<div style="font-size:11px;font-weight:650;color:#176b70;white-space:nowrap;margin-bottom:3px">{{ $type==='kcj'?'Klassikaal (KCJ)':'Individueel (ICJ)' }}</div>@empty<span style="color:#607588">Niet bekend</span>@endforelse</td>
                <td style="padding:10px">{{ $lesson['location'] }}</td><td style="padding:10px">{{ $lesson['room']?:'—' }}</td><td style="padding:10px">{{ $lesson['students'] }}</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
</div>
@endif
