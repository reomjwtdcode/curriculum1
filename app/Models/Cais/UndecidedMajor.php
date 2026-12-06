<?php

namespace App\Models\Cais;

/**
 * For one program (course_id): the major whose curriculum students without a major follow until they choose one.
 * Set by the Super Admin on the "Students without a major" page; no row means they get no curriculum.
 */
class UndecidedMajor extends CaisModel
{
    protected $table = 'curriculum_undecided_majors';

    public $timestamps = true;

    protected $fillable = ['course_id', 'major_id', 'set_by'];

    protected $casts = ['course_id' => 'integer', 'major_id' => 'integer'];
}
