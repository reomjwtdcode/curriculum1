<?php

namespace App\Data\Curriculum;

use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\CurriculumPublication;
use App\Services\Curriculum\Approval\ApprovalStatus;

/**
 * A saved curriculum record with typed fields for the values services decide on (cleanup Step 8 item 3).
 * Everything else (subjects, outcomes, map, history, ...) stays untyped in $data for now.
 *
 * Built from a record array or catalog array (fromArray), or from a saved row (fromModel, through record()).
 * Defaults match how the code has always read the arrays: a missing status means draft (ApprovalStatus::of), a missing series
 * means the record's own ID, and a missing or empty removed_at means "not removed".
 */
final class CurriculumRecord
{
    private const TYPED_KEYS = [
        'id', 'program_id', 'approval_status', 'version', 'series_id', 'is_proposal', 'proposal_owner_id', 'removed_at',
    ];

    /** @param array<string, mixed> $data The other record fields, unchanged. */
    public function __construct(
        public readonly string $id,
        public readonly ?string $programId,
        public readonly string $status,
        public readonly ?int $version,
        public readonly string $seriesId,
        public readonly bool $isProposal,
        public readonly ?string $proposalOwnerId,
        public readonly ?string $removedAt,
        public readonly array $data = [],
    ) {
    }

    /** Builds the typed record from a record array; missing fields get the defaults described above. */
    public static function fromArray(array $record): self
    {
        $id = (string) ($record['id'] ?? '');

        return new self(
            id: $id,
            programId: isset($record['program_id']) ? (string) $record['program_id'] : null,
            status: (string) ApprovalStatus::of($record),
            version: isset($record['version']) ? (int) $record['version'] : null,
            seriesId: (string) ($record['series_id'] ?? $id),
            isProposal: (bool) ($record['is_proposal'] ?? false),
            proposalOwnerId: isset($record['proposal_owner_id']) ? (string) $record['proposal_owner_id'] : null,
            removedAt: empty($record['removed_at']) ? null : (string) $record['removed_at'],
            data: array_diff_key($record, array_flip(self::TYPED_KEYS)),
        );
    }

    /** From a saved row: the same array the rest of the code reads (record(), with the column-stored fields). */
    public static function fromModel(CurriculumProposal|CurriculumPublication $model): self
    {
        return self::fromArray(['id' => $model->record_id, ...$model->record()]);
    }

    /** Accepts either form, so callers can move from arrays to this DTO one at a time. */
    public static function from(self|array $record): self
    {
        return $record instanceof self ? $record : self::fromArray($record);
    }

    /** The record as an array again, with the typed fields in their usual keys. */
    public function toArray(): array
    {
        $record = [
            ...$this->data,
            'id' => $this->id,
            'program_id' => $this->programId,
            'approval_status' => $this->status,
            'version' => $this->version,
            'is_proposal' => $this->isProposal,
        ];
        // Same shape as record(): a curriculum that starts its own series has no series_id key.
        if ($this->seriesId !== $this->id) {
            $record['series_id'] = $this->seriesId;
        }
        if ($this->proposalOwnerId !== null) {
            $record['proposal_owner_id'] = $this->proposalOwnerId;
        }
        if ($this->removedAt !== null) {
            $record['removed_at'] = $this->removedAt;
        }

        return $record;
    }
}
