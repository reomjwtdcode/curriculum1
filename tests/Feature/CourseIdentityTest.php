<?php

namespace Tests\Feature;

use App\Services\Curriculum\Validation\CourseIdentity;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CourseIdentityTest extends TestCase
{
    public function test_placeholder_slots_remain_separate_and_cannot_be_used_as_course_or_option_codes(): void
    {
        $service = app(CourseIdentity::class);
        $original = [
            ['code' => 'ITELEC 4____', 'title' => 'IT Elective 1', 'entry_type' => 'Elective slot'],
            ['code' => 'ITELEC 4____', 'title' => 'IT Elective 2', 'entry_type' => 'Elective slot'],
        ];
        $this->assertSame($original, $service->validate($original));
        $rows = $service->editorRows('slots', $original);
        $this->assertSame(array_reverse($original), $service->validate(array_reverse($rows), $original, 'slots'));
        foreach (['Checklist course', 'Elective option'] as $type) {
            try {
                $service->validate([[...$rows[0], 'entry_type' => $type]], $original, 'slots');
                $this->fail('A placeholder was accepted as a real course.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('rows.0.code', $exception->errors());
            }
        }
        $this->expectException(ValidationException::class);
        $service->validate([[...$rows[0], 'code' => 'MATH 4____']], $original, 'slots');
    }

    public function test_pathfit_accepts_one_to_four_digits_without_unlocking_prefixes(): void
    {
        $service = app(CourseIdentity::class);
        $this->assertSame('PATHFIT 1', $service->validate([['code' => 'PATHFIT 1']])[0]['code']);
        $original = [['code' => 'PATHFit 1']];
        $row = $service->editorRows('pathfit-source', $original)[0];
        $this->assertSame('PATHFit 2', $service->validate([[...$row, 'code' => 'PATHFit 2']], $original, 'pathfit-source')[0]['code']);
        $this->assertSame('PATHFit 1100', $service->validate([[...$row, 'code' => 'PATHFit 1100']], $original, 'pathfit-source')[0]['code']);
        foreach (['PATHFIT 12345', 'PATHFIT 1.5', 'PATHFIT -1'] as $code) {
            try {
                $service->validate([['code' => $code]]);
                $this->fail('Invalid PATHFIT code accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('rows.0.code', $exception->errors());
            }
        }
        $this->expectException(ValidationException::class);
        $service->validate([[...$row, 'code' => 'MATH 1100']], $original, 'pathfit-source');
    }

    public function test_nstp_accepts_one_to_four_digits_without_unlocking_prefixes(): void
    {
        $service = app(CourseIdentity::class);
        $this->assertSame('NSTP 1', $service->validate([['code' => 'NSTP 1']])[0]['code']);
        $this->assertSame('NSTP 1100', $service->validate([['code' => 'NSTP 1100']])[0]['code']);
        $this->assertSame('NSTP 0010', $service->validate([['code' => 'NSTP 0010']])[0]['code']);
        $original = [['code' => 'Nstp 1']];
        $row = $service->editorRows('nstp-source', $original)[0];
        $this->assertSame('Nstp 2', $service->validate([[...$row, 'code' => 'Nstp 2']], $original, 'nstp-source')[0]['code']);
        $this->assertSame('Nstp 1100', $service->validate([[...$row, 'code' => 'Nstp 1100']], $original, 'nstp-source')[0]['code']);
        $fourDigitSource = [['code' => 'Nstp 1100']];
        $fourDigitRow = $service->editorRows('nstp-four-digit', $fourDigitSource)[0];
        $this->assertSame('Nstp 2', $service->validate([[...$fourDigitRow, 'code' => 'Nstp 2']], $fourDigitSource, 'nstp-four-digit')[0]['code']);
        foreach (['NSTP 12345', 'NSTP 1.5', 'NSTP -1'] as $code) {
            try {
                $service->validate([['code' => $code]]);
                $this->fail('Invalid NSTP code accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('rows.0.code', $exception->errors());
            }
        }
        $this->expectException(ValidationException::class);
        $service->validate([[...$row, 'code' => 'MATH 1100']], $original, 'nstp-source');
    }

    public function test_all_prefixes_accept_one_to_four_digits_and_preserve_leading_zeros_in_new_and_existing_subjects(): void
    {
        $service = app(CourseIdentity::class);
        foreach (['GEELC', 'COMM', 'MS', 'NSTP', 'PATHFIT'] as $prefix) {
            foreach ([[], [['code' => $prefix.' 1100']]] as $original) {
                foreach (['1', '12', '123', '1234', '0', '00', '001', '0010'] as $number) {
                    $code = $prefix.' '.$number;
                    $this->assertSame($code, $service->validate([['code' => $code]], $original)[0]['code']);
                }
                foreach (['12345', '123456'] as $number) {
                    try {
                        $service->validate([['code' => $prefix.' '.$number]], $original);
                        $this->fail('Invalid catalog number length was accepted.');
                    } catch (ValidationException $exception) {
                        $this->assertSame(['The catalog number must contain 1 to 4 digits.'], $exception->errors()['rows.0.code']);
                    }
                }
            }
        }
    }

    public function test_only_the_number_can_change_and_source_references_survive_reordering(): void
    {
        $service = app(CourseIdentity::class);
        $original = [['code' => 'COMSCI 1100'], ['code' => 'FTECH 4400B']];
        $rows = $service->editorRows('version-one', $original);
        $rows[0]['code'] = 'COMSCI 1200';
        $rows[1]['code'] = 'FTECH 4401B';
        $saved = $service->validate(array_reverse($rows), $original, 'version-one');
        $this->assertSame(['FTECH 4401B', 'COMSCI 1200'], array_column($saved, 'code'));
        $this->assertArrayNotHasKey('origin_token', $saved[0]);
        $saved[] = ['origin_token' => null, 'code' => 'MATH 1100'];
        $this->assertCount(3, $service->validate($saved, [], 'version-two'));
    }

    public function test_prefix_suffix_invalid_numbers_and_forged_references_are_rejected(): void
    {
        $service = app(CourseIdentity::class);
        $original = [['code' => 'FTECH 4400B']];
        $row = $service->editorRows('version-one', $original)[0];
        foreach ([
            [...$row, 'code' => 'MATH 4400B'], [...$row, 'code' => 'FTECH 4400C'],
            [...$row, 'code' => 'FTECH 44.1B'], [...$row, 'code' => 'FTECH -1B'],
            [...$row, 'origin_token' => 'forged'],
            [...$service->editorRows('another-version', $original)[0]],
        ] as $invalid) {
            try {
                $service->validate([$invalid], $original, 'version-one');
                $this->fail('Invalid subject identity was accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('rows.0.code', $exception->errors());
            }
        }
        $this->expectException(ValidationException::class);
        $service->validate([$row, $row], $original, 'version-one');
    }

    public function test_nonstandard_source_codes_are_preserved_and_new_codes_need_both_parts(): void
    {
        $service = app(CourseIdentity::class);
        $original = [['code' => 'NSTP I']];
        $row = $service->editorRows('one', $original)[0];
        $this->assertSame('NSTP I', $service->validate([$row], $original, 'one')[0]['code']);
        $this->expectException(ValidationException::class);
        $service->validate([['code' => 'MATH']]);
    }
}
