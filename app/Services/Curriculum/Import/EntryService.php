<?php

namespace App\Services\Curriculum\Import;

use App\Data\Curriculum\ChecklistSubmission;
use App\Data\Curriculum\PdfExtraction;
use App\Exceptions\CurriculumOperationFailed;
use App\Models\Curriculum\WorkingDraft;
use App\Models\User;
use App\Services\Curriculum\Draft\ProposalStore;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Called after the import-curricula route Gate; the store rechecks domain rules. */
class EntryService
{
    public function __construct(
        private readonly ImportStore $store,
        private readonly ManualDraftIdentity $identity,
        private readonly ProposalStore $proposals,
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
            $id = $this->store->saveManual(
                $token,
                $submission->owner,
                $submission->metadata,
                $submission->rows,
                $submission->programOutcomes ?? [],
                $submission->programObjectives ?? [],
                $submission->curriculumMap ?? [],
            );
            $this->stageProposalIfEnabled($id);
            if ($workingDraftId !== null) {
                WorkingDraft::ownedBy($actor)->whereKey($workingDraftId)->delete();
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

    private function stageProposalIfEnabled(string $id, bool $unfinished = false): void
    {
        if (config('curriculum_publication.catalog')) {
            $this->proposals->stage($id, auth()->user(), $unfinished);
        }
    }

    public function saveImport(ChecklistSubmission $submission, bool $unfinished = false): string
    {
        try {
            $id = $this->store->save(
                $submission->draftToken,
                $submission->owner,
                $submission->rows,
                $unfinished,
                $submission->programOutcomes ?? [],
                $submission->programObjectives ?? [],
                $submission->curriculumMap ?? [],
            );
            $this->stageProposalIfEnabled($id, $unfinished);

            return $id;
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
