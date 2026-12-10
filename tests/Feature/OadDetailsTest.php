<?php

namespace Tests\Feature;

use App\Models\Cais\CurriculumPublication;
use App\Models\Cais\OadDetail;
use App\Services\Curriculum\Access\Roles;
use App\Services\Curriculum\Import\ImportStore;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Fixtures\PublishesApprovedCurricula;
use Tests\TestCase;

class OadDetailsTest extends TestCase
{
    use PublishesApprovedCurricula;

    private const FORM_CODE = 'ACA.OAD.YYY.F.183 (Revision No. 0; August 12, 2024)';

    private string $id;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->id = $this->publishApproved([$this->bsitRow()]);
    }

    private function save(array $values, ?string $id = null): \Illuminate\Testing\TestResponse
    {
        return $this->put('/curricula/'.($id ?? $this->id).'/oad-details', $values);
    }

    /** A proposal Waiting for CHED, saved by the default (assigned) Chair. @return string its record ID */
    private function waitingForChed(): string
    {
        $id = app(ImportStore::class)->saveManual((string) Str::uuid(), 'owner', [
            'program' => 'bachelor-of-science-in-information-technology',
            'title' => 'Waiting for CHED', 'effectiveYear' => '', 'sourceReference' => '',
        ], [$this->bsitRow()]);
        $this->changeSavedRecord($id, ['approval_status' => 'awaiting_ched']);

        return $id;
    }

    public function test_admin_saves_the_bor_number_while_waiting_for_ched(): void
    {
        $id = $this->waitingForChed();
        auth()->user()->syncRoles([Roles::OAD_ADMIN]);
        $this->save(['bor_resolution' => '43-2024', 'form_code' => ''], $id)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('43-2024', OadDetail::where('record_id', $id)->value('bor_resolution'));
        $this->get('/?curriculum='.$id.'&scope=all')->assertOk()->assertSee('/curricula/'.$id.'/oad-details')
            ->assertDontSee('Date CHED noted the contents');
    }

    public function test_admin_cannot_save_details_on_drafts_or_for_approval(): void
    {
        $id = $this->waitingForChed();
        auth()->user()->syncRoles([Roles::OAD_ADMIN]);
        foreach (['draft', 'submitted'] as $status) {
            $this->changeSavedRecord($id, ['approval_status' => $status]);
            $this->save(['bor_resolution' => '43-2024'], $id)->assertForbidden();
        }
        $this->assertSame(0, OadDetail::count());
    }

    public function test_chair_and_oloi_cannot_save_details_while_waiting_for_ched(): void
    {
        $id = $this->waitingForChed();
        foreach ([Roles::CHAIR, Roles::OLOI_APPROVER] as $role) {
            auth()->user()->syncRoles([$role]);
            $this->save(['bor_resolution' => '43-2024'], $id)->assertForbidden();
        }
        $this->assertSame(0, OadDetail::count());
    }

    public function test_admin_corrects_the_ched_date_on_an_approved_version(): void
    {
        auth()->user()->syncRoles([Roles::OAD_ADMIN]);
        $this->save(['bor_resolution' => '43-2024', 'form_code' => self::FORM_CODE, 'ched_noted_on' => '2026-11-20'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('2026-11-20', OadDetail::where('record_id', $this->id)->firstOrFail()->ched_noted_on?->format('Y-m-d'));
        $this->get('/curricula/'.$this->id.'/change-log')->assertOk()->assertSee('Date CHED noted the contents');
        $this->get('/?curriculum='.$this->id)->assertOk()->assertSee('Date CHED noted the contents')
            ->assertSee('value="2026-11-20"', false);
    }

    public function test_ched_date_cannot_be_set_while_waiting_for_ched(): void
    {
        $id = $this->waitingForChed();
        auth()->user()->syncRoles([Roles::OAD_ADMIN]);
        $this->save(['bor_resolution' => '43-2024', 'ched_noted_on' => '2026-11-20'], $id)
            ->assertSessionHasErrors(['ched_noted_on' => 'The CHED date can only be set on an approved curriculum.']);
        $this->assertNull(OadDetail::where('record_id', $id)->value('ched_noted_on'));
    }

    public function test_saving_details_leaves_the_approved_snapshot_unchanged(): void
    {
        $before = CurriculumPublication::where('record_id', $this->id)->firstOrFail();
        auth()->user()->syncRoles([Roles::OAD_ADMIN]);
        $this->save(['bor_resolution' => '43-2024', 'form_code' => self::FORM_CODE, 'ched_noted_on' => '2026-11-20'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $after = CurriculumPublication::where('record_id', $this->id)->firstOrFail();
        $this->assertSame($before->record_hash, $after->record_hash);
        $this->assertSame($before->getRawOriginal('source_record'), $after->getRawOriginal('source_record'));
    }

    public function test_ched_date_must_be_a_valid_date_not_after_today(): void
    {
        auth()->user()->syncRoles([Roles::OAD_ADMIN]);
        $this->save(['bor_resolution' => '43-2024', 'ched_noted_on' => '2026-13-01'])->assertSessionHasErrors('ched_noted_on');
        $this->save(['bor_resolution' => '43-2024', 'ched_noted_on' => now('Asia/Manila')->addDay()->toDateString()])
            ->assertSessionHasErrors(['ched_noted_on' => 'The CHED date cannot be in the future.']);
        $this->assertSame(0, OadDetail::count());
    }

    public function test_ched_date_follows_philippine_time(): void
    {
        // 6:30 PM UTC on Dec 10 is already 2:30 AM on Dec 11 in the Philippines.
        $this->travelTo(Carbon::parse('2026-12-10 18:30:00', 'UTC'));
        auth()->user()->syncRoles([Roles::OAD_ADMIN]);
        $this->get('/?curriculum='.$this->id)->assertOk()
            ->assertSee('id="oad-ched-noted-on" type="date" name="ched_noted_on" max="2026-12-11"', false);
        $this->save(['bor_resolution' => '43-2024', 'ched_noted_on' => '2026-12-12'])
            ->assertSessionHasErrors(['ched_noted_on' => 'The CHED date cannot be in the future.']);
        $this->save(['bor_resolution' => '43-2024', 'form_code' => self::FORM_CODE, 'ched_noted_on' => '2026-12-11'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('2026-12-11', OadDetail::where('record_id', $this->id)->firstOrFail()->ched_noted_on?->format('Y-m-d'));
    }

    public function test_oad_details_move_with_corrections_of_a_returned_older_curriculum(): void
    {
        // An older curriculum (not a proposal) that OLOI returned: its corrections are saved as a new proposal.
        $this->withCredentials();
        $id = $this->publishApproved([$this->bsitRow()]);
        $this->changeSavedRecord($id, ['approval_status' => 'returned']);
        OadDetail::create(['record_id' => $id, 'bor_resolution' => '43-2024', 'form_code' => self::FORM_CODE]);

        $proposalId = $this->saveCorrection($id, 'Computing and Society');

        $this->assertNotSame($id, $proposalId);
        $this->assertSame('43-2024', OadDetail::where('record_id', $proposalId)->value('bor_resolution'));
        $this->assertSame(self::FORM_CODE, OadDetail::where('record_id', $proposalId)->value('form_code'));
    }

    public function test_new_approved_record_shows_pending_status_to_chair_and_admin(): void
    {
        foreach ([Roles::CHAIR, Roles::OAD_ADMIN] as $role) {
            auth()->user()->syncRoles([$role]);
            $this->get('/?curriculum='.$this->id)->assertOk()->assertSee('OAD details pending')
                ->assertSee('Missing: BOR Resolution No.')->assertSee('Missing: form code');
        }
    }

    public function test_admin_saves_details_and_status_becomes_complete(): void
    {
        auth()->user()->syncRoles([Roles::OAD_ADMIN]);
        $this->save(['bor_resolution' => '43-2024', 'form_code' => self::FORM_CODE])->assertRedirect();
        $this->get('/?curriculum='.$this->id)->assertOk()->assertSee('OAD details complete')
            ->assertDontSee('OAD details pending');
        $detail = OadDetail::where('record_id', $this->id)->firstOrFail();
        $this->assertSame('43-2024', $detail->bor_resolution);
        $this->assertSame(self::FORM_CODE, $detail->form_code);
        $this->assertSame((string) auth()->id(), $detail->updated_by);
    }

    public function test_one_value_saved_names_the_other_as_missing(): void
    {
        auth()->user()->syncRoles([Roles::OAD_ADMIN]);
        $this->save(['bor_resolution' => '43-2024', 'form_code' => ''])->assertRedirect();
        $this->get('/?curriculum='.$this->id)->assertSee('OAD details pending')
            ->assertDontSee('Missing: BOR Resolution No.')->assertSee('Missing: form code');
    }

    public function test_whitespace_only_values_save_as_empty_and_stay_pending(): void
    {
        auth()->user()->syncRoles([Roles::OAD_ADMIN]);
        $this->save(['bor_resolution' => '   ', 'form_code' => "  \t "])->assertRedirect();
        $detail = OadDetail::where('record_id', $this->id)->firstOrFail();
        $this->assertNull($detail->bor_resolution);
        $this->assertNull($detail->form_code);
        $this->get('/?curriculum='.$this->id)->assertSee('OAD details pending');
    }

    public function test_too_long_values_are_rejected(): void
    {
        auth()->user()->syncRoles([Roles::OAD_ADMIN]);
        $this->save(['bor_resolution' => str_repeat('9', 101), 'form_code' => 'x'])->assertSessionHasErrors('bor_resolution');
        $this->assertSame(0, OadDetail::count());
    }

    public function test_bor_resolution_accepts_only_a_number_with_an_optional_year(): void
    {
        auth()->user()->syncRoles([Roles::OAD_ADMIN]);
        foreach (['abc', '43a', '43-24', '43/2024', '43 - 2024', '-2024'] as $bad) {
            $this->save(['bor_resolution' => $bad])->assertSessionHasErrors('bor_resolution');
        }
        $this->assertSame(0, OadDetail::count());

        foreach (['43', '43-2024'] as $good) {
            $this->save(['bor_resolution' => $good])->assertSessionHasNoErrors();
            $this->assertSame($good, OadDetail::where('record_id', $this->id)->value('bor_resolution'));
        }
    }

    public function test_markup_in_details_is_escaped_on_the_page(): void
    {
        auth()->user()->syncRoles([Roles::OAD_ADMIN]);
        $this->save(['bor_resolution' => '43', 'form_code' => '<b>43</b>'])->assertRedirect();
        $this->get('/?curriculum='.$this->id)->assertSee('&lt;b&gt;43&lt;/b&gt;', false)
            ->assertDontSee('<b>43</b>', false);
    }

    public function test_chair_and_oloi_cannot_save_details(): void
    {
        foreach ([Roles::CHAIR, Roles::OLOI_APPROVER] as $role) {
            auth()->user()->syncRoles([$role]);
            $this->save(['bor_resolution' => '43-2024', 'form_code' => self::FORM_CODE])->assertForbidden();
            $this->get('/?curriculum='.$this->id)->assertOk()->assertDontSee('/curricula/'.$this->id.'/oad-details');
        }
        $this->assertSame(0, OadDetail::count());
    }

    public function test_admin_sees_the_form(): void
    {
        auth()->user()->syncRoles([Roles::OAD_ADMIN]);
        $this->get('/?curriculum='.$this->id)->assertOk()->assertSee('/curricula/'.$this->id.'/oad-details')
            ->assertSee('BOR Resolution No.')->assertSee('Form code');
    }

    public function test_oloi_approver_sees_the_status_and_the_viewer_does_not(): void
    {
        // Everyone who can download the OAD Checklist sees whether its details are complete (MD/23, MD/31).
        auth()->user()->syncRoles([Roles::OLOI_APPROVER]);
        $this->get('/?curriculum='.$this->id)->assertOk()->assertSee('OAD details pending');
        auth()->user()->syncRoles([Roles::OLOI_VIEWER]);
        $this->get('/?curriculum='.$this->id)->assertOk()->assertDontSee('OAD details');
    }

    public function test_details_belong_to_one_version(): void
    {
        // Details are keyed by record ID, so any other approved version (here a second record) starts pending.
        // Records are created as the assigned chair; Admin cannot create curricula.
        $second = $this->publishApproved([$this->bsitRow()]);
        auth()->user()->syncRoles([Roles::OAD_ADMIN]);
        $this->save(['bor_resolution' => '43-2024', 'form_code' => self::FORM_CODE])->assertRedirect();
        $this->get('/?curriculum='.$second.'&scope=all')->assertOk()->assertSee('OAD details pending');
        $this->get('/?curriculum='.$this->id.'&scope=all')->assertOk()->assertSee('OAD details complete');
    }

    public function test_catalog_still_loads_before_the_table_is_migrated(): void
    {
        \Illuminate\Support\Facades\Schema::connection(self::CAIS_CONNECTION)->drop('curriculum_oad_details');
        $this->get('/?curriculum='.$this->id)->assertOk()->assertSee('Computing &amp; Society', false)
            ->assertSee('OAD details pending');
    }

    /** The real database may not have the new permission until CurriculumRoleSeeder runs again. */
    public function test_pages_still_open_before_the_new_permission_is_seeded(): void
    {
        \App\Models\Permission::where('name', 'curricula.manage-oad-details')->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        foreach ([Roles::OAD_ADMIN, Roles::CHAIR, Roles::OLOI_APPROVER] as $role) {
            auth()->user()->syncRoles([$role]);
            $this->get('/?curriculum='.$this->id)->assertOk()->assertSee('Computing &amp; Society', false)
                ->assertDontSee('/curricula/'.$this->id.'/oad-details');
        }
        auth()->user()->syncRoles([Roles::OAD_ADMIN]);
        $this->save(['bor_resolution' => '43-2024'])->assertForbidden();
    }

    public function test_drafts_and_unknown_ids_cannot_get_details(): void
    {
        $draft = app(\App\Services\Curriculum\Import\ImportStore::class)->saveManual((string) \Illuminate\Support\Str::uuid(), 'owner', [
            'program' => 'bachelor-of-science-in-information-technology',
            'title' => 'Draft', 'effectiveYear' => '', 'sourceReference' => '',
        ], [$this->bsitRow()]);
        auth()->user()->syncRoles([Roles::OAD_ADMIN]);
        $this->put('/curricula/'.$draft.'/oad-details', ['bor_resolution' => '1'])->assertForbidden();
        $this->put('/curricula/manual-'.str_repeat('f', 64).'/oad-details', ['bor_resolution' => '1'])->assertNotFound();
        $this->assertSame(0, OadDetail::count());
    }

    /** A curriculum Waiting for CHED is still a proposal, and Admin enters its BOR number at that stage. */
    public function test_details_can_belong_to_a_proposal_record(): void
    {
        $proposal = app(\App\Services\Curriculum\Import\ImportStore::class)->saveManual((string) \Illuminate\Support\Str::uuid(), 'owner', [
            'program' => 'bachelor-of-science-in-information-technology',
            'title' => 'Waiting for CHED', 'effectiveYear' => '', 'sourceReference' => '',
        ], [$this->bsitRow()]);
        OadDetail::create(['record_id' => $proposal, 'bor_resolution' => '43-2024']);
        $this->assertTrue(OadDetail::where('record_id', $proposal)->exists());
    }

    public function test_rolling_back_removes_proposal_rows_and_restores_the_link(): void
    {
        $proposal = app(\App\Services\Curriculum\Import\ImportStore::class)->saveManual((string) \Illuminate\Support\Str::uuid(), 'owner', [
            'program' => 'bachelor-of-science-in-information-technology',
            'title' => 'Waiting for CHED', 'effectiveYear' => '', 'sourceReference' => '',
        ], [$this->bsitRow()]);
        OadDetail::create(['record_id' => $proposal, 'bor_resolution' => '1']);
        OadDetail::create(['record_id' => $this->id, 'bor_resolution' => '43-2024', 'form_code' => self::FORM_CODE]);
        $default = config('database.default');
        config(['database.default' => self::CAIS_CONNECTION]);
        try {
            (require database_path('migrations/cais/2026_11_24_000002_let_oad_details_belong_to_proposals.php'))->down();
        } finally {
            config(['database.default' => $default]);
        }
        $schema = \Illuminate\Support\Facades\Schema::connection(self::CAIS_CONNECTION);
        $this->assertFalse($schema->hasColumn('curriculum_oad_details', 'ched_noted_on'));
        $this->assertSame([$this->id], OadDetail::pluck('record_id')->all());
        $this->assertSame('43-2024', OadDetail::where('record_id', $this->id)->value('bor_resolution'));
        $this->expectException(\Illuminate\Database\QueryException::class);
        \Illuminate\Support\Facades\DB::connection(self::CAIS_CONNECTION)->table('curriculum_oad_details')
            ->insert(['record_id' => $proposal, 'bor_resolution' => '2']);
    }

    public function test_display_values_include_the_ched_date(): void
    {
        $this->assertSame('2026-11-20', OadDetail::forDisplay(new OadDetail(['ched_noted_on' => '2026-11-20']))['ched_noted_on']);
        $this->assertNull(OadDetail::forDisplay(null)['ched_noted_on']);
    }
}
