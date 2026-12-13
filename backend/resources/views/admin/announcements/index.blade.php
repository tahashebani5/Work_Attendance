@extends('admin.layout')
@section('title', __('Announcements'))

@section('content')
<header class="ph">
    <div style="display:flex;flex-direction:column;gap:6px">
        <h1>{{ __('Announcements') }}</h1>
        <span class="sub" style="font-size:13px">{{ __('Send a message to employees. It arrives as a notification on their phone and stays in their notification list.') }}</span>
    </div>
    <a class="b1" href="#announcementForm">{{ __('New announcement') }}</a>
</header>

<div class="cols">
    <section class="panel wide">
        <div class="scroll" style="border-top:0">
            <table class="t">
                <thead><tr><th>{{ __('Announcement') }}</th><th>{{ __('Sent to') }}</th><th>{{ __('Sent on') }}</th><th>{{ __('Read') }}</th></tr></thead>
                <tbody>
                @forelse ($announcements as $a)
                    <tr>
                        <th scope="row" style="max-width:360px">
                            <b style="color:var(--text);font-weight:600">{{ $a->title }}</b>
                            <div class="sub" style="white-space:normal;margin-top:2px">{{ \Illuminate\Support\Str::limit($a->body, 140) }}</div>
                        </th>
                        <td>{{ $a->workLocation?->name ?? __('All employees') }}</td>
                        <td style="white-space:nowrap">{{ $a->created_at->format('Y-m-d H:i') }}
                            @if ($a->sender)<div class="sub">{{ $a->sender->name }}</div>@endif</td>
                        <td class="num">{{ $a->read_count }} / {{ $a->recipients_count }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="muted">{{ __('No announcements yet.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($announcements->hasPages())<div style="padding:12px 18px">{{ $announcements->links() }}</div>@endif
    </section>

    <form id="announcementForm" class="card narrow" method="POST" action="{{ route('admin.announcements.store') }}"
          onsubmit="return confirm('{{ __('Send this announcement now?') }}')">
        @csrf
        <h2>{{ __('New announcement') }}</h2>
        <label class="f">{{ __('Title') }}
            <input name="title" value="{{ old('title') }}" required maxlength="191" placeholder="{{ __('Office closed on Thursday') }}"></label>
        <label class="f">{{ __('Message') }}
            <textarea name="body" required maxlength="2000" rows="5">{{ old('body') }}</textarea></label>
        <label class="f">{{ __('Send to') }}
            <select name="work_location_id">
                <option value="">{{ __('All employees') }}</option>
                @foreach ($locations as $l)
                    <option value="{{ $l->id }}" @selected((string) old('work_location_id') === (string) $l->id)>{{ __('Employees of :area', ['area' => $l->name]) }}</option>
                @endforeach
            </select>
            <span class="help">{{ __('Only active employees receive it. It cannot be edited or taken back after sending.') }}</span></label>
        <div><button class="b1" type="submit">{{ __('Send announcement') }}</button></div>
    </form>
</div>
@endsection
