<?php

namespace App\Services\Curriculum\Import;

use App\Data\Curriculum\ChecklistSubmission;
use App\Data\Curriculum\PdfExtraction;
use App\Exceptions\CurriculumOperationFailed;
use App\Models\Curriculum\WorkingDraft;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Called after the import-curricula route Gate. The program access check (403) runs once inside the store
 * (ImportStore::preview, ProposalStore::stage); validation errors and HTTP errors such as that 403 pass
 * through unchanged, and only unexpected failures become the generic "could not be saved" message.
 */
class EntryService
{
    public function __construct(
        private readonly ImportStore $store,
        private readonly ManualDraftIdentity $identity,
    ) {
    }

    /** Reads an uploaded PDF into reviewable rows; unexpected failures become a safe, retryable message. */
    public function extract(PdfExtraction $extraction): array
    {
        try {
            return $this->store->preview($extraction->pdf, $extraction->metadata, $extraction->owner);
        } catch (ValidationException|HttpExceptionInterface $exception) {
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

    /** Saves a manual entry as a draft proposal and deletes the working draft it came from. */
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
                $actor,
                $submission->semesterNotes ?? [],
            );
            if ($workingDraftId !== null) {
                WorkingDraft::ownedBy($actor)->whereKey($workingDraftId)->delete();
            }

            return $id;
        } catch (ValidationException|HttpExceptionInterface $exception) {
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

    /** Saves a reviewed PDF import as a draft proposal. */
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
                notes: $submission->semesterNotes ?? [],
            );

            return $id;
        } catch (ValidationException|HttpExceptionInterface $exception) {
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
