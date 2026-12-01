<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\BrowseListingsRequest;
use App\Http\Resources\ListingResource;
use App\Models\Unit;
use Illuminate\Http\JsonResponse;

/**
 * Versioned partner listings: the same public scope, filters, and shape
 * as the anonymous endpoint, plus CDN-friendly cache headers. The route
 * requires a scoped partner key (`listings:read`); anonymous traffic
 * stays on the grandfathered unversioned endpoint with a tighter throttle.
 */
class ListingController extends Controller
{
    public function index(BrowseListingsRequest $request): JsonResponse
    {
        $units = Unit::query()
            ->browse($request->validated())
            ->paginate(12);

        return ListingResource::collection($units)
            ->response()
            ->header('Cache-Control', 'public, max-age=60, s-maxage=300')
            ->header('X-Api-Version', 'v1');
    }
}
