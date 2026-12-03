<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Dko3SubjectImportDraft extends Model
{
    protected $fillable=['school_id','user_id','school_year','stage','revision','payload','status'];

    protected function casts(): array
    {
        return ['payload'=>'encrypted:array','stage'=>'integer','revision'=>'integer'];
    }
}
