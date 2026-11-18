{{-- Live preview pane beside an editor ($part: components | map). Filled by public/js/entry/live-preview.js. --}}
<aside class="entry-preview" data-live-preview="{{ $part }}" data-preview-url="{{ $url }}" aria-labelledby="{{ $part }}-preview-title">
    <div class="entry-preview-header">
        <h3 id="{{ $part }}-preview-title" class="text-sm font-semibold text-cobra-green">Preview · how it will look</h3>
        <span data-preview-updating class="text-xs text-muted" aria-hidden="true" hidden>Updating…</span>
    </div>
    <p data-preview-status role="status" class="text-xs text-brand-brown"></p>
    <div data-preview-body aria-live="off" class="mt-3 text-sm">The preview appears once a program is selected.</div>
</aside>
