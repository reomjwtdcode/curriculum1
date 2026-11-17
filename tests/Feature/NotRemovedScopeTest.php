<?php

namespace Tests\Feature;

use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\CurriculumPublication;
use App\Services\Curriculum\Import\ImportStore;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Fixtures\PublishesApprovedCurricula;
use Tests\TestCase;

class NotRemovedScopeTest extends TestCase
{
    use PublishesApprovedCurricula;

    public function test_publications_not_removed_excludes_removed_rows(): void
    {
        Storage::fake('local');
        $kept = $this->publishApproved([$this->bsitRow()]);
        $removed = $this->publishApproved([$this->bsitRow(['code' => 'IT 1101'])]);
        CurriculumPublication::where('record_id', $removed)->update(['removed_at' => now()]);

        $this->assertSame([$kept], CurriculumPublication::notRemoved()->pluck('record_id')->all());
    }

    public function test_proposals_not_removed_excludes_removed_rows(): void
    {
        Storage::fake('local');
        $save = fn (string $code) => app(ImportStore::class)->saveManual((string) Str::uuid(), 'owner', [
            'program' => 'bachelor-of-science-in-information-technology',
            'title' => 'Draft '.$code, 'effectiveYear' => '', 'sourceReference' => '',
        ], [$this->bsitRow(['code' => $code])]);
        $kept = $save('IT 1100');
        $removed = $save('IT 1101');
        CurriculumProposal::where('record_id', $removed)->update(['removed_at' => now()]);

        $this->assertSame([$kept], CurriculumProposal::notRemoved()->pluck('record_id')->all());
        $this->assertSame([$kept], CurriculumProposal::open()->pluck('record_id')->all());
    }
}
