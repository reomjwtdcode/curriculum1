<?php

namespace Tests\Feature;

use App\Services\Curriculum\Catalog\CatalogExplorer;
use App\Services\Curriculum\Catalog\CatalogRepository;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProgramDepartmentTest extends TestCase
{
    public function test_all_confirmed_links_and_existing_major_identities_are_available(): void
    {
        $manifest = app(ProgramManifest::class);
        $data = $manifest->data();
        $links = collect($data['colleges'])->flatMap(fn ($college) => $college['program_departments']);
        $this->assertCount(44, $links);
        $this->assertCount(33, $links->where('role', 'primary'));
        $this->assertCount(11, $links->where('role', 'supporting'));
        $this->assertCount(37, $links->pluck('department_key')->unique());
        $programs = collect($manifest->reference()['programs'])->keyBy('id');
        $agriculture = $programs['bachelor-of-science-in-agriculture'];
        $this->assertCount(6, $agriculture['departments']);
        $this->assertSame('Department of Agricultural Extension', $agriculture['departments'][0]['name']);
        $this->assertSame('primary', $agriculture['departments'][0]['role']);
        $this->assertSame('supporting', $agriculture['departments'][2]['role']);
        $this->assertSame('agriculture:agri-management', $programs['bachelor-of-science-in-agribusiness']['departments'][0]['id']);
        $this->assertSame($programs['bachelor-of-secondary-education']['departments'], $programs['bachelor-of-secondary-education-math']['departments']);
        $fashion = $programs['bachelor-of-science-in-textile-and-fashion-technology-major-in-fashion-designing'];
        $this->assertSame('bachelor-of-science-in-textile-and-fashion-technology', $fashion['base_program_id']);
        $this->assertSame('Bachelor of Science in Fashion and Textile Technology', $fashion['base_program_name']);
        $this->assertSame('Bachelor of Science in Textile and Fashion Technology', $fashion['source_base_program_name']);
        $this->assertSame('Fashion Designing', $fashion['major_name']);
        $this->assertSame('Bachelor of Arts in Social Science', $programs['bachelor-of-arts-in-social-sciences']['name']);
        $departments = collect($manifest->reference()['departments'])->keyBy('id');
        foreach (['education:institute-for-sports-and-leisure-studies', 'education:clsu-laboratory-for-teaching-and-learning', 'science:ctmrd'] as $key) {
            $this->assertArrayHasKey($key, $departments->all());
        }
        $this->assertArrayNotHasKey('engineering:engineering-science', $departments->all());
        $this->assertSame('education:sports-and-physical-education', $programs['bachelor-of-physical-education']['departments'][0]['id']);
    }

    public function test_invalid_cross_college_duplicate_and_primary_relationships_are_rejected(): void
    {
        $original = app(ProgramManifest::class)->data();
        $variants = [];
        $invalid = $original;
        $invalid['colleges'][0]['program_departments'][0]['department_key'] = 'accountancy';
        $variants[] = $invalid;
        $invalid = $original;
        $invalid['colleges'][0]['program_departments'][] = $invalid['colleges'][0]['program_departments'][0];
        $variants[] = $invalid;
        $invalid = $original;
        $invalid['colleges'][0]['program_departments'][0]['role'] = 'supporting';
        $variants[] = $invalid;
        $invalid = $original;
        $invalid['colleges'][0]['program_departments'][1]['role'] = 'primary';
        $variants[] = $invalid;
        $invalid = $original;
        $invalid['colleges'][0]['program_departments'][0]['role'] = 'owner';
        $variants[] = $invalid;
        File::shouldReceive('get')->with(database_path('imports/clsu-programs.json'))
            ->andReturn(...array_map(fn ($variant) => json_encode($variant), $variants));
        foreach ($variants as $variant) {
            try {
                (new ProgramManifest())->data();
                $this->fail('Invalid reference relationships were accepted.');
            } catch (ValidationException $exception) {
                $this->assertNotEmpty($exception->errors());
            }
        }
    }

    public function test_program_filtering_includes_supporting_departments_without_assigning_subject_ownership(): void
    {
        $catalog = $this->catalog();
        $explorer = app(CatalogExplorer::class);
        $catalog = $explorer->decorate($catalog);
        $filter = ['department' => 'agriculture:animal-science', 'departmentScope' => 'program'];
        $this->assertCount(1, $explorer->filterCurricula($catalog, $filter));
        $this->assertCount(1, $explorer->filterCurricula($catalog, [...$filter, 'department' => 'agriculture:agricultural-extension-education']));
        $this->assertCount(0, $explorer->filterCurricula($catalog, [...$filter, 'department' => 'engineering:information-technology']));
        $this->assertCount(0, $explorer->filterSubjects($catalog['subjects'], ['department' => 'agriculture:animal-science']));
        $this->assertSame('unassigned', $catalog['subjects'][0]['department_id']);
        $this->assertSame('Unassigned department', $catalog['subjects'][0]['department_name']);
    }

    public function test_curriculum_details_render_primary_and_supporting_departments(): void
    {
        Storage::fake('local');
        $this->mock(CatalogRepository::class)->shouldReceive('load')->andReturn($this->catalog());
        $this->get('/?curriculum=relationship-test')->assertOk()
            ->assertSee('Primary department')->assertSee('Supporting department')
            ->assertSee('Department of Agricultural Extension')->assertSee('Department of Animal Science')
            ->assertSee('Program department');
        $this->get('/?department=agriculture:animal-science')->assertOk()->assertSee('data-value="relationship-test"', false);
    }

    public function test_pdf_names_accept_source_and_corrected_labels_without_losing_major_validation(): void
    {
        $program = collect(app(ProgramManifest::class)->inventoryPrograms())
            ->firstWhere('id', 'bachelor-of-science-in-textile-and-fashion-technology-major-in-fashion-designing');
        $validator = app(\App\Services\Curriculum\Validation\Filename::class);
        foreach (['Bachelor of Science in Fashion and Textile Technology', 'Bachelor of Science in Textile and Fashion Technology'] as $name) {
            $validator->validate($name.' major in Fashion Designing.pdf', $program);
        }
        $this->expectException(ValidationException::class);
        $validator->validate('Bachelor of Science in Fashion and Textile Technology major in Fashion Merchandising.pdf', $program);
    }

    private function catalog(): array
    {
        $program = 'bachelor-of-science-in-agriculture';
        return [...app(ProgramManifest::class)->reference(), 'status' => 'available', 'message' => '',
            'curricula' => [[
                'id' => 'relationship-test', 'program_id' => $program, 'college_id' => 'agriculture',
                'version' => 1, 'effective_year' => null, 'label' => 'Relationship test', 'approval_status' => 'draft',
            ]],
            'subjects' => [[
                'id' => 'relationship-subject', 'curriculum_id' => 'relationship-test', 'program_id' => $program,
                'college_id' => 'agriculture', 'department_id' => 'unassigned', 'effective_year' => null,
                'version' => 1, 'code' => 'AGRI 1000', 'title' => 'Agriculture', 'units' => 3,
                'year_level' => 1, 'semester' => 1, 'elective_group' => '',
            ]],
        ];
    }
}
