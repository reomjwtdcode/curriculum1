<?php

namespace App\Models\Cais;

/**
 * Details printed on the Program of Study and OAD Checklist for one curriculum version, from Waiting for CHED on:
 * the BOR Resolution No. and form code that OAD (Admin) enters, and the date CHED noted the contents.
 */
class OadDetail extends CaisModel
{
    protected $table = 'curriculum_oad_details';

    protected $fillable = ['record_id', 'bor_resolution', 'form_code', 'ched_noted_on', 'updated_by'];

    protected $casts = ['ched_noted_on' => 'date:Y-m-d'];

    /**
     * "complete" means the OAD Checklist has what it needs (BOR number and form code); the CHED date is separate.
     *
     * @return array{bor_resolution: ?string, form_code: ?string, ched_noted_on: ?string, complete: bool}
     */
    public static function forDisplay(?self $detail): array
    {
        $bor = $detail?->bor_resolution;
        $formCode = $detail?->form_code;

        return [
            'bor_resolution' => $bor, 'form_code' => $formCode,
            'ched_noted_on' => $detail?->ched_noted_on?->format('Y-m-d'),
            'complete' => $bor !== null && $formCode !== null,
        ];
    }
}
