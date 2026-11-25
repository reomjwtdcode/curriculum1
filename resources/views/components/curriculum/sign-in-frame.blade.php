{{--
    Frame for the stand-alone account pages (Sign in, Change password): a deep green
    brand panel beside the form on wide screens, a short green band above it on phones.
    The page's alerts, form and links go in the default slot.
--}}
@props ([
    'title',
    'description' => null,
])
<div class="sign-in">
    <header class="sign-in-brand">
        <div class="sign-in-brand-mark">
            <img
                src="{{ asset('images/clsu-logo-green.png') }}"
                alt="Central Luzon State University"
                width="72"
                height="72"
            />
            <p><strong>CAIS</strong><span>Curriculum Management</span></p>
        </div>
        {{-- The logo's alt text already names the university for screen readers. --}}
        <p class="sign-in-brand-note" aria-hidden="true">Central Luzon State University</p>
    </header>
    <main class="sign-in-main">
        <div class="sign-in-body">
            <h1 class="sign-in-title">{{ $title }}</h1>
            @if ($description)
                <p class="sign-in-description">{{ $description }}</p>
            @endif
            {{ $slot }}
        </div>
    </main>
</div>
