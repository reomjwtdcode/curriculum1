<?php

namespace App\Livewire;

use App\Services\Curriculum\CurriculumImportStore;
use App\Services\Curriculum\ProgramManifest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

class CurriculumManualEntry extends Component {
    public mixed $program = '';
    public mixed $major = '';
    public mixed $title = '';
    public mixed $effectiveYear = '';
    public mixed $sourceReference = '';
    public mixed $rows = [];
    public mixed $reviewed = false;

    #[Locked]
    public string $draftToken;

    #[Locked]
    public int $rowRevision = 0;

    public function boot(): void {
        Gate::authorize('import-curricula');
    }

    public function mount(): void {
        $this->draftToken = (string) Str::uuid();
        $this->addRow();
    }

    public function updated(string $property): void {
        if ($property === 'program') {
            $this->major = '';
            $this->resetValidation('major');
        }
        if ($property !== 'reviewed') {
            $this->reviewed = false;
        }
    }

    public function addRow(): void {
        Gate::authorize('import-curricula');
        if (! is_array($this->rows) || count($this->rows) >= 500) {
            $this->addError('rows', 'A checklist can contain at most 500 rows.');
            return;
        }
        $previous = end($this->rows);
        $this->rows[] = [
            'code' => '', 'title' => '', 'lecture_units' => '', 'laboratory_units' => '', 'units' => '',
            'prerequisites' => '', 'year_level' => $previous['year_level'] ?? 1,
            'semester' => $previous['semester'] ?? 1, 'entry_type' => 'Checklist course',
            'elective_group' => '', 'source_page' => null,
        ];
        $this->reviewed = false;
        $this->resetValidation('rows');
    }

    public function removeRow(mixed $index): void {
        Gate::authorize('import-curricula');
        Validator::make(['index' => $index], ['index' => ['required', 'integer', 'min:0']])->validate();
        if (! is_array($this->rows) || ! array_key_exists($index, $this->rows)) {
            $this->addError('rows', 'That row is no longer available.');
            return;
        }
        array_splice($this->rows, (int) $index, 1);
        $this->rowRevision++;
        $this->reviewed = false;
        $this->resetValidation();
    }

    public function saveCurriculum(CurriculumImportStore $store, ProgramManifest $manifest): void {
        Gate::authorize('import-curricula');
        $this->validate([
            ...$store->manualMetadataRules(),
            ...$manifest->selectionRules($this->program),
            'reviewed' => ['accepted'],
        ]);
        try {
            $metadata = $this->only(['program', 'title', 'effectiveYear', 'sourceReference']);
            $metadata['program'] = $manifest->resolveSelection($this->program, $this->major)['id'];
            $id = $store->saveManual($this->draftToken, hash('sha256', session()->getId()),
                $metadata, $this->rows);
            session()->flash('curriculum-imported', 'Curriculum saved as version 1.');
            $this->redirect('/?curriculum='.$id);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('Manual curriculum could not be saved.', ['exception' => get_class($exception)]);
            $this->addError('rows', 'The curriculum could not be saved. Your entries are still here; try again.');
        }
    }

    public function render(ProgramManifest $manifest) {
        ['programOptions' => $programOptions, 'majorOptions' => $majorOptions] = $manifest->entryOptions($this->program);
        $reviewRows = is_array($this->rows) ? $this->rows : [];
        $checklist = collect($reviewRows)->filter(fn ($row) => is_array($row) && ($row['entry_type'] ?? '') !== 'Elective option');
        $checklistCount = $checklist->count();
        $checklistUnits = $checklist->sum(fn ($row) => is_numeric($row['units'] ?? null) ? (float) $row['units'] : 0);
        $optionCount = count($reviewRows) - $checklistCount;
        $semesterSummaries = $checklist->groupBy(fn ($row) => 'Year '.(is_scalar($row['year_level'] ?? null) ? $row['year_level'] : '?')
            .' / Semester '.(is_scalar($row['semester'] ?? null) ? $row['semester'] : '?'))
            ->map(fn ($items) => $items->sum(fn ($row) => is_numeric($row['units'] ?? null) ? (float) $row['units'] : 0));

        return view('livewire.curriculum-manual-entry', compact(
            'programOptions', 'majorOptions', 'reviewRows', 'checklistCount', 'checklistUnits', 'optionCount', 'semesterSummaries',
        ));
    }
}
