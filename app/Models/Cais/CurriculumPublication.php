<?php

namespace App\Models\Cais;

use App\Models\Cais\Concerns\CanBeRemoved;
use App\Models\Cais\Concerns\StoresRecordFieldsInColumns;
use App\Services\Curriculum\Approval\ApprovalStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CurriculumPublication extends CaisModel
{
    use CanBeRemoved;
    use StoresRecordFieldsInColumns;

    protected $table = 'curriculum_publications';

    protected $primaryKey = 'id';

    public $timestamps = true;

    protected $fillable = ['record_id', 'record_hash', 'curriculum_id', 'course_id', 'major_id', 'source_record', 'subject_ids'];

    protected $casts = ['source_record' => 'array', 'subject_ids' => 'array', 'version' => 'integer'];

    /** The CAIS curriculum row (tbl_curriculum) that this approved version created. */
    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class, 'curriculum_id');
    }

    /** Whether this version is official (see ApprovalStatus::isOfficialVersion for the rule). */
    public function isOfficialVersion(): bool
    {
        return ApprovalStatus::isOfficialVersion($this->record());
    }

    /**
     * The official versions of one curriculum series that are not removed.
     * The series_id column is always filled (a series' first version uses its own record ID).
     *
     * @return Collection<int, self>
     */
    public static function officialVersions(int $courseId, string $seriesId): Collection
    {
        return static::where('course_id', $courseId)
            ->where('series_id', $seriesId)
            ->notRemoved()
            ->get()
            ->filter(fn (self $publication) => $publication->isOfficialVersion())
            ->values();
    }
}
