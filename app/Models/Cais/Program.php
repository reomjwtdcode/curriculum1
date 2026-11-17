<?php

namespace App\Models\Cais;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Program extends CaisModel
{
    protected $table = 'tbl_course';

    protected $primaryKey = 'course_id';

    public $timestamps = false;

    protected $fillable = ['college_id', 'course_name', 'course_desc'];

    /** The CAIS majors (tbl_major) of this program. */
    public function majors(): HasMany
    {
        return $this->hasMany(Major::class, 'course_id', 'course_id');
    }
}
