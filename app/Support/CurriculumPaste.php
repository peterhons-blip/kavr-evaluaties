<?php
namespace App\Support;

use Illuminate\Validation\ValidationException;

final class CurriculumPaste
{
    private static function fail(string $message): never {
        throw ValidationException::withMessages(['text'=>$message]);
    }
    /** Numbered Word paragraphs, including wrapped lines. References belong only at the end. */
    public static function parse(string $text,bool $sentences): array {
        $items=[];$current=null;
        foreach(preg_split('/\R/u',str_replace("\xc2\xa0",' ',$text))?:[] as $line){
            $line=trim($line);if($line==='')continue;
            if(preg_match('/^([1-9][0-9]{0,3})(?:[.)])?\s+(.+)$/u',$line,$m)){
                $number=(int)$m[1];if(isset($items[$number]))self::fail('Nummer '.$number.' komt meermaals voor in deze tekst.');
                $current=$number;$items[$number]=trim($m[2]);
            }elseif($current!==null){$items[$current].=' '.$line;}
            else self::fail('Begin elk doel of elke rapportzin met een nummer.');
        }
        if(!$items || count($items)>100)self::fail('Plak 1 tot 100 genummerde regels per kerncompetentie.');
        $result=[];
        foreach($items as $number=>$description){
            $references=[];
            if($sentences){
                if(!preg_match('/\(\s*([1-9][0-9]{0,3}(?:\s*[,;]\s*[1-9][0-9]{0,3})*)\s*\)\s*$/u',$description,$m))
                    self::fail('Rapportzin '.$number.' mist een geldige verwijzing aan het einde, bijvoorbeeld (1, 2).');
                $references=array_values(array_unique(array_map('intval',preg_split('/\s*[,;]\s*/',$m[1]))));sort($references,SORT_NUMERIC);
                $description=trim(substr($description,0,-strlen($m[0])));
            }
            if($description==='' || mb_strlen($description)>3000)self::fail('Nummer '.$number.': tekst ontbreekt of is langer dan 3.000 tekens.');
            $result[]=compact('number','description','references');
        }
        return $result;
    }
}
