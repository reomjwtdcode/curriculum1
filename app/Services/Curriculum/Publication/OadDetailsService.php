<?php

namespace App\Services\Curriculum\Publication;

use App\Models\Cais\OadDetail;
use App\Services\Curriculum\Approval\ApprovalStatus;
use App\Services\Curriculum\Catalog\Snapshots;
use App\Services\Curriculum\ChangeLog\ChangeLog;
use App\Services\Curriculum\Validation\CurriculumId;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * OAD details belong to one curriculum version (record ID), from Waiting for CHED on. The approved version keeps
 * its proposal's record ID, so details saved while Waiting for CHED stay with it.
 */
class OadDetailsService
{
    /** Saved values and their names in the change log. */
    private const LABELS = [
        'bor_resolution' => 'BOR Resolution No.',
        'form_code' => 'Form code',
        'ched_noted_on' => 'Date CHED noted the contents',
    ];

    public function __construct(
        private readonly ChangeLog $changeLog,
        private readonly Snapshots $snapshots,
    ) {
    }

    /**
     * Saves OAD's details for one curriculum version (logged when they change).
     *
     * @param array{bor_resolution?: ?string, form_code?: ?string, ched_noted_on?: ?string} $values a missing key
     *        leaves that value unchanged; ched_noted_on (Y-m-d) only on an approved version
     */
    public function save(string $id, array $values, string $actorId): void
    {
        abort_unless(preg_match(CurriculumId::REGEX, $id), 404);
        $row = $this->snapshots->find($id);
        $record = $row->record();
        Gate::authorize('manage-oad-details', [$record]);
        $values = Arr::only($values, array_keys(self::LABELS));
        if (array_key_exists('ched_noted_on', $values) && ApprovalStatus::of($record) !== ApprovalStatus::APPROVED) {
            if ($values['ched_noted_on'] !== null) {
                throw ValidationException::withMessages(['ched_noted_on' => 'The CHED date can only be set on an approved curriculum.']);
            }
            unset($values['ched_noted_on']);
        }
        DB::connection(config('curriculum.connection'))->transaction(function () use ($row, $values, $actorId) {
            $before = OadDetail::forDisplay(OadDetail::where('record_id', $row->record_id)->lockForUpdate()->first());
            $fields = [];
            foreach ($values as $key => $value) {
                if ($before[$key] !== $value) {
                    $fields[self::LABELS[$key]] = [$before[$key], $value];
                }
            }
            OadDetail::updateOrCreate(['record_id' => $row->record_id], [...$values, 'updated_by' => $actorId]);
            if ($fields !== []) {
                $this->changeLog->add($row, $actorId, ChangeLog::OAD_DETAILS, ['fields' => $fields]);
            }
        });
    }

    /** Copies the details of a returned older curriculum to the proposal that holds its corrections. */
    public function copy(string $fromId, string $toId): void
    {
        $detail = OadDetail::where('record_id', $fromId)->first();
        if ($detail) {
            OadDetail::updateOrCreate(
                ['record_id' => $toId],
                Arr::only($detail->getAttributes(), ['bor_resolution', 'form_code', 'ched_noted_on', 'updated_by']),
            );
        }
    }
}
