<?php

namespace App\Services\Curriculum\Import;

use App\Data\Curriculum\ChecklistSubmission;
use App\Data\Curriculum\PdfExtraction;
use App\Exceptions\CurriculumOperationFailed;
use App\Models\CurriculumWorkingDraft;
use App\Models\User;
use App\Services\Curriculum\Draft\CurriculumProposalStore;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Called after the import-curricula route Gate; the store rechecks domain rules. */
class CurriculumEntryService
{
    public function __construct(
        private readonly CurriculumImportStore $store,
        private readonly ManualDraftIdentity $identity,
    ) {
    }

    public function extract(PdfExtraction $extraction): array
    {
        try {
            return $this->store->preview($extraction->pdf, $extraction->metadata, $extraction->owner);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new CurriculumOperationFailed(
                'pdf',
                'The PDF could not be processed. Try again or enter the checklist manually.',
                'Curriculum extraction failed.',
                $exception,
            );
        }
    }

    public function saveManual(ChecklistSubmission $submission, User $actor, ?string $workingDraftId = null): string
    {
        $token = $this->identity->resolve($submission->draftToken, $submission->owner);
        try {
            $id = $this->stageSaved($this->store->saveManual($token, $submission->owner, $submission->metadata, $submission->rows));
            if ($workingDraftId !== null) {
                CurriculumWorkingDraft::ownedBy($actor)->whereKey($workingDraftId)->delete();
            }

            return $id;
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new CurriculumOperationFailed(
                'rows',
                'The curriculum could not be saved. Your entries are still here; try again.',
                'Manual curriculum could not be saved.',
                $exception,
            );
        }
    }

    private function stageSaved(string $id, bool $unfinished = false): string
    {
        if (config('curriculum_publication.catalog')) {
            app(CurriculumProposalStore::class)->stage($id, auth()->user(), $unfinished);
        }

        return $id;
    }

    public function saveImport(ChecklistSubmission $submission, bool $unfinished = false): string
    {
        try {
            return $this->stageSaved($this->store->save($submission->draftToken, $submission->owner, $submission->rows, $unfinished), $unfinished);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new CurriculumOperationFailed(
                'rows',
                'The import could not be saved. Your preview is still available; try again.',
                'Curriculum import could not be saved.',
                $exception,
            );
        }
    }
}
