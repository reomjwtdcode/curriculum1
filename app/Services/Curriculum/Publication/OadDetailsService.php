<?php

namespace App\Services\Curriculum\Publication;

use App\Models\Cais\CurriculumPublication;
use App\Models\Cais\OadDetail;
use App\Services\Curriculum\Validation\CurriculumId;
use Illuminate\Support\Facades\Gate;

/** OAD details (BOR Resolution No. and form code) belong to one approved version, i.e. one publication. */
class OadDetailsService
{
    /** Saves OAD's BOR Resolution No. and form code for one approved curriculum version. */
    public function save(string $id, ?string $bor, ?string $formCode, string $actorId): void
    {
        abort_unless(preg_match(CurriculumId::REGEX, $id), 404);
        $publication = CurriculumPublication::where('record_id', $id)->notRemoved()->first();
        abort_unless($publication, 404);
        Gate::authorize('manage-oad-details', [$publication->record()]);
        OadDetail::updateOrCreate(
            ['record_id' => $id],
            ['bor_resolution' => $bor, 'form_code' => $formCode, 'updated_by' => $actorId],
        );
    }
}
