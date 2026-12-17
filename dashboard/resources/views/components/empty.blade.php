@props(['title' => 'لا توجد بيانات', 'icon' => 'inbox'])
<div class="empty">
    <x-icon :name="$icon"/>
    <div class="t">{{ $title }}</div>
    @if (trim($slot))<div class="small">{{ $slot }}</div>@endif
</div>
