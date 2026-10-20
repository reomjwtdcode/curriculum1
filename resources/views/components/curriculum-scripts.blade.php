<script type="importmap">
    {!! json_encode(['imports' => $imports], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) !!}
</script>
<script type="module" src="{{ $entryUrl }}"></script>
