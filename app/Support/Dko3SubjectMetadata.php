<?php

namespace App\Support;

use App\Models\EducationSubject;
use App\Models\School;

final class Dko3SubjectMetadata
{
    /** Preserve the complete source name; only interpret recognizable music naming patterns. */
    public static function describe(string $official,string $domain): array
    {
        $parts=array_map('trim',explode(':',trim($official)));
        $category=$parts[0]??'';
        $style=null;$instrument=null;
        if (mb_strtolower(trim($domain))==='muziek') {
            $styles=['klassiek'=>'Klassiek','jpr'=>'JPR','jazz-pop-rock'=>'Jazz-pop-rock','jazz pop rock'=>'Jazz-pop-rock','jazz, pop en rock'=>'Jazz-pop-rock','oude muziek'=>'Oude muziek','folk'=>'Folk','wereldmuziek'=>'Wereldmuziek'];
            $style=$styles[mb_strtolower($parts[1]??'')]??null;
            if ($style!==null && count($parts)===3 && in_array(mb_strtolower($category),['instrument','begeleidingspraktijk'],true)) {
                $instrument=$parts[2]?:null;
            }
        }
        $bounded=fn($value)=>$value!==null && $value!=='' && mb_strlen($value)<=150?$value:null;
        return ['subject_category'=>$bounded($category),'music_style'=>$bounded($style),'instrument_name'=>$bounded($instrument)];
    }

    /** Source identity is separate from locally maintained names and classification fields. */
    public static function fill(School $school,EducationSubject $subject,array $row): void
    {
        if ((int)$subject->school_id!==(int)$school->id || !isset($row['subject_code'],$row['official_subject'])) return;
        $code=(string)$row['subject_code'];
        // Do not replace metadata of a different previously confirmed source identity.
        if ($subject->dko3_subject_code!==null && (string)$subject->dko3_subject_code!==$code) return;
        $values=['dko3_subject_code'=>$code,'dko3_official_name'=>$row['official_subject']];
        foreach(self::describe($row['official_subject'],$row['domain']??'') as $field=>$value) {
            if ($value!==null && blank($subject->$field)) $values[$field]=$value;
        }
        $subject->fill($values);
        if ($subject->isDirty()) {
            $subject->save();
            AccessAudit::record('education.subject.dko3_metadata.updated',$school,null,['subject_id'=>$subject->id]);
        }
    }
}
