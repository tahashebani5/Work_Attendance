@props(['meta'])
@php
    $current = (int) ($meta['current_page'] ?? 1);
    $last = (int) ($meta['last_page'] ?? 1);
    $url = fn ($p) => request()->fullUrlWithQuery(['page' => $p]);
    $pages = collect(range(max(1, $current - 2), min($last, $current + 2)));
@endphp
@if ($last > 1 || ($meta['total'] ?? 0) > 0)
<div class="card-f pager">
    <span class="info">{{ number_format($meta['total'] ?? 0) }} سجل · صفحة {{ $current }} من {{ max(1, $last) }}</span>
    @if ($last > 1)
        @if ($current > 1)<a href="{{ $url($current - 1) }}" title="السابق"><x-icon name="arrow-r" style="width:14px;height:14px"/></a>@else<span class="off"><x-icon name="arrow-r" style="width:14px;height:14px"/></span>@endif
        @if ($pages->first() > 1)<a href="{{ $url(1) }}">1</a>@if ($pages->first() > 2)<span class="off">…</span>@endif @endif
        @foreach ($pages as $p)
            @if ($p === $current)<span class="on">{{ $p }}</span>@else<a href="{{ $url($p) }}">{{ $p }}</a>@endif
        @endforeach
        @if ($pages->last() < $last)@if ($pages->last() < $last - 1)<span class="off">…</span>@endif<a href="{{ $url($last) }}">{{ $last }}</a>@endif
        @if ($current < $last)<a href="{{ $url($current + 1) }}" title="التالي"><x-icon name="arrow" style="width:14px;height:14px"/></a>@else<span class="off"><x-icon name="arrow" style="width:14px;height:14px"/></span>@endif
    @endif
</div>
@endif
