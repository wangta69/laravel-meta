{{-- src/resources/views/components/edit-auth.blade.php --}}
@props([
    'meta' => null,
    'skin' => null,
])

@php
    $meta = $meta ?? app('meta');
@endphp

@auth
    @if (Auth::user()->hasRole('administrator'))
        <x-pondol-meta::edit :meta="$meta" :skin="$skin" {{ $attributes }} />
    @endif
@endauth
