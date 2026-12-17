@props(['route', 'icon', 'text', 'badge' => null, 'color' => '', 'active' => null])
@php
    $on = $active !== null ? request()->routeIs(...explode(',', $active)) : request()->routeIs(\Illuminate\Support\Str::before($route, '.').'.*', $route);
@endphp
<a href="{{ route($route) }}" @class(['on' => $on])>
    <x-icon :name="$icon"/>
    <span>{{ $text }}</span>
    @if ($badge)<span class="badge {{ $color }}">{{ $badge }}</span>@endif
</a>
