{{--
    Frame for the stand-alone account pages (Sign in, Change password): one centered card
    with a deep green CLSU brand header. The page's alerts, form and card footer go in the
    default slot; anything that belongs under the card (the local sample-role link) goes in `after`.
--}}
@props ([
    'title',
    'description' => null,
    'after' => null,
])
<main class="sign-in">
    <div class="sign-in-card">
        <header class="sign-in-card-head">
            <div class="sign-in-brand">
                <img
                    src="{{ asset('images/clsu-logo-green.png') }}"
                    alt="Central Luzon State University"
                    width="56"
                    height="56"
                />
                <p>
                    <span class="sign-in-brand-title">CAIS</span>
                    <span class="sign-in-brand-subtitle">Curriculum Management</span>
                </p>
            </div>
        </header>
        <div class="sign-in-card-body">
            <h1 class="sign-in-title">{{ $title }}</h1>
            @if ($description)
                <p class="sign-in-description">{{ $description }}</p>
            @endif
            {{ $slot }}
        </div>
    </div>
    {{ $after }}
    {{-- The logo's alt text already names the university for screen readers. --}}
    <p class="sign-in-university" aria-hidden="true">Central Luzon State University</p>
</main>
