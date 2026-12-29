<?php

namespace App\Services;

use App\Models\Sale;
use App\Models\CashRegisterSession;
use App\Models\CashTransaction;
use App\Models\DeletedOrderLine;
use App\Models\DeletedRecord;
use App\Models\OrderLine;
use App\Models\SalePayment;
use App\Models\SyncLog;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Carbon;

class SyncService
{
    // Nombre maximum d'enregistrements envoyés par batch
    // Volontairement petit pour éviter les timeouts et passer dans n'importe quelle connexion
    private const BATCH_SIZE = 50;

    // Suppressions signalées au Central (voir SignalsDeletion)
    private const DELETIONS = [
        'deleted_sales', 'deleted_cash_register_sessions', 'deleted_cash_transactions', 'deleted_sale_payments',
    ];

    private string $centralUrl;
    private string $terminalId;
    private string $restaurantId;
    private string $apiKey;

    public function __construct()
    {
        $this->centralUrl   = rtrim(config('sync.central_url', ''), '/');
        $this->terminalId   = config('sync.terminal_id', 'unknown');
        $this->restaurantId = config('sync.restaurant_id', 'unknown');
        $this->apiKey       = config('sync.api_key', '');
    }

    /**
     * Point d'entrée principal — appelé par le job SyncToCentral.
     * Retourne le nombre total d'enregistrements envoyés.
     */
    public function sync(): int
    {
        if (empty($this->centralUrl)) {
            return 0;
        }

        $log = SyncLog::create([
            'status'       => 'pending',
            'records_sent' => 0,
            'started_at'   => now(),
        ]);

        $totalSent   = 0;
        $totalFailed = 0;

        try {
            $totalSent += $this->syncSales();
            $totalSent += $this->syncModel(CashRegisterSession::query(), 'cash_register_sessions');
            $totalSent += $this->syncModel(CashTransaction::query(), 'cash_transactions');
            $totalSent += $this->syncOrderLines();
            // Après les lignes. Un Central plus ancien refuse cette ressource :
            // elle reste en attente jusqu'à sa mise à jour.
            $totalSent += $this->syncModel(DeletedOrderLine::query(), 'deleted_order_lines');
            $totalSent += $this->syncModel($this->ofKeptSales(SalePayment::query()), 'sale_payments');
            foreach (self::DELETIONS as $resource) {
                $totalSent += $this->syncModel(DeletedRecord::where('resource', $resource), $resource);
            }

            $log->update([
                'status'       => 'success',
                'records_sent' => $totalSent,
                'finished_at'  => now(),
            ]);
        } catch (\Throwable $e) {
            $log->update([
                'status'        => 'failed',
                'records_sent'  => $totalSent,
                'error_message' => $e->getMessage(),
                'finished_at'   => now(),
            ]);

            Log::error('SyncService: erreur lors de la synchronisation', [
                'error' => $e->getMessage(),
            ]);
        }

        return $totalSent;
    }

    /**
     * Synchronise les ventes en dénormalisant seller_name et point_of_sale_name.
     */
    private function syncSales(): int
    {
        $sent = 0;

        $readAt = $this->readAt();

        $this->pending(Sale::with(['user:id,name', 'pointOfSale:id,name']))
            ->chunkById(self::BATCH_SIZE, function ($records) use (&$sent, $readAt) {
                $rows = $records->map(function ($sale) {
                    $arr = $sale->toArray();
                    $arr['seller_name']       = $sale->user?->name;
                    $arr['point_of_sale_name'] = $sale->pointOfSale?->name;
                    return $arr;
                })->all();

                $payload = [
                    'terminal_id'   => $this->terminalId,
                    'restaurant_id' => $this->restaurantId,
                    'resource'      => 'sales',
                    'records'       => $rows,
                    'sent_at'       => now()->toIso8601String(),
                ];

                $response = Http::withToken($this->apiKey)
                    ->timeout(30)
                    ->retry(3, 1000, throw: false)
                    ->post("{$this->centralUrl}/api/sync/receive", $payload);

                if ($response->successful()) {
                    $ids = $records->pluck('id')->all();
                    $this->markSynced(Sale::class, $ids, $readAt);
                    $sent += count($ids);
                } else {
                    Log::warning('SyncService: échec batch sales', [
                        'status' => $response->status(),
                        'body'   => $response->body(),
                    ]);
                    if ($response->status() >= 500 || $response->status() === 0) {
                        return false;
                    }
                }
            });

        return $sent;
    }

    /**
     * Synchronise les order_lines en enrichissant chaque ligne avec product_name et category_name.
     * Dénormalisation intentionnelle : le Central n'a pas accès au catalogue POS.
     */
    private function syncOrderLines(): int
    {
        $sent = 0;

        $readAt = $this->readAt();

        $this->pending($this->ofKeptSales(OrderLine::with(['product.category'])))
            ->chunkById(self::BATCH_SIZE, function ($records) use (&$sent, $readAt) {
                $rows = $records->map(function ($line) {
                    $arr = $line->toArray();
                    $arr['product_name']   = $line->product?->name;
                    $arr['category_name']  = $line->product?->category?->name;
                    return $arr;
                })->all();

                $payload = [
                    'terminal_id'   => $this->terminalId,
                    'restaurant_id' => $this->restaurantId,
                    'resource'      => 'order_lines',
                    'records'       => $rows,
                    'sent_at'       => now()->toIso8601String(),
                ];

                $response = Http::withToken($this->apiKey)
                    ->timeout(30)
                    ->retry(3, 1000, throw: false)
                    ->post("{$this->centralUrl}/api/sync/receive", $payload);

                if ($response->successful()) {
                    $ids = $records->pluck('id')->all();
                    $this->markSynced(OrderLine::class, $ids, $readAt);
                    $sent += count($ids);
                } else {
                    Log::warning('SyncService: échec batch order_lines', [
                        'status' => $response->status(),
                        'body'   => $response->body(),
                    ]);
                    if ($response->status() >= 500 || $response->status() === 0) {
                        return false;
                    }
                }
            });

        return $sent;
    }

    /**
     * Enregistrements à envoyer : jamais synchronisés, OU modifiés depuis leur
     * dernier envoi (clôture de session, total_sales mis à jour par une
     * vente, annulation de vente...). Sans la 2e condition, seule la
     * création atteignait le Central — une session y restait « en cours »
     * pour toujours.
     */
    private function pending($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('synced_at')
              ->orWhereColumn('updated_at', '>', 'synced_at');
        });
    }

    /**
     * Lignes et paiements d'une vente supprimée : ils ne partent plus, sinon ils
     * arriveraient au Central après l'annonce de sa suppression.
     */
    private function ofKeptSales($query)
    {
        return $query->whereHas('sale');
    }

    /**
     * Instant de lecture, pris AVANT la requête et reculé d'une seconde
     * (timestamps à la seconde) : un enregistrement modifié pendant l'envoi
     * garde updated_at > synced_at et repart au cycle suivant. Un renvoi en
     * trop est sans conséquence, le Central fait un upsert.
     */
    private function readAt(): \Illuminate\Support\Carbon
    {
        return now()->subSecond();
    }

    /**
     * toBase() : un update() Eloquent toucherait aussi updated_at, qui doit
     * rester l'heure de la dernière vraie modification.
     */
    private function markSynced(string $modelClass, array $ids, $readAt): void
    {
        $modelClass::whereIn('id', $ids)->toBase()->update(['synced_at' => $readAt]);
    }

    /**
     * Synchronise les enregistrements nouveaux ou modifiés d'un modèle donné.
     */
    private function syncModel($query, string $resource): int
    {
        $sent = 0;

        $readAt = $this->readAt();

        $this->pending($query)
            ->chunkById(self::BATCH_SIZE, function ($records) use ($resource, &$sent, $readAt) {
                $payload = [
                    'terminal_id'   => $this->terminalId,
                    'restaurant_id' => $this->restaurantId,
                    'resource'      => $resource,
                    'records'       => $records->map(fn ($r) => $r instanceof DeletedRecord ? $r->record : $r->toArray())->all(),
                    'sent_at'       => now()->toIso8601String(),
                ];

                $response = Http::withToken($this->apiKey)
                    ->timeout(30)
                    ->retry(3, 1000, throw: false)
                    ->post("{$this->centralUrl}/api/sync/receive", $payload);

                if ($response->successful()) {
                    // Marquer tous les enregistrements du batch comme synchronisés
                    $ids = $records->pluck('id')->all();
                    $this->markSynced(get_class($records->first()), $ids, $readAt);
                    $sent += count($ids);
                } else {
                    Log::warning("SyncService: échec batch {$resource}", [
                        'status' => $response->status(),
                        'body'   => $response->body(),
                    ]);
                    // Arrêter ce chunk si le serveur est indisponible (503, réseau)
                    if ($response->status() >= 500 || $response->status() === 0) {
                        return false; // stoppe le chunk() Laravel
                    }
                }
            });

        return $sent;
    }

    /**
     * Envoie un heartbeat au serveur central avec l'état du terminal.
     */
    public function sendHeartbeat(): void
    {
        if (empty($this->centralUrl)) {
            return;
        }

        $pendingCount = $this->countPending();

        Http::withToken($this->apiKey)
            ->timeout(5)
            ->post("{$this->centralUrl}/api/sync/heartbeat", [
                'terminal_id'    => $this->terminalId,
                'restaurant_id'  => $this->restaurantId,
                'app_version'    => config('app.version', '1.0.0'),
                'status'         => 'online',
                'pending_sync'   => $pendingCount,
                'last_sync_at'   => SyncLog::where('status', 'success')->latest('started_at')->value('started_at'),
                'sent_at'        => now()->toIso8601String(),
            ]);
    }

    /**
     * Compte le total des enregistrements en attente de synchronisation.
     */
    public function countPending(): int
    {
        return $this->pending(Sale::query())->count()
            + $this->pending(CashRegisterSession::query())->count()
            + $this->pending(CashTransaction::query())->count()
            + $this->pending($this->ofKeptSales(OrderLine::query()))->count()
            + $this->pending(DeletedOrderLine::query())->count()
            + $this->pending($this->ofKeptSales(SalePayment::query()))->count()
            + $this->pending(DeletedRecord::query())->count();
    }
}
