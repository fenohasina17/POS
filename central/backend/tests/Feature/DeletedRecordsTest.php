<?php

namespace Tests\Feature;

use App\Models\Terminal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Ventes, sessions, paiements et mouvements supprimés sur la caisse : ils
 * quittent les rapports du Central mais restent en base.
 */
class DeletedRecordsTest extends TestCase
{
    use RefreshDatabase;

    private const DAY = '2026-12-20T09:00:00Z';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.central_api_key' => 'cle-test']);
        $this->travelTo('2026-12-20 12:00:00');

        foreach ([1 => 'Café', 2 => 'Thé'] as $id => $product) {
            $this->send('sales', [$this->sale($id)]);
            $this->send('order_lines', [['id' => $id * 10, 'sale_id' => $id, 'product_name' => $product, 'category_name' => 'Carte',
                'quantity' => 1, 'price' => $id * 1000, 'total' => $id * 1000, 'created_at' => self::DAY]]);
            $this->send('sale_payments', [['id' => $id * 10, 'sale_id' => $id, 'amount' => $id * 1000, 'created_at' => self::DAY]]);
        }
        $this->send('cash_register_sessions', [$this->cashSession()]);
        $this->send('cash_transactions', [['id' => 3, 'type' => 'sale', 'amount' => 1000, 'session_id' => 7, 'created_at' => self::DAY]]);
        Terminal::query()->update(['region' => 'Analamanga']);
    }

    private function sale(int $id, array $changes = []): array
    {
        return $changes + ['id' => $id, 'status' => 'completed', 'total_amount' => $id * 1000, 'final_amount' => $id * 1000,
            'seller_name' => "Vendeur{$id}", 'created_at' => self::DAY];
    }

    private function cashSession(): array
    {
        return ['id' => 7, 'is_closed' => true, 'has_discrepancy' => true, 'opened_at' => self::DAY, 'closed_at' => self::DAY];
    }

    private function send(string $resource, array $records, string $terminal = 'pos-111')
    {
        return $this->withToken('cle-test')->postJson('/api/sync/receive', [
            'terminal_id' => $terminal, 'restaurant_id' => '111', 'resource' => $resource, 'records' => $records, 'sent_at' => 'x',
        ]);
    }

    private function asAdmin(): self
    {
        return $this->actingAs(User::firstOrCreate(['email' => 'a@test.mg'], ['name' => 'A', 'password' => 'motdepasse', 'role' => 'admin']), 'sanctum');
    }

    /** Chiffre d'affaires, vérifié identique sur chaque écran et chaque export. */
    private function revenue(): float
    {
        $this->asAdmin();
        $days  = '?date_from=2026-12-01&date_to=2026-12-31';
        $board = $this->getJson("/api/dashboard{$days}&region=Analamanga")->assertOk()->json();
        $total = (float) $board['sales_today']['revenue'];
        $sum   = fn (array $rows, string $key) => (float) collect($rows)->sum($key);
        $csv   = fn (string $what, int $column) => (float) collect(explode("\n", $this->get("/api/export/{$what}{$days}")->assertOk()->content()))
            ->skip(1)->sum(fn ($line) => (float) explode(';', $line)[$column]);

        foreach ([
            'par point de vente' => $sum($board['by_restaurant'], 'revenue'),
            'par région'         => $sum($board['by_region'], 'revenue'),
            'par terminal'       => $sum($board['by_terminal'], 'revenue'),
            'par jour'           => $sum($board['sales_7_days'], 'revenue'),
            'par mois'           => $sum($board['monthly_sales'], 'revenue'),
            'global'             => (float) $board['global_metrics']['revenue'],
            'liste des ventes'   => $sum($this->getJson("/api/sales{$days}")->assertOk()->json('data'), 'final_amount'),
            'export des ventes'  => $csv('sales', 7),
            'export vendeurs'    => $csv('sellers', 3),
            'top produits'       => $sum($board['top_products'], 'total_revenue'),
            'rapport produits'   => $sum($this->getJson("/api/products/report{$days}")->assertOk()->json('top_products'), 'total_revenue'),
            'export produits'    => $csv('products', 4),
            'points de vente'    => (float) $this->getJson("/api/restaurants{$days}")->assertOk()->json('totals.ca'),
            'produits par point' => $sum($this->getJson("/api/restaurants{$days}")->json('restaurants.0.top_products'), 'ca'),
        ] as $screen => $value) {
            $this->assertSame($total, $value, $screen);
        }

        return $total;
    }

    /** @return string[] « table:numéro » de tout ce qui est marqué supprimé */
    private function marked(): array
    {
        return collect(['sales', 'order_lines', 'sale_payments', 'cash_register_sessions', 'cash_transactions'])
            ->flatMap(fn ($t) => DB::table("remote_{$t}")->whereNotNull('deleted_at')->orderBy('remote_id')->pluck('remote_id')->map(fn ($id) => "{$t}:{$id}"))->all();
    }

    #[Test]
    public function une_vente_supprimee_quitte_tous_les_rapports_avec_ses_lignes_et_ses_paiements()
    {
        $this->assertSame(3000.0, $this->revenue());

        $this->send('deleted_sales', [['id' => 1]])->assertOk()->assertJson(['inserted' => 1]);

        $this->assertSame(2000.0, $this->revenue());
        $this->assertSame(['sales:1', 'order_lines:10', 'sale_payments:10'], $this->marked());
        $this->assertDatabaseHas('remote_sales', ['remote_id' => 1, 'final_amount' => 1000]);
    }

    #[Test]
    public function une_session_supprimee_quitte_la_liste_sans_toucher_aux_ventes()
    {
        $this->assertCount(1, $this->asAdmin()->getJson('/api/sessions')->assertOk()->json('data'));

        $this->send('deleted_cash_register_sessions', [['id' => 7]])->assertOk();

        $this->assertCount(0, $this->asAdmin()->getJson('/api/sessions')->assertOk()->json('data'));
        $this->assertSame(3000.0, $this->revenue());
        $this->assertSame(['cash_register_sessions:7'], $this->marked());
    }

    #[Test]
    public function un_paiement_et_un_mouvement_supprimes_sont_marques()
    {
        // Mauvaise vente, mauvaise session : rien ne bouge
        $this->send('deleted_sale_payments', [['id' => 10, 'sale_id' => 2]])->assertOk();
        $this->send('deleted_cash_transactions', [['id' => 3, 'session_id' => 8]])->assertOk();
        $this->assertSame([], $this->marked());

        $this->send('deleted_sale_payments', [['id' => 10, 'sale_id' => 1]])->assertOk();
        $this->send('deleted_cash_transactions', [['id' => 3, 'session_id' => 7]])->assertOk();
        $this->assertSame(['sale_payments:10', 'cash_transactions:3'], $this->marked());
    }

    #[Test]
    public function un_renvoi_ou_un_envoi_en_retard_ne_change_rien()
    {
        $this->send('deleted_sales', [['id' => 1]])->assertOk();
        $before = DB::table('remote_sales')->where('remote_id', 1)->value('deleted_at');

        $this->travel(1)->hours();
        $this->send('deleted_sales', [['id' => 1]])->assertOk()->assertJson(['inserted' => 0, 'skipped' => 1]);
        $this->send('sales', [$this->sale(1)])->assertOk();
        $this->withToken('cle-test')->postJson('/api/sync/import-historical', [
            'terminal_id' => 'pos-111', 'restaurant_id' => '111', 'resources' => ['sales' => [$this->sale(1)]],
        ])->assertOk();

        $this->assertSame(2000.0, $this->revenue());
        $this->assertSame($before, DB::table('remote_sales')->where('remote_id', 1)->value('deleted_at'));
    }

    #[Test]
    public function une_caisse_reinstallee_qui_reprend_un_numero_supprime_reste_comptee()
    {
        $this->send('deleted_sales', [['id' => 1]])->assertOk();

        $later = '2026-12-21T08:00:00Z';
        $this->send('sales', [$this->sale(1, ['final_amount' => 500, 'created_at' => $later])])->assertOk();
        $this->send('order_lines', [['id' => 10, 'sale_id' => 1, 'product_name' => 'Jus', 'category_name' => 'Carte',
            'quantity' => 1, 'price' => 500, 'total' => 500, 'created_at' => $later]])->assertOk();

        $this->assertSame(2500.0, $this->revenue());
    }

    #[Test]
    public function une_autre_caisse_n_est_jamais_touchee()
    {
        $this->send('deleted_sales', [['id' => 1]], 'pos-222')->assertOk();

        $this->assertSame([], $this->marked());
    }

    public static function malformed(): array
    {
        return [
            ['deleted_sales', ['id' => 'x']],
            ['deleted_sales', ['sale_id' => 1]],
            ['deleted_cash_register_sessions', []],
            ['deleted_sale_payments', ['id' => 10]],
            ['deleted_cash_transactions', ['id' => 3]],
        ];
    }

    #[Test]
    #[DataProvider('malformed')]
    public function un_envoi_mal_forme_est_refuse(string $resource, array $record)
    {
        $this->send($resource, [$record])->assertStatus(422);
    }

    #[Test]
    public function seules_les_ventes_terminees_comptent_dans_les_produits()
    {
        $days = '?date_from=2026-12-01&date_to=2026-12-31';
        $products = fn () => [
            array_column($this->asAdmin()->getJson("/api/products/report{$days}")->assertOk()->json('top_products'), 'product_name'),
            array_column($this->getJson("/api/dashboard{$days}")->assertOk()->json('top_products'), 'product_name'),
            array_column($this->getJson("/api/restaurants{$days}")->assertOk()->json('restaurants.0.top_products'), 'product_name'),
            array_map(fn ($line) => explode(';', $line)[0], array_slice(explode("\n", $this->get("/api/export/products{$days}")->assertOk()->content()), 1)),
        ];

        foreach (['cancelled', 'pending'] as $status) {
            $this->send('sales', [$this->sale(1, ['status' => $status])])->assertOk();
            $this->assertSame(array_fill(0, 4, ['Thé']), $products());
        }
        // Le détail d'une vente annulée reste consultable
        $this->assertCount(1, $this->getJson('/api/sales/1/lines?terminal_id=pos-111')->assertOk()->json());

        $this->send('sales', [$this->sale(1)])->assertOk(); // encaissée
        $this->assertSame(array_fill(0, 4, ['Thé', 'Café']), $products());
    }
}
