<?php

namespace Tests\Unit;

use App\Data\Curriculum\CurriculumRecord;
use PHPUnit\Framework\TestCase;

/** Cleanup Step 8 item 3: the typed curriculum record DTO. */
class CurriculumRecordTest extends TestCase
{
    private const ID = 'manual-aaaa';

    public function test_a_full_record_round_trips_unchanged(): void
    {
        $record = [
            'id' => self::ID, 'program_id' => 'bachelor-of-science-in-agriculture', 'approval_status' => 'submitted',
            'version' => 2, 'series_id' => 'manual-bbbb', 'is_proposal' => true, 'proposal_owner_id' => '7',
            'removed_at' => '2026-11-01T00:00:00+08:00', 'label' => 'Curriculum',
            'subjects' => [['code' => 'AGRI 1100', 'units' => '3']], 'approval_history' => [],
        ];
        $dto = CurriculumRecord::fromArray($record);

        $this->assertSame(
            [self::ID, 'bachelor-of-science-in-agriculture', 'submitted', 2, 'manual-bbbb', true, '7', '2026-11-01T00:00:00+08:00'],
            [$dto->id, $dto->programId, $dto->status, $dto->version, $dto->seriesId, $dto->isProposal, $dto->proposalOwnerId, $dto->removedAt],
        );
        // The untyped fields are kept as they were.
        $this->assertSame(['label' => 'Curriculum', 'subjects' => [['code' => 'AGRI 1100', 'units' => '3']], 'approval_history' => []], $dto->data);
        $this->assertSameIgnoringKeyOrder($record, $dto->toArray());
    }

    public function test_missing_fields_get_the_defaults_the_code_has_always_used(): void
    {
        $dto = CurriculumRecord::fromArray(['id' => self::ID, 'label' => 'Bare record']);

        $this->assertNull($dto->programId);
        $this->assertSame('draft', $dto->status);
        $this->assertNull($dto->version);
        $this->assertSame(self::ID, $dto->seriesId); // A curriculum starts its own series.
        $this->assertFalse($dto->isProposal);
        $this->assertNull($dto->proposalOwnerId);
        $this->assertNull($dto->removedAt);
        // Like record(): no series_id key when the series is the record's own ID.
        $this->assertArrayNotHasKey('series_id', $dto->toArray());
        $this->assertSame('draft', $dto->toArray()['approval_status']);
    }

    public function test_values_are_converted_to_their_types(): void
    {
        $dto = CurriculumRecord::fromArray([
            'id' => self::ID, 'program_id' => 'x', 'version' => '2', 'is_proposal' => 1, 'proposal_owner_id' => 7,
            'approval_status' => 'approved', 'removed_at' => '',
        ]);

        $this->assertSame(2, $dto->version);
        $this->assertTrue($dto->isProposal);
        $this->assertSame('7', $dto->proposalOwnerId);
        $this->assertNull($dto->removedAt, 'An empty removed_at means "not removed", as before.');
        $this->assertNull(CurriculumRecord::fromArray(['id' => self::ID, 'version' => null])->version);
    }

    public function test_from_accepts_either_form(): void
    {
        $dto = CurriculumRecord::fromArray(['id' => self::ID]);

        $this->assertSame($dto, CurriculumRecord::from($dto));
        $this->assertEquals($dto, CurriculumRecord::from(['id' => self::ID]));
    }

    private function assertSameIgnoringKeyOrder(array $expected, array $actual): void
    {
        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
    }
}
