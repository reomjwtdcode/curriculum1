<?php

namespace App\Models\Cais;

/** BOR Resolution No. and form code that OAD (Admin) enters for one approved curriculum version. */
class OadDetail extends CaisModel
{
    protected $table = 'curriculum_oad_details';

    protected $fillable = ['record_id', 'bor_resolution', 'form_code', 'updated_by'];

    /** @return array{bor_resolution: ?string, form_code: ?string, complete: bool} */
    public static function forDisplay(?self $detail): array
    {
        $bor = $detail?->bor_resolution;
        $formCode = $detail?->form_code;

        return ['bor_resolution' => $bor, 'form_code' => $formCode, 'complete' => $bor !== null && $formCode !== null];
    }
}
