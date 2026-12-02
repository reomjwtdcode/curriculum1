<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Curriculum\Access\Roles;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Import and manual entry skip the College choice when every program the chair can create for is in one college
 * (Dec 2, 2026): a department chair goes straight to Program. Chairs whose programs span colleges still choose one.
 */
class EntryCollegeChoiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_a_department_chair_goes_straight_to_the_program(): void
    {
        $chair = User::create(['name' => 'Education chair', 'email' => 'education-chair@example.test', 'password' => 'unused-test-password']);
        $chair->assignRole(Roles::CHAIR);
        $chair->forceFill(['curriculum_department_key' => 'education:education-policy-and-practice'])->save();
        $this->actingAs($chair);

        // Each step's lock message names that step's work; the script keeps the same ending (data-selection-lock).
        $this->get('/curricula/import')->assertOk()
            ->assertDontSee('id="import-college"', false)
            ->assertSee('<input type="hidden" name="college" value="education" />', false)
            ->assertSee('data-selection-lock="extracting the checklist"', false)
            ->assertSee('Select a program before extracting the checklist.')
            ->assertSee('Select a program before entering program components.')
            ->assertSee('Select a program before preparing the map.')
            ->assertDontSee('Select a college');
        $this->get('/curricula/create')->assertOk()
            ->assertDontSee('id="manual-college"', false)
            ->assertSee('<input type="hidden" name="college" value="education" />', false)
            ->assertSee('Select a program before building the checklist.')
            ->assertSee('Select a program before entering program components.')
            ->assertSee('Select a program before preparing the map.')
            ->assertDontSee('in Curriculum details before');
    }

    public function test_a_chair_with_programs_in_several_colleges_still_chooses_the_college(): void
    {
        // The base test case signs in a chair assigned every program, in every college.
        $this->get('/curricula/import')->assertOk()
            ->assertSee('id="import-college"', false)
            ->assertDontSee('<input type="hidden" name="college"', false)
            ->assertSee('Select a college and program before extracting the checklist.');
        $this->get('/curricula/create')->assertOk()
            ->assertSee('id="manual-college"', false)
            ->assertDontSee('<input type="hidden" name="college"', false)
            ->assertSee('Select a college and program before building the checklist.');
    }
}
