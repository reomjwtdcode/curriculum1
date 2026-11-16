{{--
    Shared page heading: title with the CLSU underline, optional description,
    optional result count, optional back link (detail pages only) and actions.
    Extra intro content (notes, alternate links) goes in the default slot.
--}}
@props ([
    'title',
    'description' => null,
    'count' => null,
    'countLabel' => null,
    'back' => null,
    'backLabel' => null,
])
<header {{ $attributes->class('page-header') }}>
    @if ($back)
        <a href="{{ $back }}" class="text-link page-header-back"><span aria-hidden="true">&larr;</span> {{ $backLabel }}</a>
    @endif
    <div class="page-header-main">
        <div class="page-header-text">
            <h1>{{ $title }}</h1>
            @if ($description)
                <p class="page-header-description">{{ $description }}</p>
            @endif
            {{ $slot }}
        </div>
        @if (! is_null($count) || isset($actions))
            <div class="page-header-aside">
                @if (! is_null($count))
                    <p class="count-pill"><strong>{{ $count }}</strong> {{ $countLabel }}</p>
                @endif
                {{ $actions ?? '' }}
            </div>
        @endif
    </div>
</header>
