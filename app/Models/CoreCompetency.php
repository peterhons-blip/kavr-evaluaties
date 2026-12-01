<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CoreCompetency extends Model
{
    protected $fillable = ['school_id','code','name','description','sort_order','is_active'];

    protected function casts(): array { return ['is_active'=>'boolean']; }

    public function goals(): HasMany
    {
        return $this->hasMany(LearningGoal::class, 'core_competency_id');
    }
}
