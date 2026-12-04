<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\DocumentShare;
use App\Services\DocumentSharing;
use App\Support\TenancyContext;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class DocumentShareController extends Controller
{
    public function destroy(DocumentShare $share, DocumentSharing $sharing): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_unless($organization !== null && $share->organization_id === $organization->id, 404);

        $sharing->revoke($share);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Share link revoked.']);

        return back();
    }
}
