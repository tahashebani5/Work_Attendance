@extends('admin.layout')
@section('title', __('Holidays'))

@section('content')
<header class="ph">
    <div style="display:flex;flex-direction:column;gap:6px">
        <h1>{{ __('Holidays') }}</h1>
        <span class="sub" style="font-size:13px">{{ __('Nobody is marked absent on a holiday, and holidays are not counted in leave requests.') }}</span>
    </div>
    <div class="tools">
        <a class="b2" href="{{ route('admin.holidays.index', ['year' => $year - 1]) }}" aria-label="{{ __('Previous year') }}">‹ {{ $year - 1 }}</a>
        <b style="padding:0 6px">{{ $year }}</b>
        <a class="b2" href="{{ route('admin.holidays.index', ['year' => $year + 1]) }}" aria-label="{{ __('Next year') }}">{{ $year + 1 }} ›</a>
    </div>
</header>

<div class="cols">
    <section class="panel wide">
        <div class="scroll" style="border-top:0">
            <table class="t">
                <thead><tr><th>{{ __('Holiday') }}</th><th>{{ __('From') }}</th><th>{{ __('To') }}</th><th>{{ __('Days') }}</th><th class="end"></th></tr></thead>
                <tbody>
                @forelse ($holidays as $h)
                    <tr>
                        <th scope="row"><b style="color:var(--text);font-weight:600">{{ $h->name }}</b></th>
                        <td>{{ $h->starts_on->translatedFormat('D j M Y') }}</td>
                        <td>{{ $h->ends_on->translatedFormat('D j M Y') }}</td>
                        <td class="num">{{ $h->starts_on->diffInDays($h->ends_on) + 1 }}</td>
                        <td class="end"><form class="inline" method="POST" action="{{ route('admin.holidays.destroy', $h) }}" onsubmit="return confirm('{{ __('Delete this holiday?') }}')">@csrf @method('DELETE')<button class="b2 bs danger">{{ __('Delete') }}</button></form></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted">{{ __('No holidays this year.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <form class="card narrow" method="POST" action="{{ route('admin.holidays.store') }}">
        @csrf
        <h2>{{ __('Add holiday') }}</h2>
        <label class="f">{{ __('Name') }}<input name="name" value="{{ old('name') }}" required maxlength="191" placeholder="{{ __('Eid al-Fitr') }}"></label>
        <div class="grid2" style="grid-template-columns:1fr 1fr">
            <label class="f">{{ __('From') }}<input type="date" name="starts_on" value="{{ old('starts_on') }}" required></label>
            <label class="f">{{ __('To') }}<input type="date" name="ends_on" value="{{ old('ends_on') }}"><span class="help">{{ __('Leave empty for one day.') }}</span></label>
        </div>
        <div><button class="b1" type="submit">{{ __('Add holiday') }}</button></div>
    </form>
</div>
@endsection
