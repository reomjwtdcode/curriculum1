<?php

namespace App\Services\Curriculum\Approval;

use App\Data\Curriculum\ReviewChange;
use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\CurriculumPublication;
use App\Models\Cais\CurriculumVersion;
use App\Models\Cais\Program;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ReviewManagement
{
    public static function token(array $record): string
    {
        return hash('sha256', json_encode([
            $record['approval_status'] ?? 'draft', $record['approval_remarks'] ?? null,
            $record['approval_history'] ?? [], $record['review_management_history'] ?? [],
        ], JSON_THROW_ON_ERROR));
    }

    public function update(string $id, ReviewChange $change): void
    {
        abort_unless(preg_match('/\A(?:manual|import)-[a-f0-9]{64}\z/', $id), 404);
        if (! config('curriculum_publication.catalog')) {
            Cache::lock('curriculum-save:'.$id, 30)->block(5, function () use ($id, $change) {
                $disk = Storage::disk('local');
                $path = 'curriculum-imports/records/'.$id.'.json';
                abort_unless($disk->exists($path), 404);
                $record = json_decode($disk->get($path), true, 512, JSON_THROW_ON_ERROR);
                abort_unless(($record['id'] ?? null) === $id && empty($record['removed_at']), 404);
                File::replace($disk->path($path), json_encode($this->change($record, $change), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
            });

            return;
        }

        DB::connection(config('curriculum.connection'))->transaction(function () use ($id, $change) {
            $publication = CurriculumPublication::where('record_id', $id)->whereNull('removed_at')->first()
                ?? CurriculumProposal::open()->where('record_id', $id)->firstOrFail();
            Program::whereKey($publication->course_id)->lockForUpdate()->firstOrFail();
            $publication = $publication->newQuery()->whereKey($publication->getKey())->whereNull('removed_at')->lockForUpdate()->firstOrFail();
            abort_if($publication instanceof CurriculumProposal && $publication->official_record_id !== null, 409);
            $publication->source_record = $this->change($publication->source_record, $change);
            $publication->save();
            if ($change->action === 'reset-status' && $publication instanceof CurriculumPublication) {
                $publication->curriculum()->update(['approved_date' => null]);
                CurriculumVersion::where('curriculum_id', $publication->curriculum_id)->update(['status' => 0]);
            }
        }, 3);
    }

    private function change(array $record, ReviewChange $change): array
    {
        if (! hash_equals(self::token($record), $change->token)) {
            throw ValidationException::withMessages(['review_management' => 'The review changed in another window. Reload before trying again.']);
        }
        $audit = ['action' => $change->action, 'actor_id' => $change->actorId, 'at' => now()->toIso8601String()];
        if ($change->action === 'delete-remark') {
            $key = $change->remarkKey;
            $text = $key === 'current' ? ($record['approval_remarks'] ?? '') : ($record['approval_history'][$key]['remarks'] ?? '');
            if (trim($text ?? '') === '') {
                throw ValidationException::withMessages(['review_management' => 'That remark is no longer available. Reload the curriculum.']);
            }
            if ($key !== 'current') {
                $record['approval_history'][$key]['remarks'] = null;
            }
            if (trim($record['approval_remarks'] ?? '') === trim($text)) {
                $record['approval_remarks'] = null;
            }
            $audit['remark_key'] = $key;
        } else {
            $status = $record['approval_status'] ?? 'draft';
            if ($status === 'draft') {
                throw ValidationException::withMessages(['review_management' => 'This curriculum is already Draft.']);
            }
            if ($status === 'approved' && ! ($record['is_proposal'] ?? false)) {
                $record['approval_reset_at'] = $audit['at'];
            }
            $record['approval_status'] = 'draft';
            $record['approval_history'][] = ['from' => $status, 'to' => 'draft', 'user_id' => $change->actorId,
                'at' => $audit['at'], 'remarks' => null, 'action' => 'admin-reset'];
            unset($record['returned_edit_count']);
        }
        $record['review_management_history'][] = $audit;

        return $record;
    }
}
