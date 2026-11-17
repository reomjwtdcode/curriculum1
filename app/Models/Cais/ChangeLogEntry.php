<?php

namespace App\Models\Cais;

/**
 * One line of a curriculum's change log (table curriculum_change_log). Rows are only ever added, never edited
 * or deleted by the app. Written through App\Services\Curriculum\ChangeLog\ChangeLog.
 */
class ChangeLogEntry extends CaisModel
{
    public $timestamps = false;

    protected $table = 'curriculum_change_log';

    protected $fillable = [
        'series_id', 'record_id', 'version', 'action', 'actor_id', 'actor_name', 'actor_role', 'details', 'occurred_at',
    ];

    protected $casts = ['details' => 'array', 'version' => 'integer', 'occurred_at' => 'datetime'];
}
