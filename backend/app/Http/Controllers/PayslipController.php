<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\MonthlySummary;
use App\Services\RequestService;
use App\Support\TableExport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * The employee's monthly attendance statement as a PDF. Opened from the app through a signed link
 * (valid 30 minutes), so the phone's browser can download it without the API token.
 */
class PayslipController extends Controller
{
    public function __invoke(Request $request, User $user, string $month, MonthlySummary $summary, RequestService $requests): Response
    {
        abort_unless(preg_match('/^\d{4}-\d{2}$/', $month), 404);
        $start = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();
        abort_if($start->isAfter(now()), 404);

        if (in_array($request->query('lang'), ['ar', 'en'], true)) {
            app()->setLocale($request->query('lang'));
        }

        $user->loadMissing('department', 'shift');
        $data = $summary->forUser($user, $start);
        $html = view('payslip', [
            'user' => $user,
            'month' => $start,
            'totals' => $data['totals'],
            'days' => $data['days'],
            'balance' => $requests->annualBalance($user, $start->year),
        ])->render();

        return TableExport::pdfResponse($html, 'attendance_'.$user->employee_code.'_'.$month.'.pdf');
    }

    public static function link(User $user, string $month, string $lang): string
    {
        return URL::temporarySignedRoute('payslip', now()->addMinutes(30), ['user' => $user->id, 'month' => $month, 'lang' => $lang]);
    }
}
