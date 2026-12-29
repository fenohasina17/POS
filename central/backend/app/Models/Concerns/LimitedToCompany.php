<?php

namespace App\Models\Concerns;

use App\Support\CompanyAccess;
use Illuminate\Database\Eloquent\Builder;

/**
 * Applique la limite de société à toutes les requêtes du modèle : un nouvel
 * écran est protégé sans rien avoir à ajouter.
 */
trait LimitedToCompany
{
    protected static function bootLimitedToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $query) {
            $model = $query->getModel();
            $access = app(CompanyAccess::class);

            static::followsRestaurant()
                ? $access->filterByRestaurant($query, $model->qualifyColumn('restaurant_id'))
                : $access->filterByCompany($query, $model->qualifyColumn('company_id'));
        });
    }

    /** Vrai pour ce qui suit le point de vente quand il change de société. */
    protected static function followsRestaurant(): bool
    {
        return false;
    }
}
