<?php

namespace App\Console\Commands;

use App\Services\Curriculum\Publication\CurriculumPublisher;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Throwable;

class PublishCurriculum extends Command
{
    protected $signature = 'curriculum:publish {record : Saved import- or manual- record ID} {--write : Publish an already approved record to the configured CAIS connection}';

    protected $description = 'Validate saved curriculum publication; writes only with --write and publication enabled';

    public function handle(CurriculumPublisher $publisher): int
    {
        try {
            if ($this->option('write')) {
                $id = $publisher->publish($this->argument('record'));
                $this->info("Approved curriculum {$id} published as inactive. Existing schedules and source files were retained.");
            } else {
                $plan = $publisher->plan($this->argument('record'));
                $this->table(['Record', 'Connection', 'Program ID', 'Major ID', 'Rows'], [[
                    $plan->record['id'], config('curriculum.connection'), $plan->courseId,
                    $plan->majorId ?? 'None', count($plan->record['subjects']),
                ]]);
                $this->info('Validation only: no database writes. Apply the publication migration before using --write.');
            }
        } catch (ValidationException $exception) {
            foreach ($exception->validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Publication could not complete. Check the configured connection, migration status and application log.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
