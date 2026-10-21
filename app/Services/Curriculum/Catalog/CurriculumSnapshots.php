<?php

namespace App\Services\Curriculum\Catalog;

use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\CurriculumPublication;
use Illuminate\Support\Collection;

class CurriculumSnapshots
{
    public function all(): Collection
    {
        return CurriculumPublication::whereNull('removed_at')->get()->toBase()
            ->concat(CurriculumProposal::open()->get());
    }

    public function find(string $id): CurriculumPublication|CurriculumProposal
    {
        return CurriculumPublication::where('record_id', $id)->whereNull('removed_at')->first()
            ?? CurriculumProposal::open()->where('record_id', $id)->firstOrFail();
    }
}
