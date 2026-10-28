<section class="panel mb-7" aria-labelledby="filter-title">
    <div
        class="flex items-center justify-between border-b border-stone-100 px-5 py-4"
    >
        <h2 id="filter-title" class="font-semibold text-ink">
            {{ $tab === 'catalog' ? 'Find subjects' : 'Find a curriculum' }}
        </h2>
        <button
            type="button"
            data-action="resetFilters"
            class="text-cobra-green text-xs font-semibold hover:underline"
        >
            Reset filters
        </button>
    </div>
    <div class="grid items-end gap-4 p-5 md:grid-cols-3">
        <x-searchable-select
            id="program"
            label="Program"
            model="program"
            :options="$programOptions"
            placeholder="All programs"
        />
        <div>
            <label class="field-label" for="curriculum-status">Status</label>
            <select
                id="curriculum-status"
                name="status"
                data-filter
                class="control"
            >
                <option value="">All permitted statuses</option>
                @foreach (\App\Services\Curriculum\Catalog\CurriculumListService::STATUSES as $value => $label)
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
                    @foreach (\App\Services\Curriculum\Catalog\CurriculumListService::SORTS as $value => $label)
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
    <details class="catalog-more-filters border-t border-stone-200" @if ($department !== '' || $effectiveYear !== '' || $scope !== ($tab === 'catalog' ? 'all' : 'latest') || $college !== '' || $errors->any()) open @endif>
        <summary class="disclosure-summary text-sm font-medium text-cobra-green">More filters <span class="text-xs font-normal text-muted">College, department, effective year and versions</span></summary>
        <div class="grid gap-4 px-5 pb-5 sm:grid-cols-2 xl:grid-cols-4">
            <div class="lg:hidden">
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
                        <option value="{{ $item['id'] }}">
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
        </div>
    </details>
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
</section>
