<?php

namespace Tests\Feature;

use App\Models\Cais\CurriculumPublication;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\PublishesApprovedCurricula;
use Tests\TestCase;

/** record() remembers its decoded result, but must always reflect the row's current values. */
class RecordCacheTest extends TestCase
{
    use PublishesApprovedCurricula;

    public function test_record_reflects_every_change_to_the_row(): void
    {
        Storage::fake('local');
        $id = $this->publishApproved([$this->bsitRow()]);
        $publication = CurriculumPublication::where('record_id', $id)->firstOrFail();
        $first = $publication->record();
        $this->assertSame($first, $publication->record());

        $changed = [...$publication->source_record, 'label' => 'Renamed'];
        $publication->source_record = $changed;
        $this->assertSame('Renamed', $publication->record()['label']);

        $publication->status = 'draft';
        $this->assertSame('draft', $publication->record()['approval_status']);
        $publication->version = 7;
        $this->assertSame(7, $publication->record()['version']);
        $publication->series_id = 'manual-'.str_repeat('a', 64);
        $this->assertSame('manual-'.str_repeat('a', 64), $publication->record()['series_id']);
        $publication->program_key = 'another-program';
        $this->assertSame('another-program', $publication->record()['program_id']);
    }

    public function test_changing_the_returned_array_does_not_change_the_next_result(): void
    {
        Storage::fake('local');
        $publication = CurriculumPublication::where('record_id', $this->publishApproved([$this->bsitRow()]))->firstOrFail();
        $record = $publication->record();
        $record['label'] = 'Changed only locally';
        $record['subjects'] = [];
        $this->assertNotSame('Changed only locally', $publication->record()['label']);
        $this->assertNotSame([], $publication->record()['subjects']);
    }
}
