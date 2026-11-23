<?php

namespace App\Models\Curriculum;

use App\Models\User;
use App\Services\Curriculum\Approval\ApprovalStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RequestedProgram extends Model
{
    protected $table = 'curriculum_program_requests';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id', 'user_id', 'college_key', 'name', 'major_name', 'identity_hash',
        'status', 'edit_count', 'returned_edit_count', 'remarks', 'history',
        'course_id', 'major_id', 'mapping_database', 'checklist_structure',
    ];

    protected $casts = ['history' => 'array', 'edit_count' => 'integer', 'returned_edit_count' => 'integer'];

    /** The access database connection (config `curriculum_access.connection`) when one is set. */
    public function getConnectionName()
    {
        return config('curriculum_access.connection') ?: parent::getConnectionName();
    }

    /** The Chair who requested the program. */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Only approved program requests. */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', ApprovalStatus::APPROVED);
    }

    /** This request's key in the program lists (`program-<id>`), used like a manifest program ID. */
    public function programKey(): string
    {
        return 'program-'.$this->id;
    }

    /** Its majors, in the order they were entered. */
    public function majors(): HasMany
    {
        return $this->hasMany(ProgramMajor::class, 'program_request_id')->orderBy('position')->orderBy('id');
    }

    /** Its majors as id/name pairs for the program form. */
    public function majorFields(): array
    {
        return $this->majors->map(fn ($major) => ['id' => $major->id, 'name' => $major->name])->all();
    }

    /**
     * Its program-list entries in the manifest's shape: the base program, plus one per major unless majors share one
     * checklist. Every entry carries $departments (its owning department, in the manifest's department shape, or none).
     */
    public function referenceEntries(array $departments = []): array
    {
        $base = [
            'id' => $this->programKey(), 'college_id' => $this->college_key, 'name' => $this->name,
            'base_program_id' => $this->programKey(), 'base_program_name' => $this->name,
            'major_name' => null, 'program_request_id' => $this->id,
            'checklist_structure' => $this->checklist_structure ?? 'separate',
            'specialization_names' => $this->checklist_structure === 'shared' ? $this->majors->pluck('name')->all() : [],
            'departments' => $departments,
        ];

        if ($this->checklist_structure === 'shared') {
            return [$base];
        }

        return [$base, ...$this->majors->map(fn ($major) => [
            ...$base, 'id' => $major->entry_key, 'name' => $this->name.' - '.$major->name,
            'major_name' => $major->name, 'program_major_id' => $major->id,
        ])->all()];
    }
}
