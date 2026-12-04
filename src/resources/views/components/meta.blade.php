{{-- src/resources/views/components/meta.blade.php --}}
@props([
    'meta' => null,
])

@php
    $metaObj = $meta ?? app('meta');
    [$metaTags, $og, $twitter] = $metaObj->toArray();
@endphp

@if (!empty($metaObj->canonical))
    <link rel="canonical" href="{{ $metaObj->canonical }}" />
@endif

{{-- SEO Meta Tags --}}
@foreach ($metaTags as $k => $v)
    @if ($k !== 'canonical' && $v !== null && $v !== '')
        <meta name="{{ $k }}" content="{{ $v }}" />
    @endif
@endforeach

{{-- Open Graph Meta Tags --}}
@foreach ($og as $k => $v)
    @if ($v !== null && $v !== '')
        <meta property="og:{{ $k }}" content="{{ $v }}" />
    @endif
@endforeach

{{-- Twitter Card Meta Tags --}}
@foreach ($twitter as $k => $v)
    @if ($v !== null && $v !== '')
        <meta name="twitter:{{ $k }}" content="{{ $v }}" />
    @endif
@endforeach

{{-- JSON-LD 스크립트 자동 출력 로직 --}}
@if (!empty($metaObj->structuredData))
    <script type="application/ld+json">
    @json($metaObj->structuredData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
    </script>
@endif
