<?php

namespace App\Services\Curriculum\Export;

/**
 * The two Program of Study outputs, built from one layout (docs/superpowers/specs/2026-11-24-program-of-study-versions-design.md):
 * - ChedSubmission: sent to CHED while the curriculum is Waiting for CHED (the Contents Noted checklist), with the
 *   Chair's semester comments in the NOTE rows.
 * - Final: the official Program of Study after CHED noted the contents; the OAD Checklist is based on it.
 */
enum ProgramOfStudyVersion: string
{
    case ChedSubmission = 'ched-submission';
    case Final = 'final';

    /** The Gate that decides who may download this version. */
    public function ability(): string
    {
        return match ($this) {
            self::ChedSubmission => 'download-ched-submission',
            self::Final => 'download-curriculum',
        };
    }
}
