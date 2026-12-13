@extends('admin.layout')
@section('title', __('Settings'))

@section('content')
<header class="ph">
    <div style="display:flex;flex-direction:column;gap:6px">
        <h1>{{ __('Settings') }}</h1>
        <span class="sub" style="font-size:13px">{{ __('How employees check in. Every change is kept in the permanent log with your name and reason.') }}</span>
    </div>
    <div class="tools"><button class="b1" type="submit" form="settingsForm">{{ __('Save changes') }}</button></div>
</header>

<form id="settingsForm" method="POST" action="{{ route('admin.settings.update') }}" class="cols">
    @csrf @method('PUT')

    <div class="wide" style="display:flex;flex-direction:column;gap:16px">
        <section class="card">
            <div><h2>{{ __('Check-in mode') }}</h2></div>
            @php($mode = old('attendance_mode', $values['attendance_mode']))
            <fieldset class="f" style="border:0;padding:0;margin:0" aria-label="{{ __('Check-in mode') }}">
                <label class="opt"><div><b>{{ __('Button check-in (recommended)') }}</b><span>{{ __('The employee presses Check in at work, with a photo if the photo rule asks for one.') }}</span></div>
                    <input type="radio" name="attendance_mode" value="manual" @checked($mode === 'manual')></label>
                <label class="opt"><div><b>{{ __('Automatic check-in') }}</b><span>{{ __('The employee is checked in when the phone arrives in the work area. No photo is taken.') }}</span></div>
                    <input type="radio" name="attendance_mode" value="auto" @checked($mode === 'auto')></label>
            </fieldset>
            <div class="flash" style="background:#FFF7ED;color:var(--orange)">
                {{ __('Automatic check-in needs the "Always" location permission and uses more battery. It only detects arrival; no route is stored. Check-out stays manual.') }}
            </div>
        </section>

        <section class="card">
            <div><h2>{{ __('Photo at check-in') }}</h2><span class="hint">{{ __('The default for everyone. You can change it per employee on the Employees page.') }}</span></div>
            <input type="hidden" name="check_in_photo" value="off">
            <label class="opt"><div><b>{{ __('Require a photo at check-in') }}</b><span>{{ __('Not used in automatic mode.') }}</span></div>
                <input class="switch" type="checkbox" name="check_in_photo" value="required" @checked(old('check_in_photo', $values['check_in_photo']) === 'required')></label>
            @php($kind = old('check_in_photo_kind', $values['check_in_photo_kind']))
            <fieldset class="f" style="border:0;padding:0;margin:0">
                <legend style="padding:0;margin-bottom:6px">{{ __('Photo kind') }}</legend>
                <div class="segs" role="radiogroup">
                    <label><input type="radio" name="check_in_photo_kind" value="selfie" @checked($kind === 'selfie')><span>{{ __('Selfie') }}</span></label>
                    <label><input type="radio" name="check_in_photo_kind" value="office" @checked($kind === 'office')><span>{{ __('Photo of the office') }}</span></label>
                </div>
                <span class="help">{{ __('An office photo is taken with the back camera and is not compared with the employee\'s face.') }}</span>
            </fieldset>
        </section>
    </div>

    <div class="narrow" style="display:flex;flex-direction:column;gap:16px">
        <section class="card">
            <h2>{{ __('Offline') }}</h2>
            <input type="hidden" name="offline_check_in" value="off">
            <label class="opt"><div><b>{{ __('Allow offline check-in') }}</b><span>{{ __('With no internet the phone saves the check-in and sends it later. The server computes the real time; unusual cases go to review.') }}</span></div>
                <input class="switch" type="checkbox" name="offline_check_in" value="on" @checked(old('offline_check_in', $values['offline_check_in']) === 'on')></label>
        </section>
        <section class="card">
            <label class="f">{{ __('Reason for the change') }}<textarea name="reason" required minlength="10" maxlength="1000" rows="3">{{ old('reason') }}</textarea>
                <span class="help">{{ __('At least 10 characters.') }}</span></label>
        </section>
    </div>
</form>
@endsection
