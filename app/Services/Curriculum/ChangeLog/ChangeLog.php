<?php

namespace App\Services\Curriculum\ChangeLog;

use App\Models\Cais\ChangeLogEntry;
use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\CurriculumPublication;
use App\Models\User;
use App\Services\Curriculum\Approval\ApprovalStatus;
use Illuminate\Support\Collection;

/**
 * The change log (logsheet) of a curriculum series: who changed what, and when (MD/29_Change_Log.md).
 *
 * Services call add() inside the database transaction that makes the change, so a failed change leaves no line.
 * Lines are never edited or deleted. Private working drafts ("Save unfinished draft") are not logged.
 * OLOI remark text is not copied (Admin can delete remarks); the line only says that remarks were given.
 * The Chair's semester notes are copied: only the Chair writes them and nobody else deletes them.
 */
class ChangeLog
{
    public const CREATE = 'create';

    public const START_PROPOSAL = 'start-proposal';

    public const EDIT = 'edit';

    public const SUBMIT = 'submit';

    public const APPROVE_OLOI = 'approve-oloi';

    public const APPROVE = 'approve';

    public const RETURN = 'return';

    public const RESET_STATUS = 'reset-status';

    public const DELETE_REMARK = 'delete-remark';

    public const SET_VERSION = 'set-version';

    public const OAD_DETAILS = 'oad-details';

    public const REMOVE = 'remove';

    /**
     * The Chair's note on a semester of a draft or returned curriculum (details: change, semester, comment text).
     * Shown as "Semester note …"; the stored action name keeps "comment".
     */
    public const SEMESTER_COMMENT = 'semester-comment';

    /** Added once per series by the migration that created the log: earlier edits were not recorded. */
    public const LOG_START = 'log-start';

    public const LABELS = [
        self::CREATE => 'Curriculum created',
        self::START_PROPOSAL => 'Revision proposal started',
        self::EDIT => 'Edits saved',
        self::SUBMIT => 'Submitted to OLOI',
        self::APPROVE_OLOI => 'Approved by OLOI, waiting for CHED',
        self::APPROVE => 'Approved by OLOI and CHED',
        self::RETURN => 'Returned by OLOI',
        self::RESET_STATUS => 'Status reset to Draft by Admin',
        self::DELETE_REMARK => 'OLOI remark deleted by Admin',
        self::SET_VERSION => 'Version number changed',
        self::OAD_DETAILS => 'OAD details changed',
        self::REMOVE => 'Removed from the catalog',
        self::SEMESTER_COMMENT => 'Semester note changed',
        self::LOG_START => 'Change log started',
    ];

    /** Adds one line for a saved proposal or publication. Call it inside the transaction that made the change. */
    public function add(
        CurriculumProposal|CurriculumPublication $row,
        User|string|null $actor,
        string $action,
        array $details = [],
    ): void {
        $user = is_string($actor) ? User::find($actor) : $actor;
        ChangeLogEntry::create([
            'series_id' => $row->series_id ?? $row->record_id,
            'record_id' => $row->record_id,
            'version' => $row->version,
            'action' => $action,
            'actor_id' => $user ? (string) $user->getKey() : $actor,
            'actor_name' => $user?->name,
            'actor_role' => $user ? ($user->getRoleNames()->implode(', ') ?: null) : null,
            'details' => $details === [] ? null : $details,
            'occurred_at' => now(),
        ]);
    }

    /**
     * Every line of one series, newest first, ready to show (page and PDF), except the lines about the records in
     * $hiddenRecordIds (versions the reader may not open: ChangeLogSheet).
     *
     * @param list<string> $hiddenRecordIds
     * @return Collection<int, array{at: \Carbon\CarbonInterface, who: string, role: ?string, version: string,
     *                                change: string, details: list<string>}>
     */
    public function forSeries(string $seriesId, array $hiddenRecordIds = []): Collection
    {
        $entries = ChangeLogEntry::where('series_id', $seriesId)
            ->when($hiddenRecordIds !== [], fn ($query) => $query->whereNotIn('record_id', $hiddenRecordIds))
            ->orderByDesc('occurred_at')->orderByDesc('id')->get();
        // Lines copied from older history store only the user ID; look those names up once.
        $ids = $entries->whereNull('actor_name')->pluck('actor_id')->filter()->unique()->values();
        $users = $ids->isEmpty() ? collect() : User::with('roles')->whereIn('id', $ids)->get()->keyBy(fn ($user) => (string) $user->getKey());

        return $entries->map(function (ChangeLogEntry $entry) use ($users) {
            $user = $users->get((string) $entry->actor_id);

            return [
                'at' => $entry->occurred_at,
                'who' => $entry->actor_name ?? $user?->name ?? ($entry->actor_id ? 'User #'.$entry->actor_id : 'Not recorded'),
                'role' => $entry->actor_role ?? ($user ? ($user->getRoleNames()->implode(', ') ?: null) : null),
                'version' => $entry->action === self::LOG_START ? '' : ($entry->version === null ? 'Proposal' : 'Version '.$entry->version),
                'change' => $this->label($entry->action, $entry->details ?? []),
                'details' => $this->details($entry->action, $entry->details ?? []),
            ];
        })->values();
    }

    private function label(string $action, array $details): string
    {
        if ($action === self::APPROVE && ($details['from'] ?? null) === ApprovalStatus::AWAITING_CHED) {
            return 'Approved by CHED (recorded by OLOI)';
        }
        if ($action === self::SEMESTER_COMMENT && in_array($details['change'] ?? null, ['added', 'removed'], true)) {
            return 'Semester note '.$details['change'];
        }

        return self::LABELS[$action] ?? $action;
    }

    /** @return list<string> */
    private function details(string $action, array $details): array
    {
        $lines = [];
        if ($action === self::LOG_START) {
            $lines[] = 'Edits saved before this date were not recorded. Earlier status changes and Admin actions were copied from the saved history.';
        }
        if ($action === self::CREATE && isset($details['source'])) {
            $lines[] = ($details['source'] === 'manual' ? 'Manual entry' : 'Imported from a PDF')
                .(isset($details['subjects']) ? ', '.$details['subjects'].' checklist rows' : '').'.';
        }
        if ($action === self::START_PROPOSAL && isset($details['from_version'])) {
            $lines[] = 'Based on Version '.$details['from_version'].'.';
        }
        if (isset($details['reason']) && ($reason = ApprovalStatus::returnReasonText($details['reason']))) {
            $lines[] = $reason.'.';
        }
        if (! empty($details['with_remarks'])) {
            $lines[] = 'With remarks (shown with the curriculum).';
        }
        if ($action === self::APPROVE && isset($details['ched_noted_on'])) {
            $lines[] = 'CHED noted the contents on '.\Illuminate\Support\Carbon::parse($details['ched_noted_on'])->format('F j, Y').'.';
        }
        if ($action === self::SET_VERSION && isset($details['from'], $details['to'])) {
            $lines[] = 'From Version '.$details['from'].' to Version '.$details['to'].'.';
        }
        foreach ($details['fields'] ?? [] as $label => [$was, $is]) {
            $lines[] = $label.': '.($was ?? 'empty').' changed to '.($is ?? 'empty').'.';
        }
        if ($action === self::SEMESTER_COMMENT && isset($details['semester'])) {
            // The Chair's own words are kept (unlike OLOI remarks, which Admin can delete).
            $lines[] = $details['semester'].(isset($details['comment']) ? ': "'.$details['comment'].'"' : '.');
        }
        if (! empty($details['scope'])) {
            $lines[] = $details['scope'] === 'all' ? 'All versions of this curriculum were removed.' : 'This version was removed.';
        }
        foreach ($this->editLines($details) as $line) {
            $lines[] = $line;
        }
        if (! empty($details['unfinished'])) {
            $lines[] = 'Saved as unfinished.';
        }
        if (! empty($details['from_history'])) {
            $lines[] = 'Copied from the saved history.';
        }

        return $lines;
    }

    /** @return list<string> */
    private function editLines(array $details): array
    {
        $lines = [];
        if (! empty($details['added'])) {
            $lines[] = 'Added: '.implode('; ', $details['added']).'.';
        }
        if (! empty($details['removed'])) {
            $lines[] = 'Removed: '.implode('; ', $details['removed']).'.';
        }
        foreach ($details['changed'] ?? [] as $change) {
            $lines[] = 'Changed '.$change['subject'].': '.implode(', ', $change['fields']).'.';
        }
        if (! empty($details['sections'])) {
            $lines[] = 'Also changed: '.implode(', ', $details['sections']).'.';
        }

        return $lines;
    }
}
