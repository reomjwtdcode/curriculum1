<?php

namespace App\Services\Curriculum\Catalog;

class ListService
{
    // Status names and labels live in App\Services\Curriculum\Approval\ApprovalStatus::LABELS.
    public const SORTS = [
        'name_asc' => 'Alphabetical: A to Z', 'name_desc' => 'Alphabetical: Z to A',
        'created_desc' => 'Created date: newest first', 'created_asc' => 'Created date: oldest first',
        'edited_desc' => 'Edited date: newest first', 'edited_asc' => 'Edited date: oldest first',
    ];

    /** Sorts curriculum rows by name or by created/edited date; rows without a date go last. */
    public function sort(array $rows, string $sort): array
    {
        usort($rows, function ($left, $right) use ($sort) {
            $name = static fn ($row) => mb_strtolower(($row['program_name'] ?? '').'|'.($row['label'] ?? ''));
            if (str_starts_with($sort, 'name_')) {
                $comparison = strnatcasecmp($name($left), $name($right));
            } else {
                $field = str_starts_with($sort, 'edited_') ? 'edited_at' : 'created_at';
                $leftDate = $left[$field] ?? null;
                $rightDate = $right[$field] ?? null;
                // Records without a known date stay at the end in either direction.
                if (! $leftDate || ! $rightDate) {
                    return ($leftDate ? 0 : 1) <=> ($rightDate ? 0 : 1)
                        ?: strnatcasecmp($name($left), $name($right))
                        ?: strcmp($left['id'], $right['id']);
                }
                $comparison = strtotime($leftDate) <=> strtotime($rightDate);
            }
            if (str_ends_with($sort, '_desc')) {
                $comparison *= -1;
            }

            return $comparison ?: strnatcasecmp($name($left), $name($right))
                ?: (($right['version'] ?? 0) <=> ($left['version'] ?? 0))
                ?: strcmp($left['id'], $right['id']);
        });

        return $rows;
    }
}
