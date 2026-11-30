<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EducationDomainGrade extends Model
{
    protected $fillable = ['school_id','education_domain_id','grade_code','label',
        'years_youth','years_adult','can_combine_with_fourth','is_active'];
    protected function casts(): array {
        return ['can_combine_with_fourth'=>'boolean','is_active'=>'boolean'];
    }
    public function domain(): BelongsTo {
        return $this->belongsTo(EducationDomain::class,'education_domain_id');
    }
}
