<form method="POST" action="{{ route(($platformArchive?'platform.users.':'school.members.').($archived?'restore':'archive'),['user'=>$person->id]+($platformArchive?['school_id'=>$academy->id]:[])) }}" onsubmit="return confirm('{{ $archived?'Dit personeelslid opnieuw toegang geven tot deze academie?':'Dit personeelslid verwijderen uit deze academie? Lesgegevens en historiek blijven bewaard. Bij een volgende import kan de medewerker opnieuw geactiveerd worden.' }}')">
    @csrf
    <input type="hidden" name="confirm" value="1">
    <button class="btn btn-secondary" type="submit" style="{{ $archived?'color:#187f83':'color:#a63d43;border-color:#e7c9cb' }}">{{ $archived?'Herstellen':'Verwijderen' }}</button>
</form>
