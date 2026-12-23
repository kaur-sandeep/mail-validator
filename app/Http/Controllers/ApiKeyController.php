<?php

namespace App\Http\Controllers;

use App\Models\ApiKey;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ApiKeyController extends Controller
{
    public function index(Request $request): View
    {
        return view('settings.api-keys', [
            'keys' => $request->user()->apiKeys()->withCount('usageLogs')->latest()->get(),
            'usage' => $request->user()->apiKeys()->with('usageLogs')->get()->pluck('usageLogs')->flatten()->sortByDesc('created_at')->take(20),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        $plainTextKey = 'mg_live_'.Str::random(48);

        $request->user()->apiKeys()->create([
            'name' => $data['name'],
            'key_prefix' => substr($plainTextKey, 0, 16),
            'key_hash' => hash('sha256', $plainTextKey),
            'abilities' => ['verify:single', 'verify:bulk'],
        ]);

        return back()->with('newApiKey', $plainTextKey);
    }

    public function revoke(Request $request, ApiKey $apiKey): RedirectResponse
    {
        abort_unless($apiKey->user_id === $request->user()->id, 404);
        $apiKey->forceFill(['revoked_at' => now()])->save();

        return back()->with('status', 'API key revoked.');
    }
}