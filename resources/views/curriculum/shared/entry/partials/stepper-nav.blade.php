{{-- Step bar for the entry pages ($labels: five step names). public/js/entry/stepper.js shows one [data-step] at a time. --}}
<nav data-entry-stepper class="entry-steps" aria-label="Curriculum entry steps">
    <ol>
        @foreach ($labels as $label)
            <li>
                <button type="button" data-step-target="{{ $loop->iteration }}">
                    <span>{{ $loop->iteration }}</span>
                    <span class="entry-step-label">{{ $label }}</span>
                </button>
            </li>
        @endforeach
    </ol>
</nav>
