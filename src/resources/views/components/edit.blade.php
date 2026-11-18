{{-- src/resources/views/components/edit.blade.php --}}
@props([
    'meta' => null,
    'skin' => null,
])

@php
    $meta = $meta ?? app('meta');
    $selectedSkin = $skin ?: (config('pondol-meta.skin') ?: 'default');
    $skinView = "pondol-meta::skins.{$selectedSkin}.edit";

    if (!view()->exists($skinView)) {
        $skinView = view()->exists($selectedSkin) ? $selectedSkin : 'pondol-meta::skins.default.edit';
    }
@endphp

@include($skinView, [
    'meta' => $meta,
    'attributes' => $attributes,
])
