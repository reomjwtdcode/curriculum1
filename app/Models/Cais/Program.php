<?php

namespace App\Models\Cais;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Program extends CaisModel
{
    protected $table = 'tbl_course';

    protected $primaryKey = 'course_id';

    public $timestamps = false;

    protected $fillable = ['college_id', 'course_name', 'course_desc'];

    public function majors(): HasMany
    {
        return $this->hasMany(Major::class, 'course_id', 'course_id');
    }
}
