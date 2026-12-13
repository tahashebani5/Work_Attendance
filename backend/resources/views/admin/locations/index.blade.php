@extends('admin.layout')
@section('title', __('Work areas'))

@section('content')
<header class="ph">
    <div style="display:flex;flex-direction:column;gap:6px">
        <h1>{{ __('Work areas') }}</h1>
        <span class="sub" style="font-size:13px">{{ __('Employees can only check in inside the circle of their work area.') }}</span>
    </div>
    <a class="b1" href="{{ route('admin.locations.create') }}">{{ __('Add work area') }}</a>
</header>

<section class="panel">
    <div class="scroll" style="border-top:0">
        <table class="t">
            <thead><tr><th>{{ __('Work area') }}</th><th>{{ __('Address') }}</th><th>{{ __('Center') }}</th><th>{{ __('Radius') }}</th><th>{{ __('Employees') }}</th><th>{{ __('Status') }}</th><th class="end"></th></tr></thead>
            <tbody>
            @forelse ($locations as $l)
                <tr>
                    <th scope="row"><b style="color:var(--text);font-weight:600">{{ $l->name }}</b></th>
                    <td>{{ $l->address ?? '—' }}</td>
                    <td class="num"><a target="_blank" rel="noopener" href="https://www.openstreetmap.org/?mlat={{ $l->latitude }}&mlon={{ $l->longitude }}#map=18/{{ $l->latitude }}/{{ $l->longitude }}">{{ number_format($l->latitude, 5) }}, {{ number_format($l->longitude, 5) }}</a></td>
                    <td class="num">{{ $l->hasPolygon() ? __('Drawn shape') : $l->radius_meters.' '.__('m') }}
                        @if ($l->require_wifi)<span class="pill bl"><i></i>{{ __('Wi-Fi') }}</span>@endif
                        @if ($l->kiosk_token)<span class="pill bl"><i></i>{{ __('QR kiosk') }}</span>@endif</td>
                    <td class="num">{{ $l->users_count }}</td>
                    <td>@if ($l->is_active)<span class="pill g"><i></i>{{ __('Active') }}</span>@else<span class="pill n"><i></i>{{ __('Off') }}</span>@endif</td>
                    <td class="end" style="white-space:nowrap">
                        <a class="b2 bs" href="{{ route('admin.locations.edit', $l) }}">{{ __('Edit') }}</a>
                        <form class="inline" method="POST" action="{{ route('admin.locations.destroy', $l) }}" onsubmit="return confirm('{{ __('Delete this work area?') }}')">@csrf @method('DELETE')<button class="b2 bs danger">{{ __('Delete') }}</button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">{{ __('No work areas yet.') }} <a href="{{ route('admin.locations.create') }}">{{ __('Add work area') }}</a></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
