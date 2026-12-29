<?php

namespace App\Http\Controllers;

use App\Models\Branding;
use Illuminate\Http\JsonResponse;

class BrandingController extends Controller
{
    /**
     * GET /api/branding — public : l'écran de connexion en a besoin.
     * { "branding": null } = identité d'origine de l'application.
     */
    public function show(): JsonResponse
    {
        return response()->json([
            'branding' => Branding::first(['version', 'name', 'palette', 'logo', 'ticket_logo']),
        ]);
    }
}
