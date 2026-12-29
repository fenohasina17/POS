<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Lignes supprimées sur la caisse : elles quittent les rapports du Central.
 */
class DeletedOrderLinesTest extends TestCase
{
    use RefreshDatabase;

    private const DAY = '2026-12-20T09:00:00Z';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.central_api_key' => 'cle-test']);
        $this->send('sales', [['id' => 1, 'status' => 'completed', 'total_amount' => 3000, 'final_amount' => 3000, 'created_at' => self::DAY]]);
    }

    private function send(string $resource, array $records, string $terminal = 'pos-111')
    {
        return $this->withToken('cle-test')->postJson('/api/sync/receive', [
            'terminal_id' => $terminal, 'restaurant_id' => '111', 'resource' => $resource, 'records' => $records, 'sent_at' => 'x',
        ]);
    }

    private function line(int $id, string $product, int $total): array
    {
        return ['id' => $id, 'sale_id' => 1, 'product_id' => 1, 'product_name' => $product, 'category_name' => 'Carte',
            'quantity' => 1, 'price' => $total, 'total' => $total, 'created_at' => self::DAY];
    }

    /** @return array<string, float> chiffre par produit, vu par chaque écran */
    private function reports(): array
    {
        $this->actingAs(User::firstOrCreate(['email' => 'a@test.mg'], ['name' => 'A', 'password' => 'motdepasse', 'role' => 'admin']), 'sanctum');
        $days = '?date_from=2026-12-01&date_to=2026-12-31';
        $sum = fn ($rows, $key) => collect($rows)->mapWithKeys(fn ($r) => [$r['product_name'] => (float) $r[$key]])->sortKeys()->all();

        $report = $sum($this->getJson("/api/products/report{$days}")->assertOk()->json('top_products'), 'total_revenue');
        $this->assertSame($report, $sum($this->getJson("/api/dashboard{$days}")->assertOk()->json('top_products'), 'total_revenue'));
        $this->assertSame($report, $sum($this->getJson('/api/sales/1/lines?terminal_id=pos-111')->assertOk()->json(), 'total'));
        $csv = $this->get("/api/export/products{$days}")->assertOk()->content();
        foreach (['Café', 'Thé'] as $product) {
            $this->assertSame(isset($report[$product]), str_contains($csv, $product));
        }

        return $report;
    }

    #[Test]
    public function une_ligne_supprimee_quitte_tous_les_rapports()
    {
        $this->send('order_lines', [$this->line(5, 'Café', 1000), $this->line(6, 'Thé', 2000)])->assertOk();
        $this->assertSame(['Café' => 1000.0, 'Thé' => 2000.0], $this->reports());

        $this->send('deleted_order_lines', [['id' => 5, 'sale_id' => 1]])->assertOk()->assertJson(['inserted' => 1]);

        $this->assertSame(['Thé' => 2000.0], $this->reports());
        // Gardée en base : une erreur reste réparable.
        $this->assertDatabaseHas('remote_order_lines', ['remote_id' => 5, 'total' => 1000]);
    }

    #[Test]
    public function un_renvoi_ne_change_rien_et_ne_fait_pas_revenir_la_ligne()
    {
        $this->send('order_lines', [$this->line(5, 'Café', 1000)])->assertOk();
        $this->send('deleted_order_lines', [['id' => 5, 'sale_id' => 1]])->assertOk();
        $at = DB::table('remote_order_lines')->value('deleted_at');

        $this->travel(1)->hours();
        $this->send('deleted_order_lines', [['id' => 5, 'sale_id' => 1]])->assertOk();
        // Ancien envoi arrivé en retard, puis fichier d'historique exporté avant la suppression
        $this->send('order_lines', [$this->line(5, 'Café', 1000)])->assertOk();
        $this->withToken('cle-test')->postJson('/api/sync/import-historical', [
            'terminal_id' => 'pos-111', 'restaurant_id' => '111', 'resources' => ['order_lines' => [$this->line(5, 'Café', 1000)]],
        ])->assertOk();

        $this->assertSame([], $this->reports());
        $this->assertSame($at, DB::table('remote_order_lines')->value('deleted_at'));
    }

    #[Test]
    public function seule_la_ligne_nommee_de_cette_caisse_et_de_cette_vente_est_retiree()
    {
        $this->send('order_lines', [$this->line(5, 'Café', 1000)])->assertOk();
        $this->send('order_lines', [$this->line(5, 'Café', 1000)], 'pos-222')->assertOk();

        $this->send('deleted_order_lines', [['id' => 5, 'sale_id' => 99], ['id' => 777, 'sale_id' => 1]])->assertOk();
        $this->assertSame(0, DB::table('remote_order_lines')->whereNotNull('deleted_at')->count());

        $this->send('deleted_order_lines', [['id' => 5, 'sale_id' => 1]])->assertOk();
        $this->assertSame(['pos-111'], DB::table('remote_order_lines')->whereNotNull('deleted_at')->pluck('terminal_id')->all());
    }

    #[Test]
    public function un_envoi_mal_forme_est_refuse()
    {
        $this->send('deleted_order_lines', [['id' => 5]])->assertStatus(422);
        $this->send('deleted_order_lines', [['id' => 'x', 'sale_id' => 1]])->assertStatus(422);
    }
}
