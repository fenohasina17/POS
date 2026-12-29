<?php

namespace Tests\Feature;

use App\Models\OrderLine;
use App\Models\PointOfSale;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Modifier une vente garde ses lignes, et signale au Central celles qui
 * disparaissent.
 */
class DeletedOrderLinesSyncTest extends TestCase
{
    use RefreshDatabase;

    private PointOfSale $pos;
    private Sale $sale;
    private Product $cafe;
    private Product $the;
    private User $admin;
    private int $centralStatus = 200;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'sync.central_url' => 'https://central.test', 'sync.api_key' => 'cle-test',
            'sync.terminal_id' => 'pos-111-1', 'sync.restaurant_id' => '111',
        ]);
        // Un Central plus ancien refuse la ressource inconnue (422).
        Http::fake(fn ($r) => Http::response([], $r['resource'] === 'deleted_order_lines' ? $this->centralStatus : 200));

        $this->pos  = PointOfSale::factory()->create();
        $this->cafe = Product::factory()->create();
        $this->the  = Product::factory()->create();
        $this->pos->products()->attach([$this->cafe->id, $this->the->id]);
        $this->sale = Sale::factory()->create(['point_of_sale_id' => $this->pos->id, 'status' => 'pending', 'service_type' => 'mixte']);

        Role::findOrCreate('admin', 'api');
        $this->admin = User::factory()->create(['point_of_sale_id' => $this->pos->id]);
        $this->admin->assignRole('admin');
        $this->admin->pointsOfSale()->attach($this->pos->id);
    }

    private function line(Product $product, string $service = 'sur_place', int $price = 1000): OrderLine
    {
        return OrderLine::create([
            'sale_id' => $this->sale->id, 'product_id' => $product->id, 'quantity' => 1, 'price' => $price, 'total' => $price, 'service_type' => $service,
        ]);
    }

    private function send(string $method, string $url, array $data = [])
    {
        return $this->withHeaders([
            'Authorization'   => 'Bearer ' . $this->admin->createToken('test')->plainTextToken,
            'X-Active-POS-ID' => (string) $this->pos->id,
        ])->json($method, $url, $data)->assertOk();
    }

    /** @param array<int, array> $lines */
    private function edit(array $lines, string $suffix = '/order-lines'): void
    {
        $this->send('PUT', "/api/sales/{$this->sale->id}{$suffix}", ['orderlines' => $lines]);
    }

    /** Lignes supprimées envoyées au Central, par cycle de synchronisation. */
    private function syncDeleted(): array
    {
        $before = Http::recorded()->count();
        $this->travel(1)->minutes();
        app(SyncService::class)->sync();

        return Http::recorded()->slice($before)
            ->filter(fn ($pair) => $pair[0]['resource'] === 'deleted_order_lines')
            ->flatMap(fn ($pair) => array_map(fn ($r) => [$r['id'], $r['sale_id']], $pair[0]['records']))->values()->all();
    }

    private function ids(): array
    {
        return $this->sale->orderLines()->orderBy('id')->pluck('id')->all();
    }

    #[Test]
    public function modifier_une_vente_garde_les_lignes_et_leur_mode()
    {
        $a = $this->line($this->cafe, 'a_emporter');
        $b = $this->line($this->the);

        foreach (['/order-lines', ''] as $suffix) {
            $this->edit([
                ['id' => $a->id, 'product_id' => $this->cafe->id, 'quantity' => 3, 'price' => 1000],
                ['id' => $b->id, 'product_id' => $this->the->id, 'quantity' => 1, 'price' => 1000],
            ], $suffix);

            $this->assertSame([$a->id, $b->id], $this->ids());
            $this->assertSame(['a_emporter', 3, 3000.0], [$a->fresh()->service_type, $a->fresh()->quantity, (float) $a->fresh()->total]);
            $this->assertEquals(4000, (float) $this->sale->fresh()->total_amount);
        }
        $this->assertSame([], $this->syncDeleted());
    }

    #[Test]
    public function la_ligne_retiree_est_bien_celle_choisie_meme_si_le_produit_y_est_deux_fois()
    {
        $surPlace = $this->line($this->cafe);
        $emporter = $this->line($this->cafe, 'a_emporter');

        $this->edit([['id' => $emporter->id, 'product_id' => $this->cafe->id, 'quantity' => 1, 'price' => 1000]]);

        $this->assertSame([$emporter->id], $this->ids());
        $this->assertSame('a_emporter', $this->sale->fresh()->service_type);
        $this->assertSame([[$surPlace->id, $this->sale->id]], $this->syncDeleted());
        // Envoyée une seule fois
        $this->assertSame([], $this->syncDeleted());
        $this->assertSame(0, app(SyncService::class)->countPending());
    }

    #[Test]
    public function sans_identifiant_les_lignes_sont_retrouvees_par_produit_et_prix()
    {
        $cher = $this->line($this->cafe, 'a_emporter', 1500);
        $base = $this->line($this->cafe);

        $this->edit([
            ['product_id' => $this->cafe->id, 'quantity' => 2, 'price' => 1000],
            ['product_id' => $this->the->id, 'quantity' => 1, 'price' => 700],
        ]);

        $this->assertSame([$base->id], array_values(array_diff($this->ids(), [$this->sale->orderLines()->max('id')])));
        $this->assertSame([[$cher->id, $this->sale->id]], $this->syncDeleted());
        $this->assertEquals(2700, (float) $this->sale->fresh()->total_amount);
    }

    #[Test]
    public function un_article_ajoute_prend_le_mode_de_la_commande()
    {
        $this->sale->update(['service_type' => 'a_emporter']);
        $a = $this->line($this->cafe, 'a_emporter');

        $this->edit([
            ['id' => $a->id, 'product_id' => $this->cafe->id, 'quantity' => 1, 'price' => 1000],
            ['product_id' => $this->the->id, 'quantity' => 1, 'price' => 1000],
        ]);

        $this->assertSame(['a_emporter', 'a_emporter'], $this->sale->orderLines()->pluck('service_type')->all());
        $this->assertSame('a_emporter', $this->sale->fresh()->service_type);
    }

    #[Test]
    public function l_identifiant_d_une_autre_vente_est_ignore()
    {
        $other = OrderLine::create(['sale_id' => Sale::factory()->create()->id, 'product_id' => $this->cafe->id, 'quantity' => 1, 'price' => 1000, 'total' => 1000]);

        $this->edit([['id' => $other->id, 'product_id' => $this->cafe->id, 'quantity' => 9, 'price' => 1000]]);

        $this->assertSame(1, $other->fresh()->quantity);
        $this->assertCount(1, $this->ids());
    }

    #[Test]
    public function un_article_retire_d_une_table_ou_supprime_seul_est_signale()
    {
        $a = $this->line($this->cafe);
        $b = $this->line($this->the);

        $this->send('POST', "/api/sales/{$this->sale->id}/remove-products", ['order_line_ids' => [$a->id]]);
        $this->send('DELETE', "/api/orderlines/{$b->id}");

        $this->assertSame([[$a->id, $this->sale->id], [$b->id, $this->sale->id]], $this->syncDeleted());
    }

    #[Test]
    public function un_refus_du_central_est_retente_plus_tard()
    {
        $a = $this->line($this->cafe);
        $a->delete();

        foreach ([422, 503] as $this->centralStatus) {
            $this->syncDeleted();
            $this->assertSame(1, app(SyncService::class)->countPending());
        }

        $this->centralStatus = 200;
        $this->assertSame([[$a->id, $this->sale->id]], $this->syncDeleted());
        $this->assertSame(0, app(SyncService::class)->countPending());
    }

    #[Test]
    public function supprimer_un_produit_du_catalogue_n_efface_pas_son_historique_au_central()
    {
        $this->line($this->cafe);

        $this->cafe->delete();

        $this->assertSame([], $this->ids()); // effacée ici par la base
        $this->assertSame([], $this->syncDeleted());
    }
}
