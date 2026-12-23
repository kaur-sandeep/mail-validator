<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $plainTextKey = $request->bearerToken();

        if (! $plainTextKey || ! str_starts_with($plainTextKey, 'mg_live_')) {
            return response()->json(['message' => 'A valid bearer API key is required.'], 401);
        }

        $key = ApiKey::query()
            ->where('key_hash', hash('sha256', $plainTextKey))
            ->whereNull('revoked_at')
            ->first();

        if (! $key) {
            return response()->json(['message' => 'A valid bearer API key is required.'], 401);
        }

        $rateLimitKey = 'api-key:'.$key->id;
        if (RateLimiter::tooManyAttempts($rateLimitKey, 60)) {
            return response()->json(['message' => 'API rate limit exceeded. Retry in '.RateLimiter::availableIn($rateLimitKey).' seconds.'], 429);
        }
        RateLimiter::hit($rateLimitKey, 60);

        $key->forceFill(['last_used_at' => now()])->save();
        $request->attributes->set('apiKey', $key);

        $response = $next($request);
        if ($request->isMethod('GET')) {
            \App\Models\ApiUsageLog::query()->create([
                'api_key_id' => $key->id,
                'user_id' => $key->user_id,
                'idempotency_key' => (string) \Illuminate\Support\Str::uuid(),
                'endpoint' => '/'.$request->path(),
                'http_method' => 'GET',
                'status_code' => $response->getStatusCode(),
                'request_count' => 0,
            ]);
        }

        return $response;
    }
}