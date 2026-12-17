@props(['group', 'code', 'text' => null])
<span {{ $attributes->merge(['class' => 'pill '.\App\Support\Labels::color($group, $code)]) }}><i></i>{{ $text ?? label($group, $code) }}</span>
