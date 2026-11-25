<?php

namespace Tests\Feature;

use App\Models\Cais\OadDetail;
use App\Services\Curriculum\Access\Roles;
use App\Services\Curriculum\Catalog\CatalogExplorer;
use App\Services\Curriculum\Catalog\CatalogRepository;
use App\Services\Curriculum\Export\PdfSupport;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\PublishesApprovedCurricula;
use Tests\TestCase;

/** A PDF needs one curriculum: it loads only that curriculum's series, and gets exactly the same data. */
class PdfLoadsOneSeriesTest extends TestCase
{
    use PublishesApprovedCurricula;

    public function test_pdf_lookup_loads_only_that_series(): void
    {
        Storage::fake('local');
        $wanted = $this->publishApproved([$this->bsitRow()]);
        $this->publishApproved([$this->bsitRow(['code' => 'IT 1101'])]);
        $this->publishApproved([$this->bsitRow(['code' => 'IT 1102'])]);

        $result = app(PdfSupport::class)->record($wanted, 'download-curriculum');

        $this->assertSame([$wanted], array_column($result['catalog']['curricula'], 'id'));
        $this->assertSame([$wanted], array_values(array_unique(array_column($result['catalog']['subjects'], 'curriculum_id'))));
    }

    public function test_pdf_data_is_identical_to_the_whole_catalog_way(): void
    {
        Storage::fake('local');
        $this->publishApproved([$this->bsitRow(['code' => 'IT 1100'])]);
        $wanted = $this->publishApproved([
            $this->bsitRow(),
            $this->bsitRow(['code' => 'NSTP 1100', 'title' => 'National Service Training Program I']),
            $this->bsitRow(['code' => 'ITELEC 4111', 'title' => 'Blockchain', 'entry_type' => 'Elective option',
                'elective_group' => 'MAJOR IN SOFTWARE', 'year_level' => null, 'semester' => null]),
        ], ['effective_year' => '2024-2025']);
        OadDetail::create(['record_id' => $wanted, 'bor_resolution' => '43-2024', 'form_code' => 'ACA.OAD.YYY.F.183']);
        auth()->user()->syncRoles([Roles::OAD_ADMIN]);

        // The old way: load and prepare the whole catalog, then pick the record.
        $whole = app(CatalogExplorer::class)->decorate(app(CatalogRepository::class)->load());
        $expectedRecord = collect($whole['curricula'])->firstWhere('id', $wanted);
        $expectedSubjects = array_values(array_filter($whole['subjects'], fn ($row) => $row['curriculum_id'] === $wanted));

        $result = app(PdfSupport::class)->record($wanted, 'download-curriculum');
        $actualSubjects = array_values(array_filter($result['catalog']['subjects'], fn ($row) => $row['curriculum_id'] === $wanted));

        $this->assertSame($expectedRecord, $result['record']);
        $this->assertSame($expectedSubjects, $actualSubjects);
    }

    public function test_a_database_failure_gives_503_not_a_crash(): void
    {
        Storage::fake('local');
        $id = $this->publishApproved([$this->bsitRow()]);
        \Illuminate\Support\Facades\Schema::connection(self::CAIS_CONNECTION)->drop('curriculum_oad_details');
        \Illuminate\Support\Facades\Schema::connection(self::CAIS_CONNECTION)->drop('curriculum_publications');

        $this->get('/curricula/'.$id.'/download')->assertStatus(503);
    }

    public function test_unknown_and_hidden_records_still_give_404_and_403(): void
    {
        Storage::fake('local');
        $id = $this->publishApproved([$this->bsitRow()]);
        $this->get('/curricula/manual-'.str_repeat('f', 64).'/download')->assertNotFound();
        auth()->user()->curriculumPrograms()->delete();
        $this->get('/curricula/'.$id.'/download')->assertNotFound();
        auth()->user()->syncRoles([Roles::OLOI_VIEWER]);
        $this->get('/curricula/'.$id.'/download')->assertForbidden();
    }
}
