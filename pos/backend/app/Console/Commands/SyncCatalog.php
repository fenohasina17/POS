<?php

namespace App\Console\Commands;

use App\Events\BrandingUpdated;
use App\Events\ProductCatalogUpdated;
use App\Services\BrandingSyncService;
use App\Services\CatalogSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SyncCatalog extends Command
{
    protected $signature   = 'pos:sync-catalog';
    protected $description = 'Récupère le catalogue produits et l\'identité de la société depuis le serveur central';

    public function handle(CatalogSyncService $catalogSyncService, BrandingSyncService $brandingSyncService): int
    {
        if (empty(config('sync.central_url'))) {
            $this->warn('CENTRAL_SERVER_URL non configuré — sync catalogue désactivé.');
            return self::SUCCESS;
        }

        if ($brandingSyncService->pull()) {
            $this->line('  Nom, logo et couleurs de la société mis à jour.');
            try {
                event(new BrandingUpdated());
            } catch (\Throwable $e) {
                // Les écrans se mettront à jour au prochain chargement.
                Log::warning('SyncCatalog: écrans non prévenus du changement d\'identité', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->info('Synchronisation du catalogue en cours...');
        $result = $catalogSyncService->pull();

        $created = count($result['created']);
        $updated = count($result['updated']);
        $removed = count($result['removed']);
        $this->line("  Créés : {$created} — Modifiés : {$updated} — Retirés : {$removed}");

        if ($created > 0 || $updated > 0 || $removed > 0) {
            try {
                event(new ProductCatalogUpdated($result['created'], $result['updated'], $result['removed']));
            } catch (\Throwable $e) {
                // Le catalogue est déjà à jour en base à ce stade — un souci de
                // notification temps réel ne doit pas faire échouer la commande.
                Log::warning('SyncCatalog: échec de la notification temps réel', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->line($catalogSyncService->pushPrices()
            ? '  Prix envoyés au Central.'
            : '  Prix non envoyés (Central injoignable ou point de vente introuvable).');

        return self::SUCCESS;
    }
}
