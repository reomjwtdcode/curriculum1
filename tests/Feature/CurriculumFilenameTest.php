<?php

namespace Tests\Feature;

use App\Services\Curriculum\Import\ImportStore;
use App\Services\Curriculum\Import\ProgramOfStudyExtractor;
use App\Services\Curriculum\Validation\Filename;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CurriculumFilenameTest extends TestCase
{
    private const MATH_NO_MAJOR = ['base_program_name' => 'Bachelor of Science in Mathematics', 'major_name' => null];

    private const MATH_MAJORS = [
        ['base_program_name' => 'Bachelor of Science in Mathematics', 'major_name' => 'COMPUTER APPLICATION TRACK'],
        ['base_program_name' => 'Bachelor of Science in Mathematics', 'major_name' => 'BIOMATHEMATICS'],
    ];

    public function test_case_separators_and_suffixes_are_allowed(): void
    {
        $validator = new Filename();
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
                (new Filename())->validate($name, ['base_program_name' => 'Bachelor of Science in Biology', 'major_name' => 'Biotechnology']);
                $this->fail('Filename should be rejected.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('pdf', $exception->errors());
            }
        }
    }

    public function test_no_major_choice_rejects_a_filename_named_for_one_of_the_programs_majors(): void
    {
        try {
            (new Filename())->validate('Bachelor_of_Science_in_Mathematics_major_in_BIOMATHEMATICS.pdf', self::MATH_NO_MAJOR, self::MATH_MAJORS);
            $this->fail('A file named for the BIOMATHEMATICS major should be rejected when no major is chosen.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('BIOMATHEMATICS', $exception->errors()['pdf'][0]);
        }
    }

    public function test_no_major_choice_still_accepts_a_filename_without_a_major(): void
    {
        (new Filename())->validate('Bachelor_of_Science_in_Mathematics_2024.pdf', self::MATH_NO_MAJOR, self::MATH_MAJORS);
        $this->addToAssertionCount(1);
    }

    public function test_chosen_major_still_accepts_its_own_filename(): void
    {
        $biomathematics = ['base_program_name' => 'Bachelor of Science in Mathematics', 'major_name' => 'BIOMATHEMATICS'];
        (new Filename())->validate('Bachelor_of_Science_in_Mathematics_major_in_BIOMATHEMATICS.pdf', $biomathematics, self::MATH_MAJORS);
        $this->addToAssertionCount(1);
    }

    public function test_no_major_choice_with_a_major_filename_blocks_extraction_in_the_store(): void
    {
        Storage::fake('local');
        $this->mock(ProgramOfStudyExtractor::class)->shouldNotReceive('extract');
        try {
            app(ImportStore::class)->preview(
                UploadedFile::fake()->createWithContent('Bachelor_of_Science_in_Mathematics_major_in_BIOMATHEMATICS.pdf', '%PDF-1.4 example'),
                ['program' => 'bachelor-of-science-in-mathematics', 'title' => 'Test'],
                'owner',
            );
            $this->fail('The import should refuse a BIOMATHEMATICS file saved under No major / track.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('BIOMATHEMATICS', $exception->errors()['pdf'][0]);
        }
    }

    public function test_mismatch_blocks_extraction_in_the_store(): void
    {
        $this->mock(ProgramOfStudyExtractor::class)->shouldNotReceive('extract');
        $this->expectException(ValidationException::class);
        app(ImportStore::class)->preview(
            UploadedFile::fake()->createWithContent('wrong-program.pdf', '%PDF-1.4 example'),
            ['program' => 'bachelor-of-science-in-information-technology', 'title' => 'Test'],
            'owner',
        );
    }
}
