<?php

namespace Tests\Feature;

use App\Models\Cais\CurriculumPublication;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\PublishesApprovedCurricula;
use Tests\TestCase;

/**
 * "Official version" = approved, or approved and later reset to draft by Admin (it keeps its version number).
 * Used to number the next version, to check a proposal is based on the latest version, and to hide
 * replaced legacy drafts.
 */
class OfficialVersionsTest extends TestCase
{
    use PublishesApprovedCurricula;

    private function publication(string $id): CurriculumPublication
    {
        return CurriculumPublication::where('record_id', $id)->firstOrFail();
    }

    /** Puts a published row into another series with a given version (database only, for the query tests). */
    private function moveToSeries(string $id, string $series, int $version): void
    {
        $this->publication($id)->forceFill(['series_id' => $series, 'version' => $version])->saveQuietly();
    }

    public function test_approved_and_reset_versions_are_official_but_plain_drafts_are_not(): void
    {
        Storage::fake('local');
        $approved = $this->publishApproved([$this->bsitRow()]);
        $reset = $this->publishApproved([$this->bsitRow(['code' => 'IT 1101'])]);
        $draft = $this->publishApproved([$this->bsitRow(['code' => 'IT 1102'])]);
        $this->changeSavedRecord($reset, ['approval_status' => 'draft', 'approval_reset_at' => now()->toIso8601String()]);
        $this->changeSavedRecord($draft, ['approval_status' => 'draft']);

        $this->assertTrue($this->publication($approved)->isOfficialVersion());
        $this->assertTrue($this->publication($reset)->isOfficialVersion());
        $this->assertFalse($this->publication($draft)->isOfficialVersion());
    }

    public function test_revising_an_older_version_is_refused_while_a_newer_official_version_exists(): void
    {
        Storage::fake('local');
        $v1 = $this->publishApproved([$this->bsitRow()]);
        $v2 = $this->publishApproved([$this->bsitRow(['code' => 'IT 1101'])]);
        $this->moveToSeries($v2, $v1, 2);
        $this->withCredentials(); // send the session cookie with JSON requests, so the form token matches
        $editor = auth()->user();
        foreach (['curricula.revise-approved', 'curricula.view-approved'] as $permission) {
            $editor->givePermissionTo(\App\Models\Permission::findOrCreate($permission, 'web'));
        }
        $revise = function () use ($v1) {
            $page = $this->get('/curricula/'.$v1.'/edit')->assertOk();
            $this->withCookie(config('session.cookie'), session()->getId());
            $rows = $page->viewData('revision')['subjects'];
            $rows[0]['title'] = 'Computing and Society (revised)'; // a real change, so only the version rule can refuse it

            return $this->postJson('/curricula/'.$v1.'/revisions', [
                'draftToken' => $page->viewData('draftToken'), 'title' => $page->viewData('revision')['label'],
                'effectiveYear' => $page->viewData('revision')['effective_year'],
                'rows' => $rows, 'reviewed' => true,
            ]);
        };

        // V2 approved: official, so editing V1 is refused.
        $revise()->assertUnprocessable()->assertJsonFragment(['A newer approved version exists. Open it before proposing changes.']);
        // V2 reset to draft by Admin: still official (keeps its number), still refused.
        $this->changeSavedRecord($v2, ['approval_status' => 'draft', 'approval_reset_at' => now()->toIso8601String()]);
        $revise()->assertUnprocessable()->assertJsonFragment(['A newer approved version exists. Open it before proposing changes.']);
        // V2 removed: no longer counts, so the revision is accepted as a new proposal.
        $this->publication($v2)->forceFill(['removed_at' => now()])->saveQuietly();
        $revise()->assertOk();
    }

    public function test_official_versions_lists_only_this_series_not_removed_and_official(): void
    {
        Storage::fake('local');
        $v1 = $this->publishApproved([$this->bsitRow()]);
        $v2 = $this->publishApproved([$this->bsitRow(['code' => 'IT 1101'])]);
        $resetV3 = $this->publishApproved([$this->bsitRow(['code' => 'IT 1102'])]);
        $draftV4 = $this->publishApproved([$this->bsitRow(['code' => 'IT 1103'])]);
        $removedV5 = $this->publishApproved([$this->bsitRow(['code' => 'IT 1104'])]);
        $otherSeries = $this->publishApproved([$this->bsitRow(['code' => 'IT 1105'])]);
        foreach ([$v2 => 2, $resetV3 => 3, $draftV4 => 4, $removedV5 => 5] as $id => $version) {
            $this->moveToSeries($id, $v1, $version);
        }
        $this->changeSavedRecord($resetV3, ['approval_status' => 'draft', 'approval_reset_at' => now()->toIso8601String()]);
        $this->changeSavedRecord($draftV4, ['approval_status' => 'draft']);
        $this->publication($removedV5)->forceFill(['removed_at' => now()])->saveQuietly();
        $course = (int) $this->publication($v1)->course_id;

        $official = CurriculumPublication::officialVersions($course, $v1);

        $this->assertEqualsCanonicalizing([$v1, $v2, $resetV3], $official->pluck('record_id')->all());
        $this->assertSame(3, $official->max(fn ($publication) => (int) $publication->version));
        $this->assertSame([$otherSeries], CurriculumPublication::officialVersions($course, $otherSeries)->pluck('record_id')->all());
    }
}
