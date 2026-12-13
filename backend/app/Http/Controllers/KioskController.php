<?php

namespace App\Http\Controllers;

use App\Models\WorkLocation;
use App\Services\KioskCode;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use Mpdf\QrCode\Output\Svg;
use Mpdf\QrCode\QrCode;

/**
 * Full-screen page for a tablet at the entrance. It shows a QR code that changes every 30 seconds;
 * employees scan it with the app to check in. The token in the link is the only secret, so the
 * page needs no login.
 */
class KioskController extends Controller
{
    public function show(string $token, KioskCode $codes): View
    {
        $location = $this->location($token);

        return view('kiosk', ['location' => $location, 'svg' => $this->svg($codes->current($location)), 'seconds' => KioskCode::SECONDS]);
    }

    public function code(string $token, KioskCode $codes): JsonResponse
    {
        $location = $this->location($token);
        $now = time();

        return response()->json([
            'svg' => $this->svg($codes->current($location, $now)),
            'next_in' => KioskCode::SECONDS - ($now % KioskCode::SECONDS),
            'time' => now()->format('H:i'),
        ])->header('Cache-Control', 'no-store');
    }

    private function location(string $token): WorkLocation
    {
        abort_unless(strlen($token) >= 32, 404);
        $location = WorkLocation::where('kiosk_token', $token)->where('is_active', true)->first();
        abort_unless($location, 404);

        return $location;
    }

    private function svg(string $code): string
    {
        return (new Svg)->output(new QrCode($code, 'M'), 420);
    }
}
