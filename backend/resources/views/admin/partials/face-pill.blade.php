{{-- $score: similarity 0–100 from App\Services\FaceMatcher, or null when not compared --}}
@if ($score !== null)
    @if ($score >= config('attendance.face_match.threshold'))
        <span class="pill g" title="{{ __('Similarity with the reference photo') }}"><i></i>{{ __('Face :n%', ['n' => (int) round($score)]) }}</span>
    @else
        <span class="pill r" title="{{ __('Does not look like the reference photo') }}"><i></i>{{ __('Face mismatch :n%', ['n' => (int) round($score)]) }}</span>
    @endif
@endif
