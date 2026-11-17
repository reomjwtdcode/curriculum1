<?php

namespace App\Services\Curriculum\Approval;

class Remarks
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
            $history = array_reverse($record['approval_history'] ?? [], true);
            $current = trim($record['approval_remarks'] ?? '');
            if ($current !== '' && ! collect($history)->contains(fn ($event) => trim($event['remarks'] ?? '') === $current)) {
                $history = ['current' => ['remarks' => $current, 'at' => null]] + $history;
            }
            foreach ($history as $key => $event) {
                if (trim($event['remarks'] ?? '') !== '') {
                    $remarks[] = ['text' => $event['remarks'], 'at' => $event['at'] ?? null,
                        'return_reason' => $event['return_reason'] ?? null,
                        'version' => ($record['is_proposal'] ?? false) ? null : ($record['version'] ?? 1),
                        'record_id' => $id, 'remark_key' => (string) $key, 'review_token' => ReviewManagement::token($record)];
                }
            }
            $record = $permittedRecords[$record['revision_of'] ?? ''] ?? [];
        }

        return $remarks;
    }
}
