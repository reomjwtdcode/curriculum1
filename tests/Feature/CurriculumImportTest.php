<?php

namespace Tests\Feature;

use App\Models\Cais\CurriculumProposal;
use App\Services\Curriculum\Catalog\CatalogExplorer;
use App\Services\Curriculum\Catalog\CatalogRepository;
use App\Services\Curriculum\Import\ImportStore;
use App\Services\Curriculum\Import\ProgramOfStudyExtractor;
use App\Services\Curriculum\Validation\ChecklistRows;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CurriculumImportTest extends TestCase
{
    private const BSIT = 'bachelor-of-science-in-information-technology';
    private const AGRICULTURE = 'bachelor-of-science-in-agriculture';

    public function test_import_save_keeps_entered_outcomes_separate_from_raw_pdf_extraction(): void
    {
        $this->withCredentials();
        $this->get('/curricula/import')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->mock(ProgramOfStudyExtractor::class)->shouldReceive('extract')->once()->andReturn($this->extraction());
        $store = app(ImportStore::class);
        $preview = $store->preview($this->pdf(), $this->metadata(), hash('sha256', session()->getId()));
        $peoId = (string) \Illuminate\Support\Str::uuid();
        $objectives = ['introduction' => '', 'outcome_introduction' => '',
            'items' => [['id' => $peoId, 'description' => 'An entered educational objective.']]];
        $outcomes = ['all_programs' => [['code' => 'a', 'description' => 'Manually reviewed outcome.',
            'statement' => 'Separate outcome statement.', 'peo_ids' => [$peoId]]]];
        $id = $this->postJson('/curricula/imports', [
            'draftToken' => $preview['token'], 'rows' => $preview['subjects'], 'unfinished' => true,
            'programOutcomes' => $outcomes,
            'programObjectives' => $objectives,
        ])->assertOk()->json('data.id');
        $record = $this->savedRecord($id);
        $this->assertSame($outcomes['all_programs'], $record['program_outcomes']['all_programs']);
        $this->assertSame($objectives, $record['program_objectives']);
        $this->assertSame($this->extraction(), $record['extraction']);
        Storage::disk('local')->assertExists($record['source']['pdf_path']);
    }

    public function test_standalone_bsit_retains_both_professional_elective_groups(): void
    {
        $path = getenv('BSIT_CHECKLIST_PDF') ?: 'C:/Users/NitroV/Desktop/Extracted Contents Noted/College of Engineering/bachelor-of-science-in-information-technology.pdf';
        if (! is_file($path)) {
            $this->markTestSkipped('Set BSIT_CHECKLIST_PDF to the six-page extracted BSIT checklist.');
        }
        $extractor = app(ProgramOfStudyExtractor::class);
        $result = $extractor->extract($path, null, null);
        $this->assertSame([1, 2, 3, 4, 5, 6], $result['pages']);
        $this->assertCount(68, $result['subjects']);
        $options = collect($result['subjects'])->where('entry_type', 'Elective option');
        $this->assertCount(18, $options);
        $this->assertSame([
            'MAJOR IN SOFTWARE SYSTEMS AND WEB APPLICATIONS ENGINEERING' => 9,
            'MAJOR IN NETWORK SYSTEMS AND INFRASTRUCTURE ENGINEERING' => 9,
        ], $options->countBy('elective_group')->all());
        $this->assertCount(2, $options->where('code', 'ITELEC 4100'));
        foreach ($options as $row) {
            $this->assertNull($row['year_level']);
            $this->assertNull($row['semester']);
            $this->assertSame(6, $row['source_page']);
        }
        $checklist = collect($result['subjects'])->where('entry_type', '!=', 'Elective option');
        $this->assertCount(50, $checklist);
        $this->assertEquals(152, $checklist->sum('units'));
        $this->assertCount(4, $checklist->where('entry_type', 'Elective slot'));
        $this->assertCount(8, $result['semester_totals']);
        $this->assertCount(2, $result['review_notes']);
        $this->assertSame($result, $extractor->extract($path, 1, 6));
        app(ChecklistRows::class)->validate($result['subjects'], $result['pages']);
    }

    public function test_numbered_specialization_headings_name_separate_elective_groups(): void
    {
        // The Civil Engineering checklist prints "1. Construction and Management Engineering (CME)"
        // above "Professional electives", where BSIT prints "MAJOR IN …".
        $header = '<tr><td style="width:16%">Catalog</td><td style="width:36%">Descriptive Title</td><td style="width:8%">Lec</td>'
            .'<td style="width:8%">Lab</td><td style="width:10%">Total</td><td style="width:22%">Prerequisite</td></tr>';
        $table = fn (array $rows) => '<table style="width:100%">'.$header.collect($rows)
            ->map(fn ($cells) => '<tr><td>'.implode('</td><td>', $cells).'</td></tr>')->implode('').'</table>';
        $dompdf = new \Dompdf\Dompdf();
        $dompdf->loadHtml('<p>Program of Study</p><p>Fourth Year</p><p>First Semester</p>'
            .$table([['CENGR 4101', 'Civil Engineering Law', '2', '0', '2', 'None'], ['CENGR 44_1', 'PCS 1', '3', '0', '3', 'None']])
            .'<p>1. Construction and Management Engineering (CME)</p><p>Professional electives</p>'
            .$table([['CENGR 4411', 'PCS 1 Construction Cost Engineering', '3', '0', '3', 'CENGR 3150'],
                ['CENGR 4412', 'PCS 2 Construction Safety', '3', '0', '3', 'CENGR 3150']])
            .'<p>2. Transportation Engineering (TRE)</p><p>Professional electives</p>'
            .$table([['CENGR 4421', 'PCS 1 Transportation Systems', '3', '0', '3', 'CENGR 3121'],
                ['CENGR 4422', 'PCS 2 Geometric Design', '3', '0', '3', 'CENGR 3121']]));
        $dompdf->render();
        $path = tempnam(sys_get_temp_dir(), 'pos');
        file_put_contents($path, $dompdf->output());

        try {
            $result = app(ProgramOfStudyExtractor::class)->extract($path, null, null);
        } finally {
            unlink($path);
        }
        $options = collect($result['subjects'])->where('entry_type', 'Elective option');
        $this->assertSame([
            'CENGR 4411' => '1. Construction and Management Engineering (CME)',
            'CENGR 4412' => '1. Construction and Management Engineering (CME)',
            'CENGR 4421' => '2. Transportation Engineering (TRE)',
            'CENGR 4422' => '2. Transportation Engineering (TRE)',
        ], $options->pluck('elective_group', 'code')->all());
        $this->assertSame([null], $options->pluck('year_level')->merge($options->pluck('semester'))->unique()->values()->all());
        $this->assertSame(['CENGR 4101', 'CENGR 44_1'], collect($result['subjects'])
            ->where('entry_type', '!=', 'Elective option')->pluck('code')->values()->all());
    }

    public function test_laboratory_only_subject_with_blank_or_dash_lecture_cell_imports_as_zero(): void
    {
        $rows = collect([
            ['GEC 1100', 'Understanding the Self', '3', '0', '3'],
            ['PE 1100', 'Physical Fitness', '', '2', '2'],
            ['IT 1101', 'Computer Laboratory', '-', '3', '3'],
            ['IT 1102', 'Laboratory Practice', '', '2', '3'],
        ])->map(fn ($cells) => '<tr><td>'.implode('</td><td>', $cells).'</td><td></td></tr>')->implode('');
        $dompdf = new \Dompdf\Dompdf();
        $dompdf->loadHtml('<p>Program of Study</p><p>First Year</p><p>First Semester</p><table style="width:100%">'
            .'<tr><td style="width:16%">Catalog</td><td style="width:36%">Descriptive Title</td><td style="width:8%">Lec</td>'
            .'<td style="width:8%">Lab</td><td style="width:10%">Total</td><td style="width:22%">Prerequisite</td></tr>'
            .$rows.'</table>');
        $dompdf->render();
        $path = tempnam(sys_get_temp_dir(), 'pos');
        file_put_contents($path, $dompdf->output());

        try {
            $result = app(ProgramOfStudyExtractor::class)->extract($path, null, null);
        } finally {
            unlink($path);
        }
        $units = collect($result['subjects'])->mapWithKeys(fn ($row) => [$row['code'] => [
            $row['lecture_units'], $row['laboratory_units'], $row['units'],
        ]])->all();
        $this->assertSame([
            'GEC 1100' => ['3', '0', 3],
            'PE 1100' => ['0', '2', 2],
            'IT 1101' => ['0', '3', 3],
            // Lab does not equal the printed total, so the blank cell is left for the reviewer.
            'IT 1102' => ['', '2', 3],
        ], $units);
        // The source rows keep the printed cells.
        $this->assertSame(['', '-', ''], collect($result['source_rows'])
            ->filter(fn ($row) => str_starts_with($row['cells']['code'], 'PE') || str_starts_with($row['cells']['code'], 'IT'))
            ->pluck('cells.lecture_units')->values()->all());
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Cache::flush();
    }

    private function extraction(): array
    {
        return [
            'pages' => [2], 'page_count' => 3, 'semester_totals' => [], 'review_notes' => [], 'source_rows' => [],
            'subjects' => [[
                'code' => 'TEST 1100', 'title' => 'Original  Title', 'units' => 3,
                'lecture_units' => '3', 'laboratory_units' => '0', 'prerequisites' => '-',
                'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
                'elective_group' => null, 'source_page' => 2,
            ]],
        ];
    }

    private function pdf(string $content = 'first', string $program = self::BSIT): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($program.'.pdf', "%PDF-1.4\n".$content);
    }

    private function metadata(string $program = self::BSIT): array
    {
        return ['program' => $program, 'title' => 'Uploaded curriculum', 'effectiveYear' => '', 'startPage' => '', 'endPage' => ''];
    }

    public function test_multiple_programs_and_new_uploads_join_one_catalog_as_version_one(): void
    {
        $this->mock(ProgramOfStudyExtractor::class)->shouldReceive('extract')->times(3)->andReturn($this->extraction());
        $store = app(ImportStore::class);
        $ids = [];
        foreach ([self::BSIT, self::AGRICULTURE, self::BSIT] as $index => $program) {
            $preview = $store->preview($this->pdf((string) $index, $program), $this->metadata($program), 'owner');
            $ids[] = $store->save($preview['token'], 'owner', $preview['subjects']);
        }
        $data = app(CatalogExplorer::class)->decorate(app(CatalogRepository::class)->load());
        $imported = collect($data['curricula'])->whereIn('id', $ids);
        $this->assertCount(3, $imported);
        // Each upload is a separate draft proposal; versions are assigned on OLOI approval.
        $this->assertSame([null], $imported->pluck('version')->unique()->values()->all());
        $this->assertSame([true], $imported->pluck('is_latest')->unique()->values()->all());
        $this->assertSame([null], $imported->pluck('effective_year')->unique()->values()->all());
        $this->assertSame([self::AGRICULTURE, self::BSIT], $imported->pluck('program_id')->unique()->values()->sort()->values()->all());
        $row = collect($data['subjects'])->firstWhere('curriculum_id', $ids[0]);
        $this->assertSame('Original  Title', $row['title']);
        $this->assertSame('0', $row['laboratory_units']);
        $this->assertSame('-', $row['prerequisites']);
        $this->get('/?curriculum='.$ids[1])->assertOk()->assertSee('Bachelor of Science in Agriculture')->assertSee('Original  Title');
        Storage::disk('local')->assertExists('curriculum-imports/sources/'.$ids[0].'.pdf');
    }

    public function test_save_is_idempotent_and_duplicate_pdf_for_a_program_is_rejected(): void
    {
        $this->mock(ProgramOfStudyExtractor::class)->shouldReceive('extract')->once()->andReturn($this->extraction());
        $store = app(ImportStore::class);
        $preview = $store->preview($this->pdf(), $this->metadata(), 'owner');
        $id = $store->save($preview['token'], 'owner', $preview['subjects']);
        $this->assertSame($id, $store->save($preview['token'], 'owner', $preview['subjects']));
        $this->assertSame(1, CurriculumProposal::where('record_id', $id)->count());
        $this->assertSame([], Storage::disk('local')->files('curriculum-imports/records'));
        // Retrying a successful save leaves the retained PDF in place.
        Storage::disk('local')->assertExists('curriculum-imports/sources/'.$id.'.pdf');
        $this->expectException(ValidationException::class);
        $store->preview($this->pdf(), $this->metadata(), 'owner');
    }

    public function test_failed_save_deletes_only_the_pdf_this_save_created(): void
    {
        $this->mock(ProgramOfStudyExtractor::class)->shouldReceive('extract')->once()->andReturn($this->extraction());
        $store = app(ImportStore::class);
        $preview = $store->preview($this->pdf(), $this->metadata(), 'owner');
        $draft = $store->draft($preview['token'], 'owner');
        $source = 'curriculum-imports/sources/'.$draft['id'].'.pdf';
        config(['curriculum_publication.programs' => []]); // Makes saving the database row fail.
        try {
            $store->save($preview['token'], 'owner', $preview['subjects']);
            $this->fail('The save should fail without a program mapping.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('publication', $exception->errors());
        }
        Storage::disk('local')->assertMissing($source);
        Storage::disk('local')->assertExists($draft['path']); // The upload stays so the user can retry.
        $this->assertSame(0, CurriculumProposal::count());
    }

    public function test_failed_save_keeps_a_pdf_that_already_existed(): void
    {
        $this->mock(ProgramOfStudyExtractor::class)->shouldReceive('extract')->once()->andReturn($this->extraction());
        $store = app(ImportStore::class);
        $preview = $store->preview($this->pdf(), $this->metadata(), 'owner');
        $source = 'curriculum-imports/sources/'.$store->draft($preview['token'], 'owner')['id'].'.pdf';
        Storage::disk('local')->put($source, 'retained before this save');
        config(['curriculum_publication.programs' => []]); // Makes saving the database row fail.
        try {
            $store->save($preview['token'], 'owner', $preview['subjects']);
            $this->fail('The save should fail without a program mapping.');
        } catch (ValidationException) {
        }
        $this->assertSame('retained before this save', Storage::disk('local')->get($source));
        $this->assertSame(0, CurriculumProposal::count());
    }

    public function test_draft_owner_and_expiry_are_checked(): void
    {
        $this->mock(ProgramOfStudyExtractor::class)->shouldReceive('extract')->once()->andReturn($this->extraction());
        $store = app(ImportStore::class);
        $preview = $store->preview($this->pdf(), $this->metadata(), 'owner');
        try {
            $store->save($preview['token'], 'another owner', $preview['subjects']);
            $this->fail('A different session must not save the draft.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('pdf', $exception->errors());
        }
        Cache::forget('curriculum-import:'.$preview['token']);
        $this->expectException(ValidationException::class);
        $store->save($preview['token'], 'owner', $preview['subjects']);
    }

    public function test_missing_placement_and_elective_groups_are_reported(): void
    {
        $checklistRows = app(ChecklistRows::class);
        $rows = $this->extraction()['subjects'];
        $rows[0]['year_level'] = null;
        try {
            $checklistRows->validate($rows, [2]);
            $this->fail('Checklist year is required.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rows.0.year_level', $exception->errors());
        }
        $rows[0]['entry_type'] = 'Elective option';
        try {
            $checklistRows->validate($rows, [2]);
            $this->fail('Elective option group is required.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rows.0.elective_group', $exception->errors());
        }
    }

    public function test_expired_preview_cleanup_does_not_remove_saved_sources_or_live_drafts(): void
    {
        $disk = Storage::disk('local');
        $expired = 'curriculum-imports/drafts/11111111-1111-1111-1111-111111111111.pdf';
        $live = 'curriculum-imports/drafts/22222222-2222-2222-2222-222222222222.pdf';
        $disk->put($expired, 'expired');
        $disk->put($live, 'live');
        $disk->put('curriculum-imports/sources/saved.pdf', 'retained');
        touch($disk->path($expired), now()->subHours(4)->timestamp);
        touch($disk->path($live), now()->subHours(4)->timestamp);
        Cache::put('curriculum-import:22222222-2222-2222-2222-222222222222', ['active' => true], 300);
        $this->artisan('curriculum:prune-import-drafts')->assertSuccessful();
        $disk->assertMissing($expired);
        $disk->assertExists($live);
        $disk->assertExists('curriculum-imports/sources/saved.pdf');
    }

    public function test_real_bsit_pdf_extraction_matches_the_reviewed_reference(): void
    {
        $path = getenv('BSIT_REFERENCE_PDF') ?: 'C:/Users/NitroV/Downloads/Curriculum Revision for the BSIT program_ver after CHEDRO review 2024.pdf';
        if (! is_file($path)) {
            $this->markTestSkipped('Set BSIT_REFERENCE_PDF to run the real PDF extraction check.');
        }
        $result = app(ProgramOfStudyExtractor::class)->extract($path, null, null);
        $baseline = json_decode(file_get_contents(database_path('imports/bsit-program-of-study.json')), true);
        $this->assertSame([12, 13, 14], $result['pages']);
        $this->assertCount(68, $result['subjects']);
        foreach ($baseline['subjects'] as $index => $expected) {
            // The baseline keeps the printed cells. A blank or dash cell is read as 0 when the other
            // cell equals the printed total (42 lecture-only subjects print "-" for Lab).
            foreach (['lecture_units' => 'laboratory_units', 'laboratory_units' => 'lecture_units'] as $empty => $other) {
                if (in_array($expected[$empty], ['', '-'], true) && (string) $expected[$other] === (string) $expected['units']) {
                    $expected[$empty] = '0';
                }
            }
            foreach (ChecklistRows::FIELDS as $field) {
                if ($field === 'specialization') {
                    $this->assertNull($result['subjects'][$index][$field] ?? null);
                    continue;
                }
                $this->assertEquals($expected[$field], $result['subjects'][$index][$field], "Row {$index}, {$field}");
            }
        }
        $this->assertCount(2, $result['review_notes']);
    }

    public function test_psychology_pdf_captures_units_when_columns_change_between_pages(): void
    {
        $path = getenv('PSYCHOLOGY_REFERENCE_PDF');
        if (! $path || ! is_file($path)) {
            $this->markTestSkipped('Set PSYCHOLOGY_REFERENCE_PDF to the supplied Psychology curriculum PDF.');
        }
        $result = app(ProgramOfStudyExtractor::class)->extract($path, null, null);
        $this->assertSame([12, 13, 14, 15], $result['pages']);
        $this->assertCount(41, $result['subjects']);
        foreach ($result['subjects'] as $row) {
            $this->assertNotNull($row['units'], $row['code']);
            $this->assertNotNull($row['year_level'], $row['code']);
            $this->assertNotNull($row['semester'], $row['code']);
        }
        $rows = collect($result['subjects'])->keyBy('code');
        foreach (['PSYCH 2104' => 5, 'PSYCH 2120' => 3, 'PSYCH 3140' => 5,
            'PSYCH 4399A' => 3, 'PSYCH 4135' => 4, 'NSTP 1100' => 3, 'NSTP 1200' => 3] as $code => $units) {
            $this->assertSame($units, $rows[$code]['units'], $code);
        }
        $this->assertSame(3, $rows['PSYCH 3190']['semester']);
        $this->assertSame([21, 19, 18, 16, 17, 20, 3, 6, 7], array_column($result['semester_totals'], 'units'));
        $this->assertTrue(collect($result['source_rows'])->contains(fn ($row) => $row['cells']['units'] === '[3]'));
        $this->assertCount(4, $result['review_notes']);
    }

    public function test_standalone_bafil_checklist_preserves_wrapped_codes_and_laboratory_units(): void
    {
        $path = getenv('BAFIL_REFERENCE_PDF') ?: 'C:/Users/NitroV/Desktop/Extracted Contents Noted/College of Arts and Social Sciences/bafil-curriculum-bsba-format.pdf';
        if (! is_file($path)) {
            $this->markTestSkipped('Set BAFIL_REFERENCE_PDF to the standalone BAFIL checklist.');
        }
        $result = app(ProgramOfStudyExtractor::class)->extract($path, null, null);
        $this->assertSame([1, 2, 3, 4], $result['pages']);
        $this->assertCount(51, $result['subjects']);
        $this->assertSame(149, array_sum(array_column($result['subjects'], 'units')));
        $this->assertSame([], $result['review_notes']);
        $rows = collect($result['subjects'])->keyBy('code');
        $this->assertSame('0', $rows['BAFIL 2201']['lecture_units']);
        $this->assertSame('3', $rows['BAFIL 2201']['laboratory_units']);
        $this->assertSame('Sining ng Pagtatanghal', $rows['BAFIL ELEK1']['title']);
        $this->assertSame('Tesis 1', $rows['BAFIL 4400 A']['title']);
        $this->assertSame(3, $rows['BAFIL 4398']['semester']);
        $this->assertSame([23, 23, 20, 20, 21, 21, 3, 12, 6], array_column($result['semester_totals'], 'units'));
        foreach ($result['subjects'] as $row) {
            $this->assertNotEmpty($row['title'], $row['code']);
            $this->assertNotNull($row['units'], $row['code']);
        }
        $this->assertSame($result, app(ProgramOfStudyExtractor::class)->extract($path, 1, 4));
        app(ChecklistRows::class)->validate($result['subjects'], $result['pages']);
    }

    public function test_standalone_agriculture_checklist_defaults_only_absent_lab_columns(): void
    {
        $path = getenv('AGRICULTURE_REFERENCE_PDF') ?: 'C:/Users/NitroV/Desktop/Extracted Contents Noted/College of Agriculture/bachelor-of-science-in-agriculture --.pdf';
        if (! is_file($path)) {
            $this->markTestSkipped('Set AGRICULTURE_REFERENCE_PDF to the standalone Agriculture checklist.');
        }
        $result = app(ProgramOfStudyExtractor::class)->extract($path, null, null);
        $this->assertSame([1, 2, 3, 4, 5], $result['pages']);
        $this->assertCount(59, $result['subjects']);
        $this->assertSame(169, array_sum(array_column($result['subjects'], 'units')));
        $this->assertCount(5, $result['review_notes']);
        foreach ($result['review_notes'] as $note) {
            $this->assertStringContainsString('No Lab column', $note['message']);
        }
        foreach ($result['subjects'] as $row) {
            $this->assertSame('0', $row['laboratory_units']);
            $this->assertSame((string) $row['units'], $row['lecture_units']);
            $this->assertNotEmpty($row['title'], $row['code']);
            $this->assertNotNull($row['units'], $row['code']);
            $this->assertSame('Checklist course', $row['entry_type']);
        }
        $rows = collect($result['subjects'])->keyBy('code');
        $this->assertSame('Thesis 3/Major Practice 3 (Manuscript and Defense)', $rows['AGRIC 4400C/ 4401C']['title']);
        $this->assertSame(2, $rows['PE 2115']['semester']);
        $this->assertSame(2, $rows['PE 2115']['year_level']);
        $this->assertSame(3, $rows['AGRIC 1102']['semester']);
        $this->assertSame([23, 23, 3, 23, 23, 21, 23, 3, 19, 8], array_column($result['semester_totals'], 'units'));
        $this->assertTrue(collect($result['source_rows'])->every(fn ($row) => $row['cells']['laboratory_units'] === ''));
        $this->assertSame($result, app(ProgramOfStudyExtractor::class)->extract($path, 1, 5));
        app(ChecklistRows::class)->validate($result['subjects'], $result['pages']);
    }

    public function test_entrepreneurship_checklist_splits_ocr_codes_and_reads_units_in_parentheses(): void
    {
        $path = getenv('ENTREPRENEURSHIP_REFERENCE_PDF') ?: 'C:/Users/NitroV/Desktop/contents noted the actual one/mga new curriculum na wala pa sa syste/College of Business Administration and Accountancy/Bachelor_of_Science_in_Entrepreneurship.pdf';
        if (! is_file($path)) {
            $this->markTestSkipped('Set ENTREPRENEURSHIP_REFERENCE_PDF to the BS Entrepreneurship checklist.');
        }
        $result = app(ProgramOfStudyExtractor::class)->extract($path, null, null);
        $rows = collect($result['subjects'])->keyBy('code');
        $this->assertCount(46, $result['subjects']);

        // The text layer prints "SOCSCi" (OCR lowercase i) with "1110" on the next line: still its own subject.
        $this->assertSame(['Understanding the Seif', '3', '0', 3], [$rows['PSYCH 1100']['title'],
            $rows['PSYCH 1100']['lecture_units'], $rows['PSYCH 1100']['laboratory_units'], $rows['PSYCH 1100']['units']]);
        $this->assertSame(['Ethics', '3', '0', 3], [$rows['SOCSCi 1110']['title'],
            $rows['SOCSCi 1110']['lecture_units'], $rows['SOCSCi 1110']['laboratory_units'], $rows['SOCSCi 1110']['units']]);

        // Units printed in parentheses, e.g. (3), are captured as numbers; the source rows keep the notation.
        $this->assertSame(['3', '0', 3], [$rows['MKTG 1000']['lecture_units'], $rows['MKTG 1000']['laboratory_units'], $rows['MKTG 1000']['units']]);
        $this->assertSame(['2', '1', 3], [$rows['ACCTG 1000']['lecture_units'], $rows['ACCTG 1000']['laboratory_units'], $rows['ACCTG 1000']['units']]);
        $this->assertSame(['3', '0', 3], [$rows['NSTP 1100']['lecture_units'], $rows['NSTP 1100']['laboratory_units'], $rows['NSTP 1100']['units']]);
        $this->assertSame([17, 20, 6, 17, 17, 21, 15, 17, 5], array_column($result['semester_totals'], 'units'));
        $this->assertTrue(collect($result['source_rows'])->contains(fn ($row) => $row['cells']['lecture_units'] === '(3)'));

        // Printed subtotals leave out units in parentheses (17 without NSTP 1100's (3)), so no mismatch is reported.
        $messages = array_column($result['review_notes'], 'message');
        $this->assertSame([], preg_grep('/do not match the printed subtotal/', $messages));
        foreach (['MKTG 1000', 'ACCTG 1000', 'NSTP 1100'] as $code) {
            $this->assertCount(1, preg_grep('/^'.preg_quote($code, '/').': the PDF prints units in parentheses/', $messages), $code);
        }
        foreach ($result['subjects'] as $row) {
            $this->assertMatchesRegularExpression('/^\d+$/', $row['lecture_units'], $row['code']);
            $this->assertMatchesRegularExpression('/^\d+$/', $row['laboratory_units'], $row['code']);
            $this->assertNotNull($row['units'], $row['code']);
            $this->assertArrayNotHasKey('_units_in_parentheses', $row);
        }
    }

    public function test_mathematics_checklist_keeps_a_wrapped_mixed_case_elective_code_as_its_own_subject(): void
    {
        $path = getenv('MATH_COMPUTER_APPLICATION_REFERENCE_PDF') ?: 'C:/Users/NitroV/Desktop/contents noted the actual one/mga new curriculum na wala pa sa syste/College of Science/Bachelor_of_Science_in_Mathematics_major_in_COMPUTER_APPLICATION_TRACK.pdf';
        if (! is_file($path)) {
            $this->markTestSkipped('Set MATH_COMPUTER_APPLICATION_REFERENCE_PDF to the BS Mathematics (Computer Application) checklist.');
        }
        $result = app(ProgramOfStudyExtractor::class)->extract($path, null, null);
        $rows = collect($result['subjects'])->keyBy('code');
        $this->assertCount(51, $result['subjects']);

        // "Math Elective" / "3" is a mixed-case code whose number wraps to the next line. Its line prints its own
        // units, and MATH 3411 above it already has its total, so it is a new subject and not joined to MATH 3411.
        $fields = fn (string $code) => array_values(array_intersect_key($rows[$code], array_flip([
            'title', 'lecture_units', 'laboratory_units', 'units', 'prerequisites', 'year_level', 'semester',
        ])));
        $this->assertSame(['Abstract Algebra il', '3', '0', 3, 'MATH 2410', 3, 2], $fields('MATH 3411'));
        $this->assertSame(['This was blank', '3', '0', 3, 'NONE', 3, 2], $fields('Math Elective 3'));

        $messages = array_column($result['review_notes'], 'message');
        $this->assertSame([], preg_grep('/do not match the printed subtotal/', $messages));
    }

    public function test_management_accounting_checklist_keeps_a_subject_whose_title_mentions_total(): void
    {
        $path = getenv('MANAGEMENT_ACCOUNTING_REFERENCE_PDF') ?: 'C:/Users/NitroV/Desktop/contents noted the actual one/mga new curriculum na wala pa sa syste/College of Business Administration and Accountancy/Bachelor_of_Science_in_Management_Accounting.pdf';
        if (! is_file($path)) {
            $this->markTestSkipped('Set MANAGEMENT_ACCOUNTING_REFERENCE_PDF to the BS Management Accounting checklist.');
        }
        $result = app(ProgramOfStudyExtractor::class)->extract($path, null, null);
        $this->assertCount(56, $result['subjects']);

        // "CBMEC / 2100  Operations Management and Total / Quality Management  3 0 3" is a subject with its own units,
        // not the semester subtotal. It was dropped, and its 3 units were recorded as a second 2nd Year 1st Sem subtotal.
        $row = collect($result['subjects'])->firstWhere('code', 'CBMEC 2100');
        $this->assertNotNull($row);
        $this->assertSame(
            ['Operations Management and Total Quality Management', '3', '0', 3, 'STAT 1200', 2, 1],
            [$row['title'], $row['lecture_units'], $row['laboratory_units'], $row['units'], $row['prerequisites'],
                $row['year_level'], $row['semester']],
        );
        $this->assertSame([23, 23, 20, 23, 21, 21, 21, 9], array_column($result['semester_totals'], 'units'));

        $messages = array_column($result['review_notes'], 'message');
        $this->assertSame([], preg_grep('/do not match the printed subtotal/', $messages));
    }
}
