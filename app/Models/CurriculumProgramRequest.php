<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CurriculumProgramRequest extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id', 'user_id', 'college_key', 'name', 'major_name', 'identity_hash',
        'status', 'edit_count', 'returned_edit_count', 'remarks', 'history',
        'course_id', 'major_id', 'mapping_database',
    ];

    protected $casts = ['history' => 'array', 'edit_count' => 'integer', 'returned_edit_count' => 'integer'];

    public function getConnectionName()
    {
        return config('curriculum_access.connection') ?: parent::getConnectionName();
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', 'approved');
    }

    public function programKey(): string
    {
        return 'program-'.$this->id;
    }

    public function referenceEntries(): array
    {
        $base = [
            'id' => $this->programKey(), 'college_id' => $this->college_key, 'name' => $this->name,
            'base_program_id' => $this->programKey(), 'base_program_name' => $this->name,
            'major_name' => null, 'program_request_id' => $this->id,
        ];

        return $this->major_name === null ? [$base] : [
            $base,
            [...$base, 'id' => $base['id'].'-major', 'name' => $this->name.' - '.$this->major_name,
                'major_name' => $this->major_name],
        ];
    }
}
