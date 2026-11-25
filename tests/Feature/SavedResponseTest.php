<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Curriculum\Access\Roles;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\PublishesApprovedCurricula;
use Tests\TestCase;

/** The one reply after a save (RespondsAfterSaving): a 303 redirect for forms, JSON for JavaScript, same message. */
class SavedResponseTest extends TestCase
{
    use PublishesApprovedCurricula;

    public function test_a_plain_form_save_redirects_with_303_and_remembers_the_message(): void
    {
        $chair = User::create(['name' => 'Other chair', 'email' => 'other@example.test', 'password' => 'unused-test-password']);
        $chair->assignRole(Roles::CHAIR);
        auth()->user()->syncRoles([Roles::SUPER_ADMIN]);

        $this->put('/curricula/access/'.$chair->id, ['role' => Roles::CHAIR, 'college' => 'agriculture', 'department' => 'agriculture:agri-management'])
            ->assertStatus(303)
            ->assertRedirect(route('curricula.access'))
            ->assertSessionHas('curriculum-success', 'Role and program access updated.');
    }

    public function test_a_json_save_returns_the_link_and_remembers_the_message(): void
    {
        Storage::fake('local');
        $id = $this->publishApproved([$this->bsitRow()]);
        auth()->user()->syncRoles([Roles::OAD_ADMIN]);

        $this->putJson('/curricula/'.$id.'/oad-details', ['bor_resolution' => '43-2024'])
            ->assertOk()
            ->assertJsonPath('data.redirect', route('curricula.index', ['curriculum' => $id, 'scope' => 'all']))
            ->assertJsonPath('message', 'OAD details saved.')
            ->assertSessionHas('curriculum-success', 'OAD details saved.');
    }

    public function test_a_form_save_on_a_curriculum_goes_back_to_that_curriculum(): void
    {
        Storage::fake('local');
        $id = $this->publishApproved([$this->bsitRow()]);
        auth()->user()->syncRoles([Roles::OAD_ADMIN]);

        $this->put('/curricula/'.$id.'/oad-details', ['bor_resolution' => '43-2024'])
            ->assertStatus(303)
            ->assertRedirect(route('curricula.index', ['curriculum' => $id, 'scope' => 'all']))
            ->assertSessionHas('curriculum-success', 'OAD details saved.');
    }
}
