<?php

namespace App\Models\Cais;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Curriculum extends CaisModel
{
    protected $table = 'tbl_curriculum';

    protected $primaryKey = 'id';

    public $timestamps = true;

    protected $fillable = ['code', 'approved_date'];

    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class, 'curriculum_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(CurriculumVersion::class, 'curriculum_id');
    }
}
