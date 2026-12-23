<?php

namespace App\Http\Controllers;

use App\Models\EmailVerification;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $counts = $user->verifications()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $history = collect(range(13, 0))->map(function (int $days) use ($user): array {
            $date = Carbon::today()->subDays($days);

            return [
                'label' => $date->format('M j'),
                'total' => $user->verifications()->whereDate('created_at', $date)->count(),
            ];
        });

        return view('dashboard', [
            'total' => (int) $counts->sum(),
            'clean' => (int) $counts->get(EmailVerification::STATUS_CLEAN, 0),
            'dirty' => (int) $counts->get(EmailVerification::STATUS_DIRTY, 0),
            'risky' => (int) $counts->get(EmailVerification::STATUS_RISKY, 0),
            'unknown' => (int) $counts->get(EmailVerification::STATUS_UNKNOWN, 0),
            'history' => $history,
            'recentLists' => $user->emailLists()->latest()->limit(5)->get(),
            'creditTransactions' => $user->creditTransactions()->latest()->limit(10)->get(),
        ]);
    }
}