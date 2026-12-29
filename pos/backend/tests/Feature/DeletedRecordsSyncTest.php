<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\CashTransaction;
use App\Models\OrderLine;
use App\Models\Payment;
use App\Models\PointOfSale;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\User;
use App\Services\CashTransactionService;
use App\Services\SaleService;
use App\Services\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Ventes, sessions, paiements et mouvements de caisse supprimés ici : le
 * Central doit en être prévenu.
 */
class DeletedRecordsSyncTest extends TestCase
{
    use RefreshDatabase;

    private PointOfSale $pos;
    private CashRegisterSession $session;
    private Sale $sale;
    private Payment $cash;
    private User $admin;
    /** @var array<string, int> réponse du Central par ressource, 200 par défaut */
    private array $centralStatus = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'sync.central_url' => 'https://central.test', 'sync.api_key' => 'cle-test',
            'sync.terminal_id' => 'pos-111-1', 'sync.restaurant_id' => '111',
        ]);
        Http::fake(fn ($r) => Http::response([], $this->centralStatus[$r['resource']] ?? 200));

        Role::findOrCreate('admin', 'api');
        foreach (['delete.sales', 'delete.cash_register_sessions', 'delete.sale_payments'] as $permission) {
            Permission::findOrCreate($permission, 'api')->assignRole('admin');
        }

        $this->pos   = PointOfSale::factory()->create();
        $this->admin = User::factory()->create(['point_of_sale_id' => $this->pos->id]);
        $this->admin->assignRole('admin');
        $this->admin->pointsOfSale()->attach($this->pos->id);

        $this->session = CashRegisterSession::factory()->create([
            'cash_register_id' => CashRegister::factory()->create(['point_of_sale_id' => $this->pos->id])->id, 'user_id' => $this->admin->id,
        ]);
        $this->cash = Payment::create(['name' => 'Espèce']);
        $this->sale = $this->newSale();
    }

    private function newSale(): Sale
    {
        $product = Product::factory()->create();

        return app(SaleService::class)->createSale([
            'user_id' => $this->admin->id, 'point_of_sale_id' => $this->pos->id, 'cash_register_session_id' => $this->session->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 1000]],
            'payments' => [['payment_id' => $this->cash->id, 'amount' => 1000]],
        ], $this->admin);
    }

    private function remove(string $url): void
    {
        $this->withHeaders([
            'Authorization'   => 'Bearer ' . $this->admin->createToken('test')->plainTextToken,
            'X-Active-POS-ID' => (string) $this->pos->id,
        ])->deleteJson($url)->assertSuccessful();
    }

    /** @return array<string, array> enregistrements envoyés pendant un cycle, par ressource */
    private function sync(): array
    {
        $before = Http::recorded()->count();
        $this->travel(1)->minutes();
        app(SyncService::class)->sync();

        return Http::recorded()->slice($before)->groupBy(fn ($pair) => $pair[0]['resource'])
            ->map(fn ($pairs) => $pairs->flatMap(fn ($pair) => $pair[0]['records'])->all())->all();
    }

    private function pending(): int
    {
        return app(SyncService::class)->countPending();
    }

    #[Test]
    public function une_vente_supprimee_est_signalee_une_seule_fois()
    {
        $this->sync();
        $this->remove("/api/sales/{$this->sale->id}");

        $this->assertSame(['deleted_sales' => [['id' => $this->sale->id]]], $this->sync());
        $this->assertSame([], $this->sync());
        $this->assertSame(0, $this->pending());
    }

    #[Test]
    public function une_vente_supprimee_avant_son_envoi_n_envoie_ni_ses_lignes_ni_ses_paiements()
    {
        $other = $this->newSale();
        $this->remove("/api/sales/{$this->sale->id}");

        $sent = $this->sync();

        $this->assertSame([$other->id], array_column($sent['sales'], 'id'));
        $this->assertSame([$other->id], array_column($sent['order_lines'], 'sale_id'));
        $this->assertSame([$other->id], array_column($sent['sale_payments'], 'sale_id'));
        $this->assertSame([['id' => $this->sale->id]], $sent['deleted_sales']);
        // La suppression ne touche pas la caisse : le mouvement d'espèces y reste.
        $this->assertCount(2, $sent['cash_transactions']);
        $this->assertSame(0, $this->pending());
    }

    #[Test]
    public function une_session_supprimee_est_signalee_sans_ses_ventes()
    {
        $this->sync();
        $this->remove("/api/cash-register-sessions/{$this->session->id}");

        $this->assertSame(['deleted_cash_register_sessions' => [['id' => $this->session->id]]], $this->sync());
        $this->assertSame(0, $this->pending());
    }

    #[Test]
    public function un_paiement_supprime_est_signale_et_la_vente_repart()
    {
        $payment = $this->sale->payments()->first();
        $this->sync();
        $this->remove("/api/sales/{$this->sale->id}/payments/{$payment->id}");

        $sent = $this->sync();

        $this->assertSame([['id' => $payment->id, 'sale_id' => $this->sale->id]], $sent['deleted_sale_payments']);
        $this->assertSame('pending', $sent['sales'][0]['status']);
        $this->assertSame(0, $this->pending());
    }

    #[Test]
    public function un_mouvement_de_caisse_supprime_est_signale()
    {
        $out = CashTransaction::create(['session_id' => $this->session->id, 'type' => 'out', 'amount' => 500]);
        $this->sync();
        app(CashTransactionService::class)->deleteTransaction($out);

        $this->assertSame([['id' => $out->id, 'session_id' => $this->session->id]], $this->sync()['deleted_cash_transactions']);
    }

    #[Test]
    public function reencaisser_une_vente_signale_l_ancien_mouvement_d_especes()
    {
        $old = CashTransaction::where('sale_id', $this->sale->id)->sole();
        $this->sync();
        $this->remove("/api/sales/{$this->sale->id}/payments/{$this->sale->payments()->value('id')}");
        app(SaleService::class)->validatePendingOrder($this->sale->fresh(), ['payments' => [['payment_id' => $this->cash->id, 'amount' => 1000]]]);

        $sent = $this->sync();

        $new = CashTransaction::where('sale_id', $this->sale->id)->sole();
        $this->assertSame([$new->id], array_column($sent['cash_transactions'], 'id'));
        $this->assertSame([['id' => $old->id, 'session_id' => $this->session->id]], $sent['deleted_cash_transactions']);
    }

    #[Test]
    public function un_central_plus_ancien_ou_injoignable_ne_perd_rien()
    {
        $this->newSale(); // la dernière vente reste, seule la première est supprimée
        $this->sync();
        $this->remove("/api/sales/{$this->sale->id}");

        foreach ([422, 503] as $status) {
            $this->centralStatus = ['deleted_sales' => $status];
            $other = $this->newSale();
            // Le reste passe pendant l'attente
            $this->assertSame([$other->id], array_column($this->sync()['sales'], 'id'));
            $this->assertSame(1, $this->pending());
        }

        $this->centralStatus = [];
        $this->assertSame(['deleted_sales' => [['id' => $this->sale->id]]], $this->sync());
        $this->assertSame(0, $this->pending());
    }

    #[Test]
    public function une_vente_supprimee_avant_la_mise_a_jour_n_est_pas_signalee_d_office()
    {
        $this->sync();
        $this->sale->deleteQuietly(); // comme l'ancienne version : aucune trace

        $this->assertSame([], $this->sync());
        $this->assertSame(0, $this->pending());
    }
}
