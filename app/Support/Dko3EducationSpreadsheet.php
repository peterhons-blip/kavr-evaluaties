<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

final class Dko3EducationSpreadsheet
{
    public static function read(string $path, string $extension, string $type, bool $preserveSubjectDuplicates = false): array
    {
        $aliases = $type === 'domains'
            ? ['stamnummer' => 'number', 'domein' => 'domain']
            : ['leerling' => 'student', 'vak' => 'subject', 'graad' => 'grade',
               'vestigingsplaats' => 'location', 'leerkracht' => 'teacher'];
        $raw = Dko3StudentSpreadsheet::rawRows($path, $extension);
        if ($type==='subjects' && $preserveSubjectDuplicates) {
            foreach (array_slice($raw,0,20,true) as $index=>$row) {
                $keys=array_map(fn($v)=>preg_replace('/[^a-z]/u','',mb_strtolower(trim((string)$v))),$row);
                if (in_array('lesid',$keys,true) || in_array('vaknaam',$keys,true))
                    return self::lessonRows($raw,$index,$keys);
            }
        }
        $headers = null;
        $headerRow = 0;
        foreach (array_slice($raw, 0, 20, true) as $index => $row) {
            $found = [];
            foreach ($row as $col => $value) {
                $key = preg_replace('/[^a-z]/u', '', mb_strtolower(trim((string) $value)));
                if (isset($aliases[$key])) $found[$aliases[$key]] = $col;
            }
            if (count($found) === count($aliases)) {
                $headers = $found;
                if ($type === 'domains') {
                    // De volledige DKO3-inschrijvingenexport bevat ook de
                    // leerlingidentiteit: één bestand volstaat voor beide.
                    foreach ($row as $col => $value) {
                        $key = preg_replace('/[^a-z]/u', '', mb_strtolower(trim((string)$value)));
                        if ($key === 'voornaam') $headers['first_name'] = $col;
                        if ($key === 'naam' || $key === 'familienaam') $headers['last_name'] = $col;
                    }
                }
                $headerRow = $index;
                break;
            }
        }
        if ($headers === null) {
            throw ValidationException::withMessages([
                'file' => 'De noodzakelijke DKO3-kolommen ontbreken: '.implode(', ', array_keys($aliases)).'.',
            ]);
        }
        $rows = [];
        $errors = [];
        $seen = [];
        foreach (array_slice($raw, $headerRow + 1, null, true) as $index => $values) {
            $item = [];
            foreach ($headers as $field => $col) $item[$field] = trim((string) ($values[$col] ?? ''));
            if (count(array_filter($item, static fn ($v) => $v !== '')) === 0) continue;
            if (in_array('', $item, true) || max(array_map('mb_strlen', $item)) > 200) {
                $errors[] = 'Rij '.($index + 1).': onvolledige of ongeldige gegevens.';
                continue;
            }
            if ($type === 'domains') {
                if (! preg_match('/^[0-9]{1,32}$/D', $item['number']) ||
                    ! preg_match('/^(.+?)\\s*\\(([A-Za-z]{2,8})\\)$/u', $item['domain'], $matches)) {
                    $errors[] = 'Rij '.($index + 1).': ongeldig stamnummer of domein (verwacht: Muziek (Mu)).';
                    continue;
                }
                if (($item['first_name'] ?? '') !== '' && mb_strlen($item['first_name']) > 150 ||
                    ($item['last_name'] ?? '') !== '' && mb_strlen($item['last_name']) > 150) {
                    $errors[] = 'Rij '.($index + 1).': leerlingnaam is te lang.';
                    continue;
                }
                $item['domain_name'] = trim($matches[1]);
                $item['domain_code'] = $matches[2];
                $key = $item['number'].'|'.mb_strtolower($item['domain_code']);
            } else {
                if (! preg_match('/^(.*?),\\s*(.+)$/u', $item['student'])) {
                    $errors[] = 'Rij '.($index + 1).': leerlingnaam moet Familienaam, Voornaam zijn.';
                    continue;
                }
                $key = implode('|', array_map(static fn ($v) => mb_strtolower(trim($v)),
                    [$item['student'], $item['subject'], $item['grade'], $item['location'], $item['teacher']]));
            }
            if (isset($seen[$key]) && !($type === 'subjects' && $preserveSubjectDuplicates)) {
                // Identieke exportregels zijn geen afzonderlijke inschrijvingen.
                continue;
            }
            $seen[$key] = true;
            $item['line'] = $index + 1;
            $rows[] = $item;
        }
        if (! $rows) $errors[] = 'Geen geldige gegevens gevonden.';
        return ['rows' => $rows, 'errors' => array_slice($errors, 0, 30),
                'total_errors' => count($errors)];
    }

    /** DKO3 custom worklist: one row per pupil and lesson. Keep identifiers as strings. */
    private static function lessonRows(array $raw,int $headerIndex,array $keys): array
    {
        $required=['stamnummer'=>'number','naam'=>'last_name','voornaam'=>'first_name','persoonid'=>'person_id',
            'domein'=>'domain','vaknaam'=>'subject','vakofficilenaam'=>'official_subject','vakcode'=>'subject_code',
            'graadleerjaar'=>'grade','lesid'=>'lesson_id','vestigingsplaats'=>'location','lesmomenten'=>'schedule','klasleerkracht'=>'teacher'];
        $optional=['benamingles'=>'lesson_name','lokaal'=>'room','alleleerkrachtenzonderinterims'=>'teachers_regular',
            'alleleerkrachtenmetinterims'=>'teachers_current','sectie'=>'section','optie'=>'option','leertraject'=>'trajectory',
            'studierichting'=>'program','administratievegroepcode'=>'administrative_code','uitschrijvingdatum'=>'withdrawal_date',
            'inschrijvingdatum'=>'enrollment_date','graad'=>'grade_label','leerjaar'=>'year_number','graadleerjaarsectie'=>'grade_section',
            'alternatieveleercontext'=>'alternative_context','administratievegroepnaam'=>'administrative_name',
            'administratievegroepofficilenaam'=>'administrative_official','inschrijvingeindegraad'=>'end_of_grade'];
        // Some installations preserve the accented letter in the normalized official-name header differently.
        foreach(['vakofficiele naam','vakofficielenaam'] as $alias) {
            if (in_array($alias,$keys,true)) $keys[array_search($alias,$keys,true)]='vakofficilenaam';
        }
        foreach($required as $key=>$field) if (!in_array($key,$keys,true))
            throw ValidationException::withMessages(['file'=>'Vereiste kolom ontbreekt in de lessenwerklijst: '.$key.'. Kies één lijn per les.']);
        $headers=array_flip($keys);$rows=[];$errors=[];$seen=[];$identities=[];$personIds=[];$lessons=[];$subjects=[];
        foreach(array_slice($raw,$headerIndex+1,null,true) as $index=>$values) {
            $item=[];
            foreach($required+$optional as $key=>$field) $item[$field]=trim((string)($values[$headers[$key]??-1]??''));
            if (!array_filter($item,fn($v)=>$v!=='')) continue;
            $line=$index+1;$item['grade']=strtoupper($item['grade']);
            // Numeric Excel cells may be serialized using more decimal places.
            if (preg_match('/^([1-4])\.([1-9])0+$/D',$item['grade'],$m)) $item['grade']=$m[1].'.'.$m[2];
            if (array_filter(array_values($required),fn($f)=>$item[$f]==='') ||
                !preg_match('/^[0-9]{1,32}$/D',$item['number']) ||
                !preg_match('/^[0-9]{1,32}$/D',$item['person_id']) ||
                !preg_match('/^[0-9]{1,32}$/D',$item['lesson_id']) ||
                !preg_match('/^[0-9]{1,32}$/D',$item['subject_code']) ||
                !preg_match('/^[1-4CS]\.[1-9]$/D',$item['grade']) ||
                mb_strlen($item['first_name'])>150 || mb_strlen($item['last_name'])>150 ||
                max(array_map('mb_strlen',$item))>1000) {
                $errors[]='Rij '.$line.': ontbrekende of ongeldige les- of identificatiegegevens.';continue;
            }
            if ($item['withdrawal_date']!=='') {
                $errors[]='Rij '.$line.': uitgeschreven inschrijving; exporteer alleen actieve inschrijvingen.';continue;
            }
            $identity=[$item['person_id'],$item['first_name'],$item['last_name']];
            if ((isset($identities[$item['number']])&&$identities[$item['number']]!==$identity) ||
                (isset($personIds[$item['person_id']])&&$personIds[$item['person_id']]!==$item['number'])) {
                $errors[]='Rij '.$line.': tegenstrijdige leerlingidentiteit.';continue;
            }
            $identities[$item['number']]=$identity;$personIds[$item['person_id']]=$item['number'];
            $metadata=array_intersect_key($item,array_flip(['domain','location','lesson_name','room','schedule','teacher','teachers_regular','teachers_current']));
            if (isset($lessons[$item['lesson_id']])&&$lessons[$item['lesson_id']]!==$metadata) {
                $errors[]='Rij '.$line.': tegenstrijdige lesgegevens voor hetzelfde les-ID.';continue;
            }
            $lessons[$item['lesson_id']]=$metadata;
            $subjectMeta=[$item['domain'],$item['subject'],$item['official_subject']];
            if (isset($subjects[$item['subject_code']])&&$subjects[$item['subject_code']]!==$subjectMeta) {
                $errors[]='Rij '.$line.': tegenstrijdige vakgegevens voor dezelfde vakcode.';continue;
            }
            $subjects[$item['subject_code']]=$subjectMeta;
            $key=implode('|',[$item['number'],$item['lesson_id'],$item['subject_code'],$item['grade']]);
            if (isset($seen[$key])) {
                if ($seen[$key]!==$item) $errors[]='Rij '.$line.': tegenstrijdige dubbele lesinschrijving.';
                continue;
            }
            $seen[$key]=$item;
            $item['student']=$item['last_name'].', '.$item['first_name'];$item['line']=$line;
            $rows[]=$item;
        }
        if (!$rows) $errors[]='Geen geldige lesinschrijvingen gevonden.';
        return ['rows'=>$rows,'errors'=>array_slice($errors,0,30),'total_errors'=>count($errors)];
    }
}
