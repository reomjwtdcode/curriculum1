<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The change log (logsheet) of every curriculum: one row per change, for the whole series (all versions).
 * Written by App\Services\Curriculum\ChangeLog\ChangeLog in the same transaction as the change. See MD/29_Change_Log.md.
 *
 * up() also copies in the history the records already keep (creation, approval_history, version_history,
 * deleted remarks, OAD details, removal), then adds a "log-start" row per series, because edits saved before
 * this migration were never recorded and cannot be rebuilt. Actor names are not copied here: the users live on
 * another connection, so the page looks the names up from actor_id.
 */
return new class () extends Migration {
    private const TABLE = 'curriculum_change_log';

    public function up(): void
    {
        Schema::create(self::TABLE, function (Blueprint $table) {
            $table->id();
            $table->string('series_id', 80);
            $table->string('record_id', 80);
            $table->unsignedInteger('version')->nullable();
            $table->string('action', 40);
            $table->string('actor_id', 64)->nullable();
            $table->string('actor_name', 191)->nullable();
            $table->string('actor_role', 64)->nullable();
            $table->json('details')->nullable();
            $table->timestamp('occurred_at');
            $table->index(['series_id', 'occurred_at'], 'curriculum_change_log_series_index');
        });
        $this->copyExistingHistory();
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }

    private function copyExistingHistory(): void
    {
        $now = now();
        // A record approved from a proposal exists in both tables; the publication holds its later history too.
        $published = DB::table('curriculum_publications')->pluck('record_id')->flip();
        $proposalCreated = DB::table('curriculum_proposals')->pluck('created_at', 'record_id');
        $seriesSeen = [];
        foreach (['curriculum_publications', 'curriculum_proposals'] as $name) {
            DB::table($name)->select('id', 'record_id', 'series_id', 'version', 'removed_at', 'created_at', 'source_record')
                ->orderBy('id')->chunkById(200, function ($rows) use ($name, $published, $proposalCreated, &$seriesSeen) {
                    $entries = [];
                    foreach ($rows as $row) {
                        if ($name === 'curriculum_proposals' && isset($published[$row->record_id])) {
                            continue;
                        }
                        $seriesSeen[$row->series_id ?? $row->record_id] = true;
                        $created = $proposalCreated[$row->record_id] ?? $row->created_at;
                        array_push($entries, ...$this->entriesFor($row, $created));
                    }
                    if ($entries !== []) {
                        DB::table(self::TABLE)->insert($entries);
                    }
                });
        }
        $oadDetails = Schema::hasTable('curriculum_oad_details') ? DB::table('curriculum_oad_details')->get() : [];
        foreach ($oadDetails as $detail) {
            $publication = DB::table('curriculum_publications')->where('record_id', $detail->record_id)->first();
            if ($publication) {
                DB::table(self::TABLE)->insert($this->entry(
                    $publication,
                    'oad-details',
                    $detail->updated_by,
                    $detail->updated_at ?? $detail->created_at,
                    ['from_history' => true]
                ));
            }
        }
        foreach (array_keys($seriesSeen) as $series) {
            DB::table(self::TABLE)->insert([
                'series_id' => $series, 'record_id' => $series, 'version' => null, 'action' => 'log-start',
                'actor_id' => null, 'actor_name' => null, 'actor_role' => null, 'details' => null, 'occurred_at' => $now,
            ]);
        }
    }

    /** The log rows that one saved record's own history allows. */
    private function entriesFor(object $row, mixed $created): array
    {
        $record = json_decode($row->source_record, true) ?: [];
        $entries = [];
        if ($created !== null || isset($record['created_at'])) {
            $action = isset($record['revision_of']) ? 'start-proposal' : 'create';
            $entries[] = $this->entry(
                $row,
                $action,
                $record['proposal_owner_id'] ?? null,
                $record['created_at'] ?? $created,
                ['from_history' => true]
            );
        }
        $actions = ['submitted' => 'submit', 'awaiting_ched' => 'approve-oloi', 'approved' => 'approve', 'returned' => 'return'];
        foreach ($record['approval_history'] ?? [] as $event) {
            $to = $event['to'] ?? '';
            $action = ($event['action'] ?? null) === 'admin-reset' ? 'reset-status' : ($actions[$to] ?? null);
            if ($action === null || empty($event['at'])) {
                continue;
            }
            $entries[] = $this->entry($row, $action, $event['user_id'] ?? null, $event['at'], array_filter([
                'from_history' => true, 'from' => $event['from'] ?? null, 'to' => $to,
                'reason' => $event['return_reason'] ?? null, 'with_remarks' => trim($event['remarks'] ?? '') !== '' ?: null,
            ], fn ($value) => $value !== null));
        }
        foreach ($record['version_history'] ?? [] as $event) {
            $entries[] = $this->entry(
                $row,
                'set-version',
                $event['actor_id'] ?? null,
                $event['at'] ?? null,
                ['from_history' => true, 'from' => $event['from'] ?? null, 'to' => $event['to'] ?? null]
            );
        }
        foreach ($record['review_management_history'] ?? [] as $event) {
            if (($event['action'] ?? '') === 'delete-remark') {
                $entries[] = $this->entry($row, 'delete-remark', $event['actor_id'] ?? null, $event['at'] ?? null, ['from_history' => true]);
            }
        }
        if ($row->removed_at !== null) {
            $entries[] = $this->entry($row, 'remove', null, $row->removed_at, ['from_history' => true]);
        }

        return array_values(array_filter($entries, fn ($entry) => $entry['occurred_at'] !== null));
    }

    private function entry(object $row, string $action, mixed $actorId, mixed $at, array $details): array
    {
        return [
            'series_id' => $row->series_id ?? $row->record_id, 'record_id' => $row->record_id,
            'version' => $row->version, 'action' => $action,
            'actor_id' => $actorId === null || $actorId === '' ? null : (string) $actorId,
            'actor_name' => null, 'actor_role' => null,
            'details' => json_encode($details, JSON_THROW_ON_ERROR),
            // Stored in the app timezone, like every Eloquent timestamp (history times are ISO strings with an offset).
            'occurred_at' => $at === null ? null
                : \Illuminate\Support\Carbon::parse($at)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s'),
        ];
    }
};
