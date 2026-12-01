<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LearningGoal extends Model
{
    protected $fillable = [
        'school_id','core_competency_id','description','education_domain_id',
        'grade_code','education_subject_id','evaluation_type','source','sort_order','is_active',
    ];
    protected function casts(): array { return ['is_active'=>'boolean']; }
    public function competency(): BelongsTo { return $this->belongsTo(CoreCompetency::class,'core_competency_id'); }
    public function domain(): BelongsTo { return $this->belongsTo(EducationDomain::class,'education_domain_id'); }
    public function subject(): BelongsTo { return $this->belongsTo(EducationSubject::class,'education_subject_id'); }
}
