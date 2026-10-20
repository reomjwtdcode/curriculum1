<?php

namespace Tests\Feature;

use App\Services\Curriculum\Validation\CurriculumFilename;
use App\Services\Curriculum\Import\CurriculumImportStore;
use App\Services\Curriculum\Import\ProgramOfStudyExtractor;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CurriculumFilenameTest extends TestCase
{
    public function test_case_separators_and_suffixes_are_allowed(): void
    {
        $validator = new CurriculumFilename();
        foreach (['Bachelor_of_Science_in_Biology_major_in_biotechnology.pdf', '2024 bachelor-of-science-in-biology-major-in-BIOTECHNOLOGY-revised.pdf'] as $name) {
            $validator->validate($name, ['base_program_name' => 'Bachelor of Science in Biology', 'major_name' => 'Biotechnology']);
        }
        $validator->validate('Bachelor of Science in Information Technology 2024.pdf', ['base_program_name' => 'Bachelor of Science in Information Technology', 'major_name' => null]);
        $this->addToAssertionCount(3);
    }

    public function test_wrong_or_missing_major_and_partial_program_are_rejected(): void
    {
        foreach (['Bachelor of Science in Biology.pdf', 'Bachelor of Science in Biology major in Botany.pdf', 'Bachelor of Science in Biology major in Biotechnologys.pdf', 'BS Biology major in Biotechnology.pdf'] as $name) {
            try {
                (new CurriculumFilename())->validate($name, ['base_program_name' => 'Bachelor of Science in Biology', 'major_name' => 'Biotechnology']);
                $this->fail('Filename should be rejected.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('pdf', $exception->errors());
            }
        }
    }

    public function test_mismatch_blocks_extraction_in_the_store(): void
    {
        $this->mock(ProgramOfStudyExtractor::class)->shouldNotReceive('extract');
        $this->expectException(ValidationException::class);
        app(CurriculumImportStore::class)->preview(
            UploadedFile::fake()->createWithContent('wrong-program.pdf', '%PDF-1.4 example'),
            ['program' => 'bachelor-of-science-in-information-technology', 'title' => 'Test'],
            'owner',
        );
    }
}
