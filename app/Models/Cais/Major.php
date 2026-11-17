<?php

namespace App\Models\Cais;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Major extends CaisModel
{
    protected $table = 'tbl_major';

    protected $primaryKey = 'major_id';

    public $timestamps = false;

    protected $fillable = ['course_id', 'name'];

    /** The CAIS program (tbl_course) this major belongs to. */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class, 'course_id', 'course_id');
    }
}
