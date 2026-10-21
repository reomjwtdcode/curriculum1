<?php

namespace App\Services\Curriculum\Approval;

class CurriculumRemarks
{
    /** Parent records must already be filtered to the viewer's permitted curricula. */
    public function collect(array $record, array $permittedRecords = []): array
    {
        $remarks = [];
        $visited = [];
        while ($record !== []) {
            $id = $record['id'] ?? '';
            if (isset($visited[$id])) {
                break;
            }
            $visited[$id] = true;
            $history = array_reverse($record['approval_history'] ?? []);
            $current = trim($record['approval_remarks'] ?? '');
            if ($current !== '' && ! collect($history)->contains(fn ($event) => trim($event['remarks'] ?? '') === $current)) {
                $history = [['remarks' => $current, 'at' => null], ...$history];
            }
            foreach ($history as $event) {
                if (trim($event['remarks'] ?? '') !== '') {
                    $remarks[] = ['text' => $event['remarks'], 'at' => $event['at'] ?? null,
                        'version' => ($record['is_proposal'] ?? false) ? null : ($record['version'] ?? 1)];
                }
            }
            $record = $permittedRecords[$record['revision_of'] ?? ''] ?? [];
        }

        return $remarks;
    }
}
