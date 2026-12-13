{{-- $row from DashboardController::row() --}}
@switch($row['state'])
    @case('outside') <span class="pill r"><i></i>{{ __('Outside · :n min', ['n' => $row['exit']->minutesOutside()]) }}</span> @break
    @case('signal_lost') <span class="pill s">{{ __('No location signal') }}</span> @break
    @case('checked_out') <span class="pill n"><i></i>{{ __('Checked out') }}</span> @break
    @case('absent') <span class="pill r"><i></i>{{ __('Absent') }}</span> @break
    @case('day_off') <span class="pill n"><i></i>{{ __('Day off') }}</span> @break
    @case('holiday') <span class="pill bl"><i></i>{{ __('Holiday') }}</span> @break
    @case('on_leave') <span class="pill bl"><i></i>{{ __('On leave') }}</span> @break
    @case('not_yet') <span class="pill n"><i></i>{{ __('Not yet') }}</span> @break
    @default
        @if ($row['attendance']?->status === 'late')
            <span class="pill o"><i></i>{{ __('Late :n m', ['n' => $row['attendance']->late_minutes]) }}</span>
        @else
            <span class="pill g"><i></i>{{ __('In the area') }}</span>
        @endif
@endswitch
