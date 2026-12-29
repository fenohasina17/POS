<?php

namespace Tests\Feature;

use App\Events\ProductCatalogUpdated;
use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Category;
use App\Models\OrderLine;
use App\Models\Payment;
use App\Models\PointOfSale;
use App\Models\Pricing;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\CatalogSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Catalogue de la société : produits retirés de la vente, puis remis.
 */
class CompanyCatalogSyncTest extends TestCase
{
    use RefreshDatabase;

    private PointOfSale $pos;
    private User $admin;
    private ?array $catalog = null;
    private array $sentPrices = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'sync.central_url'   => 'https://central.test',
            'sync.api_key'       => 'cle-test',
            'sync.terminal_id'   => 'pos-111-1',
            'sync.restaurant_id' => '111',
        ]);

        $this->pos = PointOfSale::factory()->create(['name' => '111']);
        Role::findOrCreate('admin', 'api');
        $this->admin = User::factory()->create(['point_of_sale_id' => $this->pos->id]);
        $this->admin->assignRole('admin');
        $this->admin->pointsOfSale()->attach($this->pos->id);

        Http::fake(function ($request) {
            if (str_contains($request->url(), '/api/sync/prices')) {
                $this->sentPrices = array_column($request['prices'], 'price', 'ref');

                return Http::response(['received' => 1]);
            }

            return Http::response(str_contains($request->url(), '/api/catalog') ? $this->catalog : ['version' => null, 'unchanged' => true]);
        });
    }

    /** @param array<string, float> $sold */
    private function pull(array $sold, ?array $removed = [], bool $editable = false): array
    {
        $this->catalog = [
            'categories' => ['Carte'],
            'products'   => array_map(fn ($ref, $price) => [
                'ref' => $ref, 'name' => "Produit {$ref}", 'category' => 'Carte', 'price' => $price, 'price_editable' => $editable,
            ], array_keys($sold), $sold),
        ] + ($removed === null ? [] : ['removed' => $removed]);

        return app(CatalogSyncService::class)->pull();
    }

    private function as(User $user): self
    {
        return $this->withHeaders([
            'Authorization'   => 'Bearer ' . $user->createToken('test')->plainTextToken,
            'X-Active-POS-ID' => (string) $this->pos->id,
        ]);
    }

    /** Références proposées par l'écran de vente. */
    private function onSale(): array
    {
        $data = $this->as($this->admin)->getJson('/api/categories?with_products=1&with_pricing=1')->assertOk()->json('data');

        return collect($data)->flatMap(fn ($c) => array_column($c['products'], 'ref'))->sort()->values()->all();
    }

    private function product(string $ref): Product
    {
        return Product::where('ref', $ref)->firstOrFail();
    }

    private function pricing(string $ref): Pricing
    {
        return Pricing::where('product_id', $this->product($ref)->id)->firstOrFail();
    }

    #[Test]
    public function la_caisse_annonce_son_point_de_vente()
    {
        $this->pull(['A' => 1000]);

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/api/catalog?restaurant_id=111'));
    }

    #[Test]
    public function un_produit_retire_quitte_la_vente_sans_toucher_aux_ventes_passees()
    {
        $this->pull(['A' => 1000, 'B' => 2000]);
        $this->assertSame(['A', 'B'], $this->onSale());
        $sale = Sale::factory()->create(['point_of_sale_id' => $this->pos->id, 'status' => 'completed']);
        $line = OrderLine::create(['sale_id' => $sale->id, 'product_id' => $this->product('B')->id, 'quantity' => 1, 'price' => 2000, 'total' => 2000]);

        $result = $this->pull(['A' => 1000], ['B', 'INCONNU']);

        $this->assertSame(['created' => [], 'updated' => [], 'removed' => ['B']], $result);
        $this->assertSame(['A'], $this->onSale());
        $this->assertDatabaseHas('order_lines', ['id' => $line->id, 'product_id' => $this->product('B')->id, 'total' => 2000]);
        // Annoncé une seule fois
        $this->assertSame([], $this->pull(['A' => 1000], ['B'])['removed']);
    }

    #[Test]
    public function une_reponse_incomplete_ou_un_central_plus_ancien_ne_retire_rien()
    {
        $this->pull(['A' => 1000, 'B' => 2000]);

        foreach ([null, []] as $removed) {
            $this->assertSame([], $this->pull([], $removed)['removed']);
        }
        // Contradiction : le produit vendu l'emporte.
        $this->assertSame([], $this->pull(['A' => 1000], ['A'])['removed']);
        $this->catalog = [];
        app(CatalogSyncService::class)->pull();

        $this->assertSame(['A', 'B'], $this->onSale());
    }

    #[Test]
    public function un_produit_cree_sur_la_caisse_n_est_pas_retire()
    {
        $local = Product::factory()->create(['ref' => 'LOCAL', 'category_id' => Category::factory()->create()->id]);
        $this->pos->products()->attach($local->id);
        Pricing::create(['product_id' => $local->id, 'point_of_sale_id' => $this->pos->id, 'price' => 500]);

        $this->pull(['A' => 1000], ['B']);

        $this->assertSame(['A', 'LOCAL'], $this->onSale());
    }

    #[Test]
    public function un_produit_qui_revient_retrouve_le_prix_du_gerant()
    {
        $this->pull(['A' => 1000, 'B' => 2000], [], true);
        $this->pricing('B')->update(['price' => 2200, 'is_local_override' => true]);

        $this->pull(['A' => 1000], ['B'], true);
        app(CatalogSyncService::class)->pushPrices();
        $this->assertSame(['A'], array_keys($this->sentPrices));

        $this->assertSame(['B'], $this->pull(['A' => 1000, 'B' => 2100], [], true)['created']);
        $this->assertSame(['A', 'B'], $this->onSale());
        $this->assertEquals([2200, 2100, true], [(float) $this->pricing('B')->price, (float) $this->pricing('B')->central_price, $this->pricing('B')->is_local_override]);
        app(CatalogSyncService::class)->pushPrices();
        $this->assertEquals(2200, $this->sentPrices['B']);
    }

    #[Test]
    public function un_produit_qui_revient_avec_un_prix_fixe_prend_celui_de_la_societe()
    {
        $this->pull(['B' => 2000]);
        $this->pull([], ['B']);
        $this->pull(['B' => 2300]);

        $this->assertEquals(2300, (float) $this->pricing('B')->price);
    }

    #[Test]
    public function une_commande_ouverte_avec_un_produit_retire_reste_encaissable()
    {
        $this->pull(['A' => 1000, 'B' => 2000]);
        $payment = Payment::factory()->create();
        $register = CashRegister::factory()->create(['point_of_sale_id' => $this->pos->id]);
        $session = CashRegisterSession::factory()->create(['cash_register_id' => $register->id, 'user_id' => $this->admin->id, 'is_closed' => false]);
        $sale = Sale::factory()->create([
            'point_of_sale_id' => $this->pos->id, 'user_id' => $this->admin->id, 'cash_register_session_id' => $session->id,
            'status' => 'pending', 'total_amount' => 2000, 'final_amount' => 2000, 'discount_percentage' => 0,
        ]);
        OrderLine::create(['sale_id' => $sale->id, 'product_id' => $this->product('B')->id, 'quantity' => 1, 'price' => 2000, 'total' => 2000]);

        $this->pull(['A' => 1000], ['B']);

        $this->as($this->admin)->postJson("/api/sales/{$sale->id}/validate", ['payment_id' => $payment->id, 'amount_received' => 2000])->assertOk();
        $this->assertSame('completed', $sale->fresh()->status);
        $this->assertEquals(2000, (float) $sale->fresh()->final_amount);
        // Mais il ne peut plus être ajouté à une commande.
        $open = Sale::factory()->create(['point_of_sale_id' => $this->pos->id, 'cash_register_session_id' => $session->id, 'status' => 'pending']);
        $this->as($this->admin)->postJson("/api/sales/{$open->id}/add-products", [
            'order_lines' => [['product_id' => $this->product('B')->id, 'quantity' => 1, 'price' => 2000]],
        ])->assertStatus(422);
    }

    #[Test]
    public function les_ecrans_ouverts_sont_prevenus_d_un_retrait()
    {
        $this->pull(['A' => 1000, 'B' => 2000]);
        Event::fake([ProductCatalogUpdated::class]);
        $this->catalog = ['categories' => ['Carte'], 'products' => [], 'removed' => ['B']];

        $this->artisan('pos:sync-catalog')->assertSuccessful();

        Event::assertDispatched(ProductCatalogUpdated::class, fn ($e) => $e->removed === ['B'] && $e->created === []);
    }
}
