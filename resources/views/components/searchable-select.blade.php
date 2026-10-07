@props(['id', 'label', 'model', 'options', 'placeholder'])

@php
    $choices = array_merge([['id' => '', 'name' => $placeholder]], array_map(fn ($option) => ['id' => (string) $option['id'], 'name' => $option['name']], $options));
@endphp

<div
    class="relative min-w-0"
    wire:key="searchable-{{ $id }}-{{ md5(json_encode($choices)) }}"
    x-data="{
        value: $wire.entangle(@js($model)).live,
        options: @js($choices),
        open: false,
        query: '',
        active: 0,
        get selectedLabel() {
            return this.options.find(option => option.id === this.value)?.name ?? this.options[0].name;
        },
        get filtered() {
            const term = this.query.trim().toLocaleLowerCase();
            return this.options.filter(option => option.name.toLocaleLowerCase().includes(term));
        },
        show() {
            this.query = '';
            this.active = Math.max(0, this.options.findIndex(option => option.id === this.value));
            this.open = true;
            this.$nextTick(() => { this.$refs.search.focus(); this.scrollActive(); });
        },
        close(restoreFocus = false) {
            this.open = false;
            this.query = '';
            if (restoreFocus) this.$refs.trigger.focus();
        },
        move(step) {
            if (!this.filtered.length) return;
            this.active = (this.active + step + this.filtered.length) % this.filtered.length;
            this.$nextTick(() => this.scrollActive());
        },
        scrollActive() {
            this.$refs.list.querySelector('[data-index=\'' + this.active + '\']')?.scrollIntoView({ block: 'nearest' });
        },
        choose(option) {
            if (!option) return;
            this.value = option.id;
            this.close(true);
        }
    }"
    @click.outside="close()"
    @focusout="if (!$el.contains($event.relatedTarget)) close()"
    @keydown.escape.stop.prevent="close(true)"
>
    <label class="field-label" id="{{ $id }}-label" for="{{ $id }}">{{ $label }}</label>
    <button
        type="button" id="{{ $id }}" x-ref="trigger"
        class="control flex items-center justify-between gap-3 text-left"
        aria-haspopup="listbox" aria-controls="{{ $id }}-options" :aria-expanded="open"
        :title="selectedLabel"
        @click="open ? close() : show()"
        @keydown.arrow-down.prevent="show()" @keydown.arrow-up.prevent="show()"
    >
        <span class="truncate" x-text="selectedLabel">{{ $placeholder }}</span>
        <svg class="h-4 w-4 shrink-0 text-slate-500" :class="{ 'rotate-180': open }" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m5 7.5 5 5 5-5"/></svg>
    </button>

    <div x-cloak x-show="open" class="absolute left-0 right-0 z-30 mt-2 overflow-hidden rounded-lg border border-stone-200 bg-white shadow-lg">
        <div class="border-b border-stone-100 p-2">
            <input
                type="text" x-ref="search" x-model="query" class="control"
                placeholder="Search {{ strtolower($label) }}..." aria-label="Search {{ strtolower($label) }}"
                role="combobox" aria-autocomplete="list" aria-controls="{{ $id }}-options" :aria-expanded="open"
                :aria-activedescendant="open && filtered.length ? '{{ $id }}-option-' + active : null"
                autocomplete="off" spellcheck="false"
                @input="active = 0; $refs.list.scrollTop = 0"
                @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
                @keydown.enter.prevent="choose(filtered[active])"
            >
        </div>
        <ul id="{{ $id }}-options" x-ref="list" role="listbox" aria-labelledby="{{ $id }}-label" class="max-h-64 overflow-y-auto overscroll-contain p-1">
            <template x-for="(option, index) in filtered" :key="option.id">
                <li
                    :id="'{{ $id }}-option-' + index" :data-index="index" role="option"
                    :aria-selected="value === option.id"
                    class="flex cursor-pointer items-start justify-between gap-2 rounded-md px-3 py-2.5 text-sm leading-snug"
                    :class="index === active ? 'bg-cobra-green/10 text-cobra-green' : 'text-slate-700'"
                    @mouseenter="active = index" @mousedown.prevent @click="choose(option)"
                >
                    <span class="min-w-0 break-words" x-text="option.name"></span>
                    <svg x-show="value === option.id" class="mt-0.5 h-4 w-4 shrink-0 text-clsu-green" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m4 10 4 4 8-8"/></svg>
                </li>
            </template>
        </ul>
        <p x-show="filtered.length === 0" role="status" class="px-4 py-3 text-sm text-slate-500">No matching {{ strtolower($label) === 'program' ? 'programs' : 'departments' }}.</p>
    </div>
</div>
