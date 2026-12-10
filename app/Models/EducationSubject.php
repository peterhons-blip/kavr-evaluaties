<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EducationSubject extends Model
{
    protected $fillable = ['school_id', 'education_domain_id', 'education_option_id', 'option_name', 'name', 'code', 'discipline', 'dko3_subject_code', 'dko3_official_name', 'subject_category', 'music_style', 'instrument_name', 'evaluation_type', 'is_active'];
    protected function casts(): array { return ['is_active' => 'boolean']; }
    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function domain(): BelongsTo { return $this->belongsTo(EducationDomain::class, 'education_domain_id'); }
    public function option(): BelongsTo { return $this->belongsTo(EducationOption::class, 'education_option_id'); }
}
