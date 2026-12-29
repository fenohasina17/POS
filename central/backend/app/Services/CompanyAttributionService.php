<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanyPeriod;
use App\Models\CompanyRestaurant;
use Illuminate\Support\Facades\DB;

/**
 * Rattache les ventes reçues à la société du point de vente au moment où elles
 * ont été faites — pas à celui où elles arrivent : une caisse hors connexion
 * peut les envoyer après un changement de société.
 *
 * Le calcul ne dépend que des dates et de l'historique des rattachements : le
 * refaire donne toujours le même résultat.
 */
class CompanyAttributionService
{
    /** Tables à compléter quand leur vente ou leur session arrive après elles. */
    private const CHILDREN = [
        'remote_sales'                  => ['remote_order_lines' => 'sale_id_remote', 'remote_sale_payments' => 'sale_id_remote'],
        'remote_cash_register_sessions' => ['remote_cash_transactions' => 'session_id_remote'],
    ];

    /**
     * Points de vente d'une société : ceux qui manquent la quittent, les
     * nouveaux la rejoignent.
     *
     * @param string[] $restaurants
     * @param string[] $corrections points de vente dont le dernier rattachement
     *                              était une erreur : ses ventes suivent aussi
     */
    public function assign(Company $company, array $restaurants, array $corrections = []): void
    {
        DB::transaction(function () use ($company, $restaurants, $corrections) {
            $current = $company->restaurants()->pluck('restaurant_id')->map(fn ($id) => (string) $id)->all();
            $changed = [];

            foreach (array_diff($current, $restaurants) as $id) {
                $changed[] = $this->move($id, null, false);
            }
            foreach (array_diff($restaurants, $current) as $id) {
                $changed[] = $this->move($id, $company->id, in_array($id, $corrections, true));
            }

            $this->stampRestaurants($changed);
        });
    }

    private function move(string $restaurantId, ?int $companyId, bool $correction): string
    {
        $this->lock($restaurantId);

        $periods = CompanyPeriod::where('restaurant_id', $restaurantId);
        $last = (clone $periods)->orderByRaw('starts_at DESC NULLS LAST, id DESC')->first();

        if (!(clone $periods)->whereNotNull('company_id')->exists()) {
            // Premier rattachement : il couvre aussi toutes les ventes passées.
            $periods->delete();
            CompanyPeriod::create(['restaurant_id' => $restaurantId, 'company_id' => $companyId]);
        } elseif ($correction) {
            $last->update(['company_id' => $companyId]);
        } else {
            CompanyPeriod::create(['restaurant_id' => $restaurantId, 'company_id' => $companyId, 'starts_at' => now()]);
        }

        if ($companyId) {
            CompanyRestaurant::updateOrCreate(['restaurant_id' => $restaurantId], ['company_id' => $companyId]);
        } else {
            CompanyRestaurant::where('restaurant_id', $restaurantId)->delete();
        }

        return $restaurantId;
    }

    /**
     * Une vente reçue pendant un changement de rattachement attend sa fin :
     * sinon elle pourrait garder l'ancienne réponse. À appeler dans une
     * transaction.
     */
    public function lock(string $restaurantId): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["company:{$restaurantId}"]);
    }

    /** @param string[] $restaurantIds */
    public function stampRestaurants(array $restaurantIds): void
    {
        if (!$restaurantIds) {
            return;
        }
        foreach (array_keys($this->dates()) as $table) {
            $this->stamp($table, 'restaurant_id', $restaurantIds);
        }
    }

    /**
     * Enregistrements tout juste reçus d'une caisse, et ce qui en dépend.
     *
     * @param array<int|string> $remoteIds
     */
    public function stampReceived(string $table, string $terminalId, array $remoteIds): void
    {
        $this->stamp($table, 'remote_id', $remoteIds, $terminalId);
        foreach (self::CHILDREN[$table] ?? [] as $child => $parentKey) {
            $this->stamp($child, $parentKey, $remoteIds, $terminalId);
        }
    }

    private function stamp(string $table, string $column, array $values, ?string $terminalId = null): void
    {
        $company = "(SELECT p.company_id FROM company_periods p
            WHERE p.restaurant_id = {$table}.restaurant_id
              AND (p.starts_at IS NULL OR p.starts_at <= {$this->dates()[$table]})
            ORDER BY p.starts_at DESC NULLS LAST, p.id DESC LIMIT 1)";

        DB::table($table)
            ->whereIn($column, $values)
            ->when($terminalId !== null, fn ($q) => $q->where('terminal_id', $terminalId))
            ->whereRaw("company_id IS DISTINCT FROM {$company}")
            ->update(['company_id' => DB::raw($company)]);
    }

    /**
     * Date qui décide de la société. Lignes et paiements suivent leur vente,
     * mouvements et écarts de caisse leur session, pour que les rapports
     * restent cohérents entre eux.
     */
    private function dates(): array
    {
        $parent = fn (string $table, string $parentTable, string $key, string $date) =>
            "(SELECT o.{$date} FROM {$parentTable} o WHERE o.terminal_id = {$table}.terminal_id AND o.remote_id = {$key})";
        $now = "'" . now()->format('Y-m-d H:i:s') . "'::timestamp";

        return [
            'remote_sales'                  => 'COALESCE(remote_sales.remote_created_at, remote_sales.received_at)',
            'remote_cash_register_sessions' => 'COALESCE(remote_cash_register_sessions.remote_opened_at, remote_cash_register_sessions.received_at)',
            'remote_order_lines'            => 'COALESCE(' . $parent('remote_order_lines', 'remote_sales', 'remote_order_lines.sale_id_remote', 'remote_created_at') . ', remote_order_lines.remote_created_at, remote_order_lines.received_at)',
            'remote_sale_payments'          => 'COALESCE(' . $parent('remote_sale_payments', 'remote_sales', 'remote_sale_payments.sale_id_remote', 'remote_created_at') . ', remote_sale_payments.remote_created_at, remote_sale_payments.received_at)',
            'remote_cash_transactions'      => 'COALESCE(' . $parent('remote_cash_transactions', 'remote_cash_register_sessions', 'remote_cash_transactions.session_id_remote', 'remote_opened_at') . ', remote_cash_transactions.remote_created_at, remote_cash_transactions.received_at)',
            // Une alerte technique en cours concerne la société du moment.
            'alerts' => "CASE
                WHEN alerts.type = 'cash_discrepancy' THEN COALESCE(" . $parent('alerts', 'remote_cash_register_sessions', "(alerts.context->>'session_id')::bigint", 'remote_opened_at') . ", alerts.created_at)
                WHEN alerts.resolved_at IS NULL THEN {$now}
                ELSE alerts.created_at END",
        ];
    }
}
