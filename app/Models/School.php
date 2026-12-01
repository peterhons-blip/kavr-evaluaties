<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;

class School extends Model
{
    protected static function booted(): void
    {
        static::created(function (self $school) {
            // Nieuwe academies krijgen dezelfde zes algemene kerncompetenties.
            // Leerdoelen blijven volledig per academie beheerd.
            if (! \Illuminate\Support\Facades\Schema::hasTable('core_competencies')) {
                return;
            }
            foreach ([
                '1.0'=>'Individuele gedrevenheid tonen',
                '2.0'=>'Creëren en innoveren / kunstenaar',
                '3.0'=>'Vakdeskundigheid inzetten',
                '4.0'=>'Onderzoeken',
                '5.0'=>'Relaties bouwen en samenwerken',
                '6.0'=>'Presenteren',
            ] as $code=>$name) {
                \App\Models\CoreCompetency::firstOrCreate(
                    ['school_id'=>$school->id,'code'=>$code],
                    ['name'=>$name,'sort_order'=>(int)$code,'is_active'=>true]
                );
            }
        });
    }

    protected $fillable = [
        'name',
        'code',
        'slug',
        'institution_number',
        'email',
        'phone',
        'website',
        'street',
        'postal_code',
        'city',
        'country_code',
        'director_name',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * Gebruikers die aan deze school gekoppeld zijn.
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'school_user')
            ->withPivot(['role', 'is_active', 'dko3_hidden_at'])
            ->withTimestamps();
    }

    /**
     * Huisstijl en instellingen van deze school.
     */
    public function settings(): HasOne
    {
        return $this->hasOne(SchoolSetting::class);
    }

    /**
     * Vestigingsplaatsen die bij deze school horen.
     */
    public function locations(): HasMany
    {
        return $this->hasMany(SchoolLocation::class);
    }
    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function roles(): HasMany
    {
        return $this->hasMany(SchoolRole::class);
    }
}
