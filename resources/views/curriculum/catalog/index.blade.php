<div
    data-explorer
    data-state="{{ json_encode($state) }}"
    class="min-h-screen lg:grid lg:grid-cols-[254px_minmax(0,1fr)]"
>
    <button
        type="button"
        data-sidebar-backdrop
        class="sidebar-backdrop"
        aria-label="Close college menu"
        hidden
    ></button>
    <aside
        id="college-sidebar"
        data-sidebar
        class="curriculum-sidebar min-h-screen border-r border-stone-200 bg-white text-slate-700"
        aria-label="College menu"
    >
        <div
            class="sticky top-0 flex h-screen flex-col overflow-y-auto px-5 py-8"
        >
            <button
                type="button"
                data-sidebar-close
                class="mb-4 self-end rounded-lg border border-stone-200 px-3 py-2 text-sm lg:hidden"
            >
                Close menu &times;
            </button>
            <a
                href="{{ url('/') }}"
                class="flex items-center gap-3 text-slate-800"
            >
                <img
                    src="{{ asset('images/clsu-logo-green.png') }}"
                    alt="Central Luzon State University"
                    width="56"
                    height="56"
                    class="h-14 w-14 shrink-0 object-contain"
                />
                <span class="text-sm leading-snug"
                    >Comprehensive Academic<br /><span class="text-slate-500"
                        >Information System</span
                    ></span
                >
            </a>
            <div
                class="text-cobra-green mt-10 flex items-center gap-3 rounded-xl border border-stone-200 bg-white px-4 py-3 font-medium"
            >
                <svg class="text-clsu-green h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M12 6c-3-2-6-2-9-1v14c3-1 6-1 9 1m0-14c3-2 6-2 9-1v14c-3-1-6-1-9 1V6Z" /></svg>
                Curriculum
            </div>
            @can ('curricula.approve')
                <a
                    href="{{ route('curricula.approvals') }}"
                    class="text-cobra-green mt-3 block rounded-xl border border-stone-200 bg-white px-4 py-3 text-sm font-medium hover:bg-stone-50"
                    >Curriculum approvals &rarr;</a
                >
            @endcan
            @can ('curricula.view-assigned')
                <a
                    href="{{ route('curricula.approval-status') }}"
                    class="text-cobra-green mt-3 block rounded-xl border border-stone-200 bg-white px-4 py-3 text-sm font-medium hover:bg-stone-50"
                    >Approval status &rarr;</a
                >
            @endcan
            <details
                data-college-disclosure
                class="mt-9 rounded-xl border border-stone-200 bg-white"
            >
                <summary
                    class="disclosure-summary text-cobra-green text-sm font-semibold"
                >
                    Browse by college
                </summary>
                <nav aria-label="College filters" class="space-y-1 px-2 pb-2">
                    <button
                        type="button"
                        data-action="selectCollege"
                        data-value=""
                        @class (['college-link', 'college-link-active' => $college === ''])
                        aria-pressed="{{ $college === '' ? 'true' : 'false' }}"
                    >
                        All colleges
                        <span
                            class="text-xs opacity-70"
                            >{{ count($data['colleges']) }}</span
                        >
                    </button>
                    @foreach ($data['colleges'] as $collegeItem)
                        <button
                            type="button"
                            data-action="selectCollege"
                            data-value="{{ $collegeItem['id'] }}"
                            @class (['college-link', 'college-link-active' => $college === $collegeItem['id']])
                            aria-pressed="{{ $college === $collegeItem['id'] ? 'true' : 'false' }}"
                        >
                            {{ str_replace('College of ', '', $collegeItem['name']) }}
                        </button>
                    @endforeach
                </nav>
            </details>
            <div class="mt-auto pt-10 text-xs leading-relaxed text-slate-500">
                <div class="bg-clsu-yellow mb-3 h-1 w-10 rounded"></div>
                Central Luzon State University<br />Curriculum Module
            </div>
        </div>
    </aside>

    <div data-sidebar-content class="min-w-0">
        <header
            class="flex flex-wrap items-center justify-between gap-3 border-b border-stone-200 bg-white px-5 py-4 sm:px-9"
        >
            <button
                id="college-menu-toggle"
                type="button"
                data-sidebar-toggle
                aria-controls="college-sidebar"
                aria-expanded="false"
                class="button-secondary gap-2 lg:hidden"
            >
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18" /></svg>
                Menu
            </button>
            <p class="text-sm text-slate-500"><span class="text-cobra-green font-semibold">CAIS</span><span class="mx-2 text-stone-300">/</span>Academics<span class="mx-2 text-stone-300">/</span><span class="text-slate-800">Curriculum</span></p>
            <div class="flex flex-wrap items-center gap-3">
                @canany (['curricula.create', 'curricula.approve'])
                    <a
                        href="{{ route('curricula.programs') }}"
                        class="button-secondary"
                        >Program requests</a
                    >
                @endcanany
                @can ('manage-curriculum-drafts')
                    <a
                        href="{{ route('curricula.drafts') }}"
                        class="button-secondary"
                        >{{ auth()->user()->can('curricula.revise-approved') ? 'Revision drafts' : 'Drafts' }}</a
                    >
                @endcan
                @can ('curricula.create')
                    @can ('import-curricula')
                        <a
                            href="{{ route('curricula.create') }}"
                            class="button-secondary"
                            >Manual Entry</a
                        >
                        <a
                            href="{{ route('curricula.import') }}"
                            class="button-primary"
                            >Import curriculum</a
                        >
                    @endcan
                @endcan
                <span hidden class="text-xs text-slate-500" role="status"
                    >Updating…</span
                >
                <span
                    class="bg-cobra-green/10 text-cobra-green hidden rounded-full px-3 py-1.5 text-xs font-medium sm:inline-block"
                    >Curriculum viewing</span
                >
            </div>
        </header>

        <main class="mx-auto max-w-[1500px] px-5 py-7 sm:px-9 sm:py-9">
            @if (session('curriculum-removal-error'))
                <p class="border-brand-brown text-brand-brown mb-5 rounded-lg border p-4" role="alert">{{ session('curriculum-removal-error') }}</p>
            @endif
            @if (session('curriculum-imported'))
                <p class="bg-cobra-green/10 text-cobra-green mb-5 rounded-lg p-4" role="status">{{ session('curriculum-imported') }}</p>
            @endif
            <div class="flex flex-wrap items-end justify-between gap-5">
                <div>
                    <p class="eyebrow">Academic catalog</p>
                    <h1
                        class="text-cobra-green mt-2 text-3xl font-semibold tracking-tight sm:text-4xl"
                    >
                        Curriculum explorer
                    </h1>
                    <p class="mt-3 max-w-2xl text-sm leading-relaxed text-slate-500">Find a curriculum, trace a subject through its history, and review what changed.</p>
                </div>
                <div class="flex gap-6 text-right">
                    <div>
                        <p class="text-cobra-green text-2xl font-semibold">{{ count($data['programs']) }}</p>
                        <p class="mt-1 text-xs text-slate-500">Program entries</p>
                    </div>
                    <div>
                        <p class="text-cobra-green text-2xl font-semibold">{{ count($data['curricula']) }}</p>
                        <p class="mt-1 text-xs text-slate-500">Curriculum records</p>
                    </div>
                </div>
            </div>

            @if ($data['message'])
                <div
                    class="border-clsu-gold/30 bg-clsu-yellow/10 mt-6 flex items-start gap-3 rounded-xl border px-4 py-3 text-sm leading-relaxed text-slate-700"
                    role="status"
                >
                    <span
                        class="bg-clsu-gold mt-0.5 h-2 w-2 shrink-0 rounded-full"
                    ></span>
                    <p><span class="font-semibold">{{ $data['status'] === 'testing' && ! ($data['has_imports'] ?? false) ? 'Testing data. ' : 'Catalog status. ' }}</span>{{ $data['message'] }}</p>
                    @if ($data['status'] === 'unavailable')
                        <button
                            type="button"
                            data-action="refresh"
                            class="button-secondary"
                        >
                            Try again
                        </button>
                    @endif
                </div>
            @endif

            @if ($errors->any())
                <div
                    class="border-clsu-gold/40 bg-clsu-yellow/10 mt-5 rounded-lg border p-4 text-sm"
                    role="alert"
                >
                    <p class="text-brand-brown font-semibold">Check the selected filters or curriculum.</p>
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                    <button
                        type="button"
                        data-action="resetFilters"
                        class="button-secondary mt-3"
                    >
                        Reset filters
                    </button>
                </div>
            @endif

            <nav
                class="mt-7 mb-6 flex gap-1 overflow-x-auto border-b border-stone-200"
                aria-label="Curriculum views"
            >
                @foreach (['curricula' => 'Curricula', 'catalog' => 'Subject catalog', 'compare' => 'Compare curricula'] as $value => $label)
                    <button
                        type="button"
                        data-action="switchTab"
                        data-value="{{ $value }}"
                        @class (['view-tab', 'view-tab-active' => $tab === $value])
                        aria-current="{{ $tab === $value ? 'page' : 'false' }}"
                    >
                        {{ $label }}
                    </button>
                @endforeach
            </nav>

            @if ($tab !== 'compare' && ! $selectedCurriculum)
                @include ('curriculum.catalog.filters')
            @endif

            @if ($tab === 'curricula')
                @include ('curriculum.catalog.curricula')
            @elseif ($tab === 'catalog')
                @include ('curriculum.catalog.history')
                @include ('curriculum.catalog.subjects')
            @else
                @include ('curriculum.catalog.comparison')
            @endif

            <footer
                class="mt-10 flex flex-wrap justify-between gap-2 border-t border-stone-200 pt-5 text-xs text-slate-500"
            >
                <p>Central Luzon State University · Curriculum</p>
                <p>{{ $data['status'] === 'testing' && ! ($data['has_imports'] ?? false) ? 'BSIT checklist + fictional revision - Testing only' : 'Academic catalog' }}</p>
            </footer>
        </main>
    </div>
</div>
