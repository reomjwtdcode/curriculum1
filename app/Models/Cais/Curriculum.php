<?php

namespace App\Models\Cais;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Curriculum extends CaisModel
{
    protected $table = 'tbl_curriculum';

    protected $primaryKey = 'id';

    public $timestamps = true;

    protected $fillable = ['code', 'approved_date'];

    /** The subject rows (tbl_subjects) of this CAIS curriculum. */
    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class, 'curriculum_id');
    }

    /** The version mappings (curriculum_versions) of this CAIS curriculum. */
    public function versions(): HasMany
    {
        return $this->hasMany(CurriculumVersion::class, 'curriculum_id');
    }
}
