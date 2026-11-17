<?php

namespace App\Services\Curriculum\Publication;

use App\Models\Cais\CurriculumPublication;
use App\Models\Cais\OadDetail;
use App\Services\Curriculum\ChangeLog\ChangeLog;
use App\Services\Curriculum\Validation\CurriculumId;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** OAD details (BOR Resolution No. and form code) belong to one approved version, i.e. one publication. */
class OadDetailsService
{
    public function __construct(private readonly ChangeLog $changeLog)
    {
    }

    /** Saves OAD's BOR Resolution No. and form code for one approved curriculum version (logged when they change). */
    public function save(string $id, ?string $bor, ?string $formCode, string $actorId): void
    {
        abort_unless(preg_match(CurriculumId::REGEX, $id), 404);
        $publication = CurriculumPublication::where('record_id', $id)->notRemoved()->first();
        abort_unless($publication, 404);
        Gate::authorize('manage-oad-details', [$publication->record()]);
        DB::connection(config('curriculum.connection'))->transaction(function () use ($id, $bor, $formCode, $actorId, $publication) {
            $existing = OadDetail::where('record_id', $id)->lockForUpdate()->first();
            $fields = [];
            foreach (['BOR Resolution No.' => [$existing?->bor_resolution, $bor], 'Form code' => [$existing?->form_code, $formCode]] as $label => $values) {
                if ($values[0] !== $values[1]) {
                    $fields[$label] = $values;
                }
            }
            OadDetail::updateOrCreate(
                ['record_id' => $id],
                ['bor_resolution' => $bor, 'form_code' => $formCode, 'updated_by' => $actorId],
            );
            if ($fields !== []) {
                $this->changeLog->add($publication, $actorId, ChangeLog::OAD_DETAILS, ['fields' => $fields]);
            }
        });
    }
}
