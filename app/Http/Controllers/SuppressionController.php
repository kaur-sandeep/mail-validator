<?php

namespace App\Http\Controllers;

use App\Models\SuppressionEntry;
use App\Services\SuppressionListService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SuppressionController extends Controller
{
    public function index(Request $request): View
    {
        return view('settings.suppressions', [
            'entries' => $request->user()->suppressionEntries()->latest('suppressed_at')->paginate(50),
        ]);
    }

    public function store(Request $request, SuppressionListService $suppressions): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:320'],
            'reason' => ['required', 'in:user_suppression,complaint,unsubscribe'],
        ]);

        $suppressions->add($data['email'], $data['reason'], $request->user());

        return back()->with('status', 'Address added to your suppression list.');
    }

    public function destroy(Request $request, SuppressionEntry $suppressionEntry): RedirectResponse
    {
        abort_unless($suppressionEntry->user_id === $request->user()->id, 404);
        abort_if($suppressionEntry->reason !== SuppressionEntry::REASON_USER, 403);
        $suppressionEntry->delete();

        return back()->with('status', 'Suppression entry removed.');
    }
}