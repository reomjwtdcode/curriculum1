<?php

namespace Tests\Feature;

use App\Models\Cais\OadDetail;
use App\Services\Curriculum\Access\Roles;
use Illuminate\Support\Facades\Storage;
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

    private function save(array $values): \Illuminate\Testing\TestResponse
    {
        return $this->put('/curricula/'.$this->id.'/oad-details', $values);
    }

    public function test_new_approved_record_shows_pending_status_to_chair_and_admin(): void
    {
        foreach ([Roles::CHAIR, Roles::ADMIN] as $role) {
            auth()->user()->syncRoles([$role]);
            $this->get('/?curriculum='.$this->id)->assertOk()->assertSee('OAD details pending')
                ->assertSee('Missing: BOR Resolution No.')->assertSee('Missing: form code');
        }
    }

    public function test_admin_saves_details_and_status_becomes_complete(): void
    {
        auth()->user()->syncRoles([Roles::ADMIN]);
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
        auth()->user()->syncRoles([Roles::ADMIN]);
        $this->save(['bor_resolution' => '43-2024', 'form_code' => ''])->assertRedirect();
        $this->get('/?curriculum='.$this->id)->assertSee('OAD details pending')
            ->assertDontSee('Missing: BOR Resolution No.')->assertSee('Missing: form code');
    }

    public function test_whitespace_only_values_save_as_empty_and_stay_pending(): void
    {
        auth()->user()->syncRoles([Roles::ADMIN]);
        $this->save(['bor_resolution' => '   ', 'form_code' => "  \t "])->assertRedirect();
        $detail = OadDetail::where('record_id', $this->id)->firstOrFail();
        $this->assertNull($detail->bor_resolution);
        $this->assertNull($detail->form_code);
        $this->get('/?curriculum='.$this->id)->assertSee('OAD details pending');
    }

    public function test_too_long_values_are_rejected(): void
    {
        auth()->user()->syncRoles([Roles::ADMIN]);
        $this->save(['bor_resolution' => str_repeat('9', 101), 'form_code' => 'x'])->assertSessionHasErrors('bor_resolution');
        $this->assertSame(0, OadDetail::count());
    }

    public function test_bor_resolution_accepts_only_a_number_with_an_optional_year(): void
    {
        auth()->user()->syncRoles([Roles::ADMIN]);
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
        auth()->user()->syncRoles([Roles::ADMIN]);
        $this->save(['bor_resolution' => '43', 'form_code' => '<b>43</b>'])->assertRedirect();
        $this->get('/?curriculum='.$this->id)->assertSee('&lt;b&gt;43&lt;/b&gt;', false)
            ->assertDontSee('<b>43</b>', false);
    }

    public function test_chair_and_oloi_cannot_save_details(): void
    {
        foreach ([Roles::CHAIR, Roles::OLOI] as $role) {
            auth()->user()->syncRoles([$role]);
            $this->save(['bor_resolution' => '43-2024', 'form_code' => self::FORM_CODE])->assertForbidden();
            $this->get('/?curriculum='.$this->id)->assertOk()->assertDontSee('/curricula/'.$this->id.'/oad-details');
        }
        $this->assertSame(0, OadDetail::count());
    }

    public function test_admin_sees_the_form(): void
    {
        auth()->user()->syncRoles([Roles::ADMIN]);
        $this->get('/?curriculum='.$this->id)->assertOk()->assertSee('/curricula/'.$this->id.'/oad-details')
            ->assertSee('BOR Resolution No.')->assertSee('Form code');
    }

    public function test_oloi_does_not_see_the_status(): void
    {
        auth()->user()->syncRoles([Roles::OLOI]);
        $this->get('/?curriculum='.$this->id)->assertOk()->assertDontSee('OAD details');
    }

    public function test_details_belong_to_one_version(): void
    {
        // Details are keyed by record ID, so any other approved version (here a second record) starts pending.
        // Records are created as the assigned chair; Admin cannot create curricula.
        $second = $this->publishApproved([$this->bsitRow()]);
        auth()->user()->syncRoles([Roles::ADMIN]);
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
        foreach ([Roles::ADMIN, Roles::CHAIR, Roles::OLOI] as $role) {
            auth()->user()->syncRoles([$role]);
            $this->get('/?curriculum='.$this->id)->assertOk()->assertSee('Computing &amp; Society', false)
                ->assertDontSee('/curricula/'.$this->id.'/oad-details');
        }
        auth()->user()->syncRoles([Roles::ADMIN]);
        $this->save(['bor_resolution' => '43-2024'])->assertForbidden();
    }

    public function test_proposals_and_unknown_ids_cannot_get_details(): void
    {
        $proposal = app(\App\Services\Curriculum\Import\ImportStore::class)->saveManual((string) \Illuminate\Support\Str::uuid(), 'owner', [
            'program' => 'bachelor-of-science-in-information-technology',
            'title' => 'Draft', 'effectiveYear' => '', 'sourceReference' => '',
        ], [$this->bsitRow()]);
        auth()->user()->syncRoles([Roles::ADMIN]);
        $this->put('/curricula/'.$proposal.'/oad-details', ['bor_resolution' => '1'])->assertNotFound();
        $this->put('/curricula/manual-'.str_repeat('f', 64).'/oad-details', ['bor_resolution' => '1'])->assertNotFound();
        $this->assertSame(0, OadDetail::count());
    }
}
