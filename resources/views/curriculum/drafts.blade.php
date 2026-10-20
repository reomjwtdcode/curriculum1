<main class="mx-auto max-w-4xl px-5 py-10">
    <a href="{{ route('curricula.index') }}" class="text-cobra-green text-sm">Back to curricula</a>
    <h1 class="mt-5 text-3xl font-semibold">My unfinished drafts</h1>
    <p class="mt-3 text-sm text-slate-500">These entries are not published or submitted. Finish and review them before saving the curriculum.</p>
    @forelse ($drafts as $draft)
        <a class="panel mt-4 block p-5" href="{{ route('curricula.drafts.edit', $draft->id) }}">
            <strong>{{ ($draft->payload['title'] ?? '') ?: 'Untitled curriculum' }}</strong>
            <p class="mt-2 text-sm text-slate-500">Updated {{ $draft->updated_at }} &middot; Continue editing</p>
        </a>
    @empty
        <p class="mt-6 text-slate-500">No unfinished drafts yet.</p>
    @endforelse
</main>
