<?php

namespace App\Http\Middleware;

use App\Enums\SubPermissionKey;
use App\Support\TenancyContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gates a route on organization-scoped sub-permissions for the
 * current tenancy. Owners always pass; other members must hold at
 * least one of the listed permissions via their assigned sub-role.
 * Accepts several keys as `sub-permission:payment.manage,payment.record`.
 */
class EnsureSubPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $organization = TenancyContext::organization();
        $user = $request->user();

        $keys = collect($permissions)
            ->map(fn (string $permission): ?SubPermissionKey => SubPermissionKey::tryFrom($permission))
            ->filter()
            ->all();

        $allowed = $user !== null
            && $organization !== null
            && $keys !== []
            && collect($keys)->contains(fn (SubPermissionKey $key): bool => $user->hasSubPermission($organization, $key));

        if (! $allowed) {
            abort(403);
        }

        return $next($request);
    }
}
