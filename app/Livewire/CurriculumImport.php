<?php

namespace App\Livewire;

use App\Services\Curriculum\CurriculumImportStore;
use App\Services\Curriculum\ProgramManifest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

class CurriculumImport extends Component {
    use WithFileUploads;

    public mixed $program = '';
    public mixed $major = '';
    public mixed $title = '';
    public mixed $effectiveYear = '';
    public mixed $startPage = '';
    public mixed $endPage = '';
    public mixed $pdf = null;
    public mixed $rows = [];
    public mixed $reviewed = false;

    #[Locked]
    public ?string $draftToken = null;

    #[Locked]
    public array $pages = [];

    #[Locked]
    public array $notes = [];

    public function boot(): void {
        Gate::authorize('import-curricula');
    }

    private function owner(): string {
        return hash('sha256', session()->getId());
    }

    public function updated(string $property): void {
        if ($property === 'program') {
            $this->major = '';
        }
        if (in_array($property, ['program', 'major', 'title', 'effectiveYear', 'startPage', 'endPage', 'pdf'], true)) {
            $this->reset('draftToken', 'rows', 'pages', 'notes', 'reviewed');
            $this->resetValidation();
        }
    }

    public function extractChecklist(CurriculumImportStore $store, ProgramManifest $manifest): void {
        Gate::authorize('import-curricula');
        $metadata = $this->only(['program', 'title', 'effectiveYear', 'startPage', 'endPage']);
        $this->validate([
            ...$store->metadataRules(),
            ...$manifest->selectionRules($this->program),
            'pdf' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:'.config('curriculum_imports.max_kilobytes')],
        ]);
        $metadata['program'] = $manifest->resolveSelection($this->program, $this->major)['id'];
        $key = 'curriculum-extract:'.hash('sha256', (string) request()->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('pdf', 'Please wait a minute before extracting another PDF.');
            return;
        }
        RateLimiter::hit($key, 60);
        $this->reset('draftToken', 'rows', 'pages', 'notes', 'reviewed');
        try {
            $result = $store->preview($this->pdf, $metadata, $this->owner());
            $this->draftToken = $result['token'];
            $this->rows = $result['subjects'];
            $this->pages = $result['pages'];
            $this->notes = $result['review_notes'];
            $this->resetValidation();
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('Curriculum extraction failed.', ['exception' => get_class($exception)]);
            $this->addError('pdf', 'The PDF could not be processed. Try again or ask the administrator to check the PDF extraction service.');
        }
    }

    public function addRow(CurriculumImportStore $store): void {
        Gate::authorize('import-curricula');
        $draft = $store->draft($this->draftToken ?? '', $this->owner());
        if (! is_array($this->rows) || count($this->rows) >= 500) {
            $this->addError('rows', 'A checklist can contain at most 500 rows.');
            return;
        }
        $this->rows[] = [
            'code' => '', 'title' => '', 'units' => '', 'lecture_units' => '', 'laboratory_units' => '',
            'prerequisites' => '', 'year_level' => '', 'semester' => '',
            'entry_type' => 'Checklist course', 'elective_group' => '',
            'source_page' => $draft['extraction']['pages'][0],
        ];
        $this->reviewed = false;
    }

    public function removeRow(mixed $index): void {
        Gate::authorize('import-curricula');
        Validator::make(['index' => $index], ['index' => ['required', 'integer', 'min:0']])->validate();
        if (! is_array($this->rows) || ! array_key_exists($index, $this->rows)) {
            $this->addError('rows', 'That row is no longer available.');
            return;
        }
        array_splice($this->rows, (int) $index, 1);
        $this->reviewed = false;
        $this->resetValidation();
    }

    public function saveImport(CurriculumImportStore $store): void {
        Gate::authorize('import-curricula');
        $this->validate(['reviewed' => ['accepted']]);
        try {
            $id = $store->save($this->draftToken ?? '', $this->owner(), $this->rows);
            session()->flash('curriculum-imported', 'Curriculum imported as version 1.');
            $this->redirect('/?curriculum='.$id);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('Curriculum import could not be saved.', ['exception' => get_class($exception)]);
            $this->addError('rows', 'The import could not be saved. Your preview is still available; try again.');
        }
    }

    public function render(ProgramManifest $manifest) {
        ['programOptions' => $programOptions, 'majorOptions' => $majorOptions] = $manifest->entryOptions($this->program);
        $reviewRows = is_array($this->rows) ? $this->rows : [];
        $checklist = collect($reviewRows)->filter(fn ($row) => is_array($row) && ($row['entry_type'] ?? '') !== 'Elective option');
        $checklistCount = $checklist->count();
        $checklistUnits = $checklist->sum(fn ($row) => is_numeric($row['units'] ?? null) ? (float) $row['units'] : 0);
        $optionCount = count($reviewRows) - $checklistCount;
        $selectedProgram = collect($programOptions)->firstWhere('id', $this->program)['name'] ?? '';
        $selectedMajor = collect($majorOptions)->firstWhere('id', $this->major)['name'] ?? '';
        if ($selectedMajor !== '') {
            $selectedProgram .= ' — '.$selectedMajor;
        }

        return view('livewire.curriculum-import', compact(
            'programOptions', 'majorOptions', 'reviewRows', 'checklistCount', 'checklistUnits', 'optionCount', 'selectedProgram',
        ));
    }
}
