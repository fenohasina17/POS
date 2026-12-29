<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Sociétés visibles pendant la requête en cours. Rempli par le middleware
 * ScopeToCompany pour le dashboard ; laissé ouvert pour la synchronisation des
 * caisses et les tâches planifiées.
 */
class CompanyAccess
{
    public const NONE = 'none';

    /** @var int[]|null null = aucune limite */
    private ?array $ids = null;
    private bool $unassignedOnly = false;

    /** @param int[]|null $ids */
    public function limitTo(?array $ids, bool $unassignedOnly = false): void
    {
        $this->ids = $ids;
        $this->unassignedOnly = $unassignedOnly;
    }

    public function reset(): void
    {
        $this->limitTo(null);
    }

    public function isLimited(): bool
    {
        return $this->ids !== null || $this->unassignedOnly;
    }

    /** @return int[] sociétés visibles, quand la requête est limitée */
    public function companyIds(): array
    {
        return $this->ids ?? [];
    }

    /** Donnée marquée de sa société (ventes, sessions, alertes…). */
    public function filterByCompany($query, string $column): void
    {
        if ($this->unassignedOnly) {
            $query->whereNull($column);
        } elseif ($this->ids !== null) {
            $query->whereIn($column, $this->ids);
        }
    }

    /** Donnée qui suit le rattachement du moment (terminaux, prix). */
    public function filterByRestaurant($query, string $column): void
    {
        if ($this->unassignedOnly) {
            $query->whereNotIn($column, DB::table('company_restaurants')->select('restaurant_id'));
        } elseif ($this->ids !== null) {
            $query->whereIn($column, DB::table('company_restaurants')->select('restaurant_id')->whereIn('company_id', $this->ids));
        }
    }
}
