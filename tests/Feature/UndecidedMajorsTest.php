<?php

namespace Tests\Feature;

use App\Models\Cais\CurriculumPublication;
use App\Models\Cais\UndecidedMajor;
use App\Models\User;
use App\Services\Curriculum\Access\Roles;
use App\Services\Curriculum\Catalog\EffectiveCurricula;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The Super Admin's "Students without a major" page (docs/superpowers/specs/2026-12-06-curriculum-per-major-design.md). */
class UndecidedMajorsTest extends TestCase
{
    private const MICROBIOLOGY = 'bachelor-of-science-in-biology-microbiology';

    private const ZOOLOGY = 'bachelor-of-science-in-biology-zoology';

    private const BOTANY = 'bachelor-of-science-in-biology-botany';

    private const MARKETING = 'bachelor-of-science-in-business-administration-marketing-mngt';

    public function test_super_admin_sees_programs_with_two_or_more_majors(): void
    {
        $this->publication(self::MICROBIOLOGY);
        $this->publication(self::ZOOLOGY);
        $this->publication(self::MARKETING);

        $this->actingAs($this->user(Roles::SUPER_ADMIN))->get(route('curricula.undecided-majors'))
            ->assertOk()
            ->assertSee('Students without a major')
            ->assertSee('Bachelor of Science in Biology')
            ->assertSee('Microbiology')
            ->assertSee('Zoology')
            ->assertDontSee('Bachelor of Science in Business Administration');
    }

    public function test_only_the_super_admin_may_open_or_save_the_page(): void
    {
        $this->publication(self::MICROBIOLOGY);
        $this->publication(self::ZOOLOGY);
        foreach ([Roles::OAD_ADMIN, Roles::OLOI_APPROVER, Roles::CHAIR] as $role) {
            $this->actingAs($this->user($role));
            $this->get(route('curricula.undecided-majors'))->assertForbidden();
            $this->put($this->url(self::ZOOLOGY), ['major_id' => $this->major(self::ZOOLOGY)])->assertForbidden();
        }
        $this->assertSame(0, UndecidedMajor::count());
    }

    public function test_super_admin_sets_and_clears_the_undecided_major(): void
    {
        $this->publication(self::MICROBIOLOGY);
        $this->publication(self::ZOOLOGY);
        $admin = $this->user(Roles::SUPER_ADMIN);

        $this->actingAs($admin)->put($this->url(self::ZOOLOGY), ['major_id' => $this->major(self::ZOOLOGY)])
            ->assertStatus(303)->assertRedirect(route('curricula.undecided-majors'))
            ->assertSessionHas('curriculum-success', 'Saved. Students without a major follow the chosen major.');
        $saved = UndecidedMajor::where('course_id', $this->course(self::ZOOLOGY))->first();
        $this->assertSame($this->major(self::ZOOLOGY), $saved->major_id);
        $this->assertSame((string) $admin->getKey(), $saved->set_by);

        $this->put($this->url(self::ZOOLOGY), ['major_id' => ''])
            ->assertStatus(303)->assertSessionHas('curriculum-success', 'Saved. Students without a major get no curriculum.');
        $this->assertSame(0, UndecidedMajor::count());
    }

    public function test_a_major_of_another_program_is_refused(): void
    {
        $this->publication(self::MICROBIOLOGY);
        $this->publication(self::ZOOLOGY);

        $this->actingAs($this->user(Roles::SUPER_ADMIN))->from(route('curricula.undecided-majors'))
            ->put($this->url(self::ZOOLOGY), ['major_id' => $this->major(self::MARKETING)])
            ->assertSessionHasErrors(['major_id' => "Choose one of this program's majors."]);
        $this->assertSame(0, UndecidedMajor::count());
    }

    public function test_a_major_without_a_curriculum_is_refused(): void
    {
        $this->publication(self::MICROBIOLOGY);
        $this->publication(self::ZOOLOGY);

        $this->actingAs($this->user(Roles::SUPER_ADMIN))->from(route('curricula.undecided-majors'))
            ->put($this->url(self::ZOOLOGY), ['major_id' => $this->major(self::BOTANY)])
            ->assertSessionHasErrors(['major_id' => "Choose one of this program's majors."]);
        $this->assertSame(0, UndecidedMajor::count());
    }

    public function test_an_unknown_program_or_a_bad_value_is_refused(): void
    {
        $this->publication(self::MICROBIOLOGY);
        $this->publication(self::ZOOLOGY);
        $this->publication(self::MARKETING);
        $this->actingAs($this->user(Roles::SUPER_ADMIN))->from(route('curricula.undecided-majors'));

        $this->put($this->url(self::MARKETING), ['major_id' => $this->major(self::MARKETING)])
            ->assertSessionHasErrors(['major_id' => 'This program has no curricula for more than one major.']);
        $this->put(route('curricula.undecided-majors.update', 999999), ['major_id' => $this->major(self::ZOOLOGY)])
            ->assertSessionHasErrors(['major_id' => 'This program has no curricula for more than one major.']);
        $this->put($this->url(self::ZOOLOGY), ['major_id' => 'zoology'])->assertSessionHasErrors('major_id');
        $this->assertSame(0, UndecidedMajor::count());
    }

    public function test_page_shows_what_undecided_students_get(): void
    {
        $this->publication(self::MICROBIOLOGY);
        $this->publication(self::ZOOLOGY, usable: true);
        UndecidedMajor::create(['course_id' => $this->course(self::ZOOLOGY), 'major_id' => $this->major(self::ZOOLOGY)]);

        $this->actingAs($this->user(Roles::SUPER_ADMIN))->get(route('curricula.undecided-majors'))
            ->assertOk()->assertSee('Zoology, Version 1');
    }

    public function test_page_says_nothing_usable_when_the_chosen_major_has_no_usable_curriculum(): void
    {
        $this->publication(self::MICROBIOLOGY, usable: true);
        $this->publication(self::ZOOLOGY);
        UndecidedMajor::create(['course_id' => $this->course(self::ZOOLOGY), 'major_id' => $this->major(self::ZOOLOGY)]);

        $this->actingAs($this->user(Roles::SUPER_ADMIN))->get(route('curricula.undecided-majors'))
            ->assertOk()->assertSee('Nothing usable yet')->assertDontSee('Microbiology, Version 1');
    }

    public function test_removed_curricula_do_not_count_as_majors(): void
    {
        $this->publication(self::MICROBIOLOGY);
        $this->publication(self::ZOOLOGY, removed: true);

        $this->actingAs($this->user(Roles::SUPER_ADMIN))->get(route('curricula.undecided-majors'))
            ->assertOk()
            ->assertDontSee('Bachelor of Science in Biology')
            ->assertSee('No program has curricula for more than one major.');
    }

    public function test_a_saved_choice_stays_visible_and_clearable_after_its_major_loses_its_curriculum(): void
    {
        $this->publication(self::MICROBIOLOGY);
        $this->publication(self::ZOOLOGY, usable: true);
        $course = $this->course(self::ZOOLOGY);
        $this->actingAs($this->user(Roles::SUPER_ADMIN))
            ->put($this->url(self::ZOOLOGY), ['major_id' => $this->major(self::ZOOLOGY)])->assertStatus(303);
        // Delete (RemovalService) marks the publication removed and its version row unusable.
        $this->remove(self::ZOOLOGY);

        $this->assertNull(app(EffectiveCurricula::class)->forStudent($course, null));
        $this->get(route('curricula.undecided-majors'))
            ->assertOk()
            ->assertSee('Bachelor of Science in Biology')
            ->assertSee('value="'.$this->major(self::ZOOLOGY).'" selected', false)
            ->assertSee('Zoology (no curriculum now)')
            ->assertSee('Nothing usable yet');
        $this->put($this->url(self::ZOOLOGY), ['major_id' => ''])
            ->assertStatus(303)->assertSessionHas('curriculum-success', 'Saved. Students without a major get no curriculum.');
        $this->assertSame(0, UndecidedMajor::count());
    }

    public function test_a_saved_major_that_lost_its_curriculum_stays_selected_among_three_majors(): void
    {
        $this->publication(self::MICROBIOLOGY);
        $this->publication(self::ZOOLOGY);
        $this->publication(self::BOTANY);
        $this->actingAs($this->user(Roles::SUPER_ADMIN))
            ->put($this->url(self::BOTANY), ['major_id' => $this->major(self::BOTANY)])->assertStatus(303);
        $this->remove(self::BOTANY);

        $this->get(route('curricula.undecided-majors'))
            ->assertOk()
            ->assertSee('value="'.$this->major(self::BOTANY).'" selected', false)
            ->assertSee('Botany (no curriculum now)')
            ->assertSee('Microbiology')
            ->assertSee('Zoology');
    }

    /** What Delete does to a published curriculum: removed, and its CAIS version row no longer usable. */
    private function remove(string $program): void
    {
        $publication = CurriculumPublication::where('record_id', 'manual-'.hash('sha256', $program))->firstOrFail();
        $publication->forceFill(['removed_at' => now()])->save();
        DB::connection(config('curriculum.connection'))->table('curriculum_versions')
            ->where('curriculum_id', $publication->curriculum_id)->update(['status' => 0]);
    }

    /** A published curriculum of the program, with its CAIS curriculum and version rows. */
    private function publication(string $program, bool $usable = false, bool $removed = false): void
    {
        $id = 'manual-'.hash('sha256', $program);
        $cais = DB::connection(config('curriculum.connection'));
        $curriculumId = $cais->table('tbl_curriculum')->insertGetId(['code' => $id]);
        $cais->table('curriculum_versions')->insert([
            'curriculum_id' => $curriculumId, 'course_id' => $this->course($program), 'major_id' => $this->major($program),
            'version_number' => 1, 'status' => $usable ? 1 : 0,
        ]);
        $publication = CurriculumPublication::create([
            'record_id' => $id, 'record_hash' => str_repeat('0', 64), 'curriculum_id' => $curriculumId,
            'course_id' => $this->course($program), 'major_id' => $this->major($program), 'subject_ids' => [],
            'source_record' => ['id' => $id, 'program_id' => $program, 'label' => 'Curriculum', 'subjects' => [],
                'approval_status' => $usable ? 'approved' : 'draft', 'version' => 1],
        ]);
        if ($removed) {
            $publication->forceFill(['removed_at' => now()])->save();
        }
    }

    private function url(string $program): string
    {
        return route('curricula.undecided-majors.update', $this->course($program));
    }

    private function course(string $program): int
    {
        return (int) config('curriculum_publication.programs')[$program]['course_id'];
    }

    private function major(string $program): int
    {
        return (int) config('curriculum_publication.programs')[$program]['major_id'];
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }
}
