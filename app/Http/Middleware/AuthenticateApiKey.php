<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Partner API keys for the versioned API: `Authorization: Bearer <key>`
 * or `?api_key=<key>` for simple integrations and browser checks.
 * Only the hash is stored; the first 8 characters (the prefix) select
 * the row so lookups never scan the table.
 */
class AuthenticateApiKey
{
    public function handle(Request $request, Closure $next, string ...$scopes): Response
    {
        $token = $this->tokenFrom($request);

        if ($token === null) {
            return response()->json(['message' => 'Unauthenticated. Pass a partner API key.'], 401);
        }

        $key = ApiKey::query()
            ->where('prefix', mb_substr($token, 0, 8))
            ->first();

        if ($key === null || ! hash_equals($key->token_hash, hash('sha256', $token))) {
            return response()->json(['message' => 'Invalid API key.'], 401);
        }

        if (! $key->isUsable()) {
            return response()->json(['message' => 'This API key is revoked or expired.'], 401);
        }

        foreach ($scopes as $scope) {
            if (! $key->hasScope($scope)) {
                return response()->json(['message' => "This API key lacks the {$scope} scope."], 403);
            }
        }

        if (! $key->allowsRequest()) {
            return response()->json([
                'message' => 'Daily quota exceeded.',
                'quota_per_day' => $key->quota_per_day,
                'resets_at' => $key->resetsAt()->toDateTimeString(),
                'hint' => 'Talk to us about a partner plan to raise your quota.',
                'contact' => config('app.sales_contact', config('app.url').'/searcher/rentals'),
            ], 429);
        }

        $key->recordUse();
        $request->attributes->set('api_key', $key);

        return $next($request);
    }

    protected function tokenFrom(Request $request): ?string
    {
        $header = (string) $request->header('Authorization', '');

        if (str_starts_with($header, 'Bearer ')) {
            return trim(mb_substr($header, 7));
        }

        $query = $request->query('api_key');

        return is_string($query) && $query !== '' ? $query : null;
    }
}
