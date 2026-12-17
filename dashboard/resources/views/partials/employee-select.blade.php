<div class="field">
    <label>الموظف</label>
    <select class="input" name="user_id">
        <option value="">الكل</option>
        @foreach ($lookups['employees'] as $emp)<option value="{{ $emp['id'] }}" @selected(($filters['user_id'] ?? '') == $emp['id'])>{{ $emp['name'] }}</option>@endforeach
    </select>
</div>
