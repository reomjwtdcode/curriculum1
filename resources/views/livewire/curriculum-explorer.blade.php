<div class="min-h-screen lg:grid lg:grid-cols-[254px_minmax(0,1fr)]" x-data x-on:history-opened.window="$nextTick(() => { const panel = document.getElementById('subject-history'); if (panel) { panel.scrollIntoView({ behavior: 'smooth', block: 'start' }); panel.focus({ preventScroll: true }); } })">
    <aside class="hidden min-h-screen bg-cobra-green text-white lg:block">
        <div class="sticky top-0 flex h-screen flex-col overflow-y-auto px-5 py-8">
            <a href="{{ url('/') }}" class="flex items-center gap-3 text-white">
                <span class="flex h-11 w-11 items-center justify-center rounded-xl border border-clsu-yellow/50 text-sm font-bold tracking-wide text-clsu-yellow">CLSU</span>
                <span class="text-sm leading-snug">Comprehensive Academic<br><span class="text-white/70">Information System</span></span>
            </a>
            <div class="mt-10 flex items-center gap-3 rounded-xl bg-white/10 px-4 py-3 font-medium">
                <svg class="h-5 w-5 text-clsu-yellow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M12 6c-3-2-6-2-9-1v14c3-1 6-1 9 1m0-14c3-2 6-2 9-1v14c-3-1-6-1-9 1V6Z"/></svg>
                Curriculum
            </div>
            <p class="mb-3 mt-9 px-3 text-xs font-semibold uppercase tracking-widest text-white/60">Browse by college</p>
            <nav aria-label="College filters" class="space-y-1">
                <button type="button" wire:click="selectCollege('')" @class(['college-link', 'college-link-active' => $college === '']) aria-pressed="{{ $college === '' ? 'true' : 'false' }}">All colleges <span class="text-xs opacity-70">{{ count($data['colleges']) }}</span></button>
                @foreach ($data['colleges'] as $collegeItem)
                    <button type="button" wire:key="college-{{ $collegeItem['id'] }}" wire:click="selectCollege(@js($collegeItem['id']))" @class(['college-link', 'college-link-active' => $college === $collegeItem['id']]) aria-pressed="{{ $college === $collegeItem['id'] ? 'true' : 'false' }}">{{ str_replace('College of ', '', $collegeItem['name']) }}</button>
                @endforeach
            </nav>
            <div class="mt-auto pt-10 text-xs leading-relaxed text-white/60">
                <div class="mb-3 h-1 w-10 rounded bg-clsu-yellow"></div>
                Central Luzon State University<br>Curriculum Module
            </div>
        </div>
    </aside>

    <div class="min-w-0">
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-stone-200 bg-white px-5 py-4 sm:px-9">
            <p class="text-sm text-slate-500"><span class="font-semibold text-cobra-green">CAIS</span><span class="mx-2 text-stone-300">/</span>Academics<span class="mx-2 text-stone-300">/</span><span class="text-slate-800">Curriculum</span></p>
            <div class="flex items-center gap-3">
                @can('import-curricula')
                    <a href="{{ route('curricula.import') }}" class="button-primary">Import curriculum</a>
                @endcan
                <span wire:loading class="text-xs text-slate-500" role="status">Updating…</span>
                <span class="hidden rounded-full bg-cobra-green/10 px-3 py-1.5 text-xs font-medium text-cobra-green sm:inline-block">Curriculum viewing</span>
            </div>
        </header>

        <main class="mx-auto max-w-[1500px] px-5 py-7 sm:px-9 sm:py-9" wire:loading.class="opacity-70">
            @if (session('curriculum-imported'))
                <p class="mb-5 rounded-lg bg-cobra-green/10 p-4 text-cobra-green" role="status">{{ session('curriculum-imported') }}</p>
            @endif
            <div class="flex flex-wrap items-end justify-between gap-5">
                <div>
                    <p class="eyebrow">Academic catalog</p>
                    <h1 class="mt-2 text-3xl font-semibold tracking-tight text-cobra-green sm:text-4xl">Curriculum explorer</h1>
                    <p class="mt-3 max-w-2xl text-sm leading-relaxed text-slate-500">Find a curriculum, trace a subject through its history, and review what changed.</p>
                </div>
                <div class="flex gap-6 text-right">
                    <div><p class="text-2xl font-semibold text-cobra-green">{{ count($data['programs']) }}</p><p class="mt-1 text-xs text-slate-500">Program entries</p></div>
                    <div><p class="text-2xl font-semibold text-cobra-green">{{ count($data['curricula']) }}</p><p class="mt-1 text-xs text-slate-500">Curriculum records</p></div>
                </div>
            </div>

            @if ($data['message'])
                <div class="mt-6 flex items-start gap-3 rounded-xl border border-clsu-gold/30 bg-clsu-yellow/10 px-4 py-3 text-sm leading-relaxed text-slate-700" role="status">
                    <span class="mt-0.5 h-2 w-2 shrink-0 rounded-full bg-clsu-gold"></span>
                    <p><span class="font-semibold">{{ $data['status'] === 'testing' && ! ($data['has_imports'] ?? false) ? 'Testing data. ' : 'Catalog status. ' }}</span>{{ $data['message'] }}</p>
                    @if ($data['status'] === 'unavailable')
                        <button type="button" wire:click="$refresh" class="button-secondary" wire:loading.attr="disabled">Try again</button>
                    @endif
                </div>
            @endif

            @if ($errors->any())
                <div class="mt-5 rounded-lg border border-clsu-gold/40 bg-clsu-yellow/10 p-4 text-sm" role="alert">
                    <p class="font-semibold text-brand-brown">Check the selected filters or curriculum.</p>
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                    <button type="button" wire:click="resetFilters" class="button-secondary mt-3">Reset filters</button>
                </div>
            @endif

            @if ($data['status'] === 'testing')
                <div class="mt-4 flex flex-wrap gap-3">
                    <button type="button" wire:click="openCurriculum('bsit-checklist-baseline')" class="button-secondary">View imported BSIT checklist</button>
                    <button type="button" wire:click="compareCurriculum('bsit-checklist-baseline')" class="button-primary">Compare with fictional revision</button>
                </div>
            @endif

            <nav class="mb-6 mt-7 flex gap-1 overflow-x-auto border-b border-stone-200" aria-label="Curriculum views">
                @foreach (['curricula' => 'Curricula', 'catalog' => 'Subject catalog', 'compare' => 'Compare curricula'] as $value => $label)
                    <button type="button" wire:click="switchTab('{{ $value }}')" @class(['view-tab', 'view-tab-active' => $tab === $value]) aria-current="{{ $tab === $value ? 'page' : 'false' }}">{{ $label }}</button>
                @endforeach
            </nav>

            @if ($tab !== 'compare' && ! $selectedCurriculum)
                @include('curriculum.filters')
            @endif

            @if ($tab === 'curricula')
                @include('curriculum.curricula')
            @elseif ($tab === 'catalog')
                @include('curriculum.history')
                @include('curriculum.catalog')
            @else
                @include('curriculum.comparison')
            @endif

            <footer class="mt-10 flex flex-wrap justify-between gap-2 border-t border-stone-200 pt-5 text-xs text-slate-500">
                <p>Central Luzon State University · Curriculum</p>
                <p>{{ $data['status'] === 'testing' && ! ($data['has_imports'] ?? false) ? 'BSIT checklist + fictional revision - Testing only' : 'Academic catalog' }}</p>
            </footer>
        </main>
    </div>
</div>
