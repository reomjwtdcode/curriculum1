@php
    $activeFilterCount = collect(['college', 'department', 'program', 'status', 'effectiveYear', 'prefix', 'code', 'keyword'])
        ->filter(fn ($key) => filled($state[$key] ?? null))
        ->count();
@endphp
<section class="panel catalog-filters mb-7" aria-labelledby="filter-title">
    <div class="catalog-filters-header">
        <h2 id="filter-title" class="font-semibold text-ink">
            {{ $tab === 'catalog' ? 'Find subjects' : 'Find a curriculum' }}
        </h2>
        <div class="flex items-center gap-3">
            <button
                type="button"
                data-action="resetFilters"
                class="text-link text-sm"
            >
                Reset filters
            </button>
            {{-- Phones only: the panel collapses; desktop keeps both filter rows visible. --}}
            <button
                type="button"
                data-filters-toggle
                class="button-secondary catalog-filters-toggle"
                aria-controls="catalog-filter-body"
                aria-expanded="true"
            >
                Filters @if ($activeFilterCount > 0)<span class="count-badge">{{ $activeFilterCount }}<span class="sr-only"> active</span></span>@endif
            </button>
        </div>
    </div>
    <div id="catalog-filter-body" data-filter-body data-open="true">
    <div class="grid items-end gap-4 p-5 md:grid-cols-3">
        <div>
            <label class="field-label" for="college">College</label>
            <select
                class="control"
                id="college"
                name="college"
                data-filter
                aria-invalid="{{ $errors->has('college') ? 'true' : 'false' }}"
                @error ('college')
                    aria-describedby="college-error"
                @enderror
            >
                <option value="">All colleges</option>
                @foreach ($data['colleges'] as $item)
                    <option value="{{ $item['id'] }}" @selected($college === $item['id'])>
                        {{ $item['name'] }}
                    </option>
                @endforeach
            </select>
            <x-field-error field="college" />
        </div>
        <x-searchable-select
            id="department"
            :label="$tab === 'curricula' ? 'Program department' : 'Subject department'"
            model="department"
            :options="$departmentOptions"
            placeholder="All departments"
        />
        <x-searchable-select
            id="program"
            label="Program"
            model="program"
            :options="$programOptions"
            placeholder="All programs"
        />
    </div>
    <div class="grid items-end gap-4 border-t border-stone-100 p-5 sm:grid-cols-2 xl:grid-cols-4">
        <div>
            <label class="field-label" for="curriculum-status">Status</label>
            <select
                id="curriculum-status"
                name="status"
                data-filter
                class="control"
            >
                <option value="">All permitted statuses</option>
                @foreach (\App\Services\Curriculum\Catalog\ListService::STATUSES as $value => $label)
                    @if (auth()->user()?->hasAnyPermission(['curricula.view-all', 'curricula.view-assigned', 'curricula.revise-approved']) || $value === 'approved')
                        <option
                            value="{{ $value }}"
                            @selected ($status === $value)
                        >
                            {{ $label }}
                        </option>
                    @endif
                @endforeach
            </select>
            <x-field-error field="status" />
        </div>
        <div>
            <label class="field-label" for="effective-year"
                >Effective year</label
            >
            <select
                class="control"
                id="effective-year"
                name="effectiveYear"
                data-filter
                aria-invalid="{{ $errors->has('effectiveYear') ? 'true' : 'false' }}"
                @error ('effectiveYear')
                    aria-describedby="effectiveYear-error"
                @enderror
            >
                <option value="">All effective years</option>
                @foreach ($yearOptions as $year)
                    <option value="{{ $year }}">{{ $year }}</option>
                @endforeach
            </select>
            <x-field-error field="effectiveYear" />
        </div>
        <div>
            <label class="field-label" for="version-scope">Versions</label>
            <select
                class="control"
                id="version-scope"
                name="scope"
                data-filter
                aria-invalid="{{ $errors->has('scope') ? 'true' : 'false' }}"
                @error ('scope')
                    aria-describedby="scope-error"
                @enderror
            >
                @if ($supportsActiveScope)
                    <option value="active">Active curriculum</option>
                @endif
                <option value="latest">Latest per effective year</option>
                <option value="all">All versions</option>
            </select>
            <x-field-error field="scope" />
        </div>
        @if ($tab === 'curricula')
            <div>
                <label class="field-label" for="curriculum-sort"
                    >Sort curricula</label
                >
                <select
                    id="curriculum-sort"
                    name="sort"
                    data-filter
                    class="control"
                >
                    @foreach (\App\Services\Curriculum\Catalog\ListService::SORTS as $value => $label)
                        <option
                            value="{{ $value }}"
                            @selected ($sort === $value)
                        >
                            {{ $label }}
                        </option>
                    @endforeach
                </select>
                <x-field-error field="sort" />
            </div>
        @endif
    </div>
    @if ($tab === 'catalog')
        <form data-search-form class="border-t border-stone-100 p-5">
            <div
                class="grid gap-4 sm:grid-cols-2 xl:grid-cols-[150px_180px_minmax(0,1fr)_auto]"
            >
                <div>
                    <label class="field-label" for="prefix"
                        >Catalog prefix</label
                    >
                    <select
                        class="control"
                        id="prefix"
                        name="prefix"
                        data-filter
                        aria-invalid="{{ $errors->has('prefix') ? 'true' : 'false' }}"
                        @error ('prefix')
                            aria-describedby="prefix-error"
                        @enderror
                    >
                        <option value="">All prefixes</option>
                        @foreach ($prefixOptions as $value)
                            <option value="{{ $value }}">{{ $value }}</option>
                        @endforeach
                    </select>
                    <x-field-error field="prefix" />
                </div>
                <div>
                    <label class="field-label" for="code">Code or number</label>
                    <input
                        class="control"
                        id="code"
                        name="code"
                        data-filter
                        placeholder="e.g. IT 101 or 101"
                        maxlength="100"
                        aria-invalid="{{ $errors->has('code') ? 'true' : 'false' }}"
                        @error ('code')
                            aria-describedby="code-error"
                        @enderror
                    />
                    <x-field-error field="code" />
                </div>
                <div>
                    <label class="field-label" for="keyword"
                        >Descriptive title or phrase</label
                    >
                    <input
                        type="search"
                        class="control"
                        id="keyword"
                        name="keyword"
                        data-filter
                        placeholder="e.g. Introduction to Computing"
                        maxlength="150"
                        aria-invalid="{{ $errors->has('keyword') ? 'true' : 'false' }}"
                        @error ('keyword')
                            aria-describedby="keyword-error"
                        @enderror
                    />
                    <x-field-error field="keyword" />
                </div>
                <button type="submit" class="button-primary self-end">
                    Search subjects <span aria-hidden="true">&rarr;</span>
                </button>
            </div>
            <div
                class="mt-4 flex flex-wrap gap-x-6 gap-y-3 text-xs text-muted"
            >
                <div>
                    <label class="flex cursor-pointer items-center gap-2">
                        <input
                            type="checkbox"
                            name="wholePhrase"
                            data-filter
                            class="accent-cobra-green h-4 w-4"
                            aria-invalid="{{ $errors->has('wholePhrase') ? 'true' : 'false' }}"
                            @error ('wholePhrase')
                                aria-describedby="wholePhrase-error"
                            @enderror
                        />
                        Match whole word or phrase
                    </label>
                    <x-field-error field="wholePhrase" />
                </div>
                <div>
                    <label class="flex cursor-pointer items-center gap-2">
                        <input
                            type="checkbox"
                            name="similarSpellings"
                            data-filter
                            @disabled ($wholePhrase)
                            class="accent-cobra-green h-4 w-4 disabled:opacity-40"
                            aria-invalid="{{ $errors->has('similarSpellings') ? 'true' : 'false' }}"
                            @error ('similarSpellings')
                                aria-describedby="similarSpellings-error"
                            @enderror
                        />
                        Include close spellings
                    </label>
                    <x-field-error field="similarSpellings" />
                </div>
                <p class="text-muted">Filters work together. All versions are included by default in this view.</p>
            </div>
        </form>
    @endif
    </div>
</section>
