<?php

namespace App\Support;

use Illuminate\Support\Collection;

final class SubjectGradeYears
{
    /** Domain configuration sets the maximum possible years, not the actual subject offering. */
    public static function codes(Collection $grades): array
    {
        $codes=[];
        foreach ($grades as $grade) {
            if (!$grade->is_active || !preg_match('/^[1-4CS]$/D',$grade->grade_code)) continue;
            $max=min(9,max((int)$grade->years_youth,(int)$grade->years_adult));
            for ($n=1;$n<=$max;$n++) $codes[]=$grade->grade_code.'.'.$n;
        }
        return $codes;
    }
}
