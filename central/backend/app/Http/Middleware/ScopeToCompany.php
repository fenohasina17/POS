<?php

namespace App\Http\Middleware;

use App\Support\CompanyAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Limite les données du dashboard aux sociétés autorisées pour l'utilisateur,
 * puis à celle choisie dans le sélecteur (?company_id=…, « none » = ventes
 * sans société).
 */
class ScopeToCompany
{
    public function __construct(private CompanyAccess $access)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $allowed = $request->user()->allowedCompanyIds();
        $wanted = $request->query('company_id');

        if ($wanted === null || $wanted === '') {
            $this->access->limitTo($allowed);
        } elseif ($wanted === CompanyAccess::NONE) {
            abort_if($allowed !== null, 403, 'Accès refusé pour cette société.');
            $this->access->limitTo(null, unassignedOnly: true);
        } else {
            abort_unless(is_string($wanted) && ctype_digit($wanted) && strlen($wanted) < 16, 422, 'Société invalide.');
            abort_if($allowed !== null && !in_array((int) $wanted, $allowed, true), 403, 'Accès refusé pour cette société.');
            $this->access->limitTo([(int) $wanted]);
        }

        try {
            return $next($request);
        } finally {
            $this->access->reset();
        }
    }
}
