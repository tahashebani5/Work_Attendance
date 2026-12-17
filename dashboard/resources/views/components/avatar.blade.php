@props(['name' => '', 'photo' => null, 'size' => ''])
<span {{ $attributes->merge(['class' => 'avatar '.$size]) }}>@if ($photo)<img src="{{ $photo }}" alt="">@else{{ initials($name) }}@endif</span>
