<?php

namespace App\Http\Controllers;

use App\Domain\Notulensi\Services\QuickMeeting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Rekam Sekarang (POST): membuat rapat mendadak lalu membuka halaman rapat dengan
 * pemberitahuan perekaman (KNF-10) langsung terbuka.
 */
class QuickMeetingController extends Controller
{
    public function __invoke(Request $request, QuickMeeting $quick): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $meeting = $quick->create($user);

        return redirect()->route('meetings.show', ['meeting' => $meeting, 'rekam' => 1]);
    }
}
