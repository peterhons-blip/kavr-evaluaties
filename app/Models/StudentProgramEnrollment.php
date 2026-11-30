<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentProgramEnrollment extends Model
{
    protected $fillable=['school_id','student_school_year_id','education_grade_year_id','is_active'];
    protected function casts(): array { return ['is_active'=>'boolean']; }
    public function schoolYear(): BelongsTo {
        return $this->belongsTo(StudentSchoolYear::class,'student_school_year_id');
    }
    public function gradeYear(): BelongsTo {
        return $this->belongsTo(EducationGradeYear::class,'education_grade_year_id');
    }
}
