<?php

namespace Tests\Feature;

use App\Http\Middleware\RequireAdmin;
use App\Http\Middleware\ScopeToCompany;
use App\Models\Alert;
use App\Models\Company;
use App\Models\PointOfSalePrice;
use App\Models\Product;
use App\Models\RemoteSale;
use App\Models\Terminal;
use App\Models\User;
use App\Services\CompanyAttributionService;
use App\Support\CompanyAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Ventes rattachées à la société du moment, et accès limité par société.
 */
class CompanySalesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.central_api_key' => 'cle-test']);
        Carbon::setTestNow('2026-12-20 12:00:00');
    }

    // ── Outils ──────────────────────────────────────────────────────────────

    private function company(string $name): Company
    {
        return Company::create(['name' => $name, 'primary_color' => '#14783c', 'logo' => 'x', 'ticket_logo' => 'x']);
    }

    private function assign(Company $company, array $restaurants, array $corrections = []): void
    {
        app(CompanyAttributionService::class)->assign($company, $restaurants, $corrections);
    }

    private function user(string $role, ?array $companies = null): User
    {
        $user = User::create([
            'name' => $role, 'email' => uniqid() . '@test.mg', 'password' => 'motdepasse', 'role' => $role,
            'company_restricted' => $companies !== null,
        ]);
        $user->companies()->sync(array_map(fn ($c) => $c->id, $companies ?? []));

        return $user;
    }

    private function send(string $resource, array $records, string $restaurant = '111', ?string $terminal = null)
    {
        return $this->withToken('cle-test')->postJson('/api/sync/receive', [
            'terminal_id' => $terminal ?? "pos-{$restaurant}", 'restaurant_id' => $restaurant,
            'resource' => $resource, 'records' => $records, 'sent_at' => now()->toIso8601String(),
        ])->assertOk();
    }

    private function sale(int $id, string $at, float $amount = 1000, array $more = []): array
    {
        return $more + [
            'id' => $id, 'status' => 'completed', 'total_amount' => $amount, 'final_amount' => $amount,
            'seller_name' => 'Vendeur', 'point_of_sale_name' => 'PDV', 'created_at' => $at,
        ];
    }

    private function companyOf(string $table, int $remoteId, string $terminal = 'pos-111'): ?int
    {
        return DB::table($table)->where('terminal_id', $terminal)->where('remote_id', $remoteId)->value('company_id');
    }

    private function revenue(User $user, array $query = []): float
    {
        return (float) $this->actingAs($user, 'sanctum')
            ->getJson('/api/dashboard?' . http_build_query($query + ['date_from' => '2026-12-01', 'date_to' => '2026-12-31']))
            ->assertOk()->json('sales_today.revenue');
    }

    // ── Rattachement des ventes ─────────────────────────────────────────────

    #[Test]
    public function le_premier_rattachement_couvre_les_ventes_passees()
    {
        $this->send('sales', [$this->sale(1, '2026-10-01T08:00:00Z')]);
        $this->send('sales', [$this->sale(1, '2026-10-01T08:00:00Z')], '108');
        $this->assertNull($this->companyOf('remote_sales', 1));

        $a = $this->company('A');
        $this->assign($a, ['111']);

        $this->assertSame($a->id, $this->companyOf('remote_sales', 1));
        $this->assertNull($this->companyOf('remote_sales', 1, 'pos-108'));
    }

    #[Test]
    public function une_vente_garde_la_societe_du_moment_meme_recue_apres_le_changement()
    {
        [$a, $b] = [$this->company('A'), $this->company('B')];
        $this->assign($a, ['111']);
        $this->send('sales', [$this->sale(1, '2026-12-19T08:00:00Z')]);
        $this->assign($b, ['111']); // le 20 à 12:00

        Carbon::setTestNow('2026-12-21 09:00:00');
        // Caisse restée hors connexion : une vente d'avant, une d'après.
        $this->send('sales', [$this->sale(2, '2026-12-20T11:59:59Z'), $this->sale(3, '2026-12-20T12:00:01Z')]);
        // La première est renvoyée, annulée entre-temps.
        $this->send('sales', [$this->sale(1, '2026-12-19T08:00:00Z', 1000, ['status' => 'cancelled'])]);

        $this->assertSame([$a->id, $a->id, $b->id], array_map(fn ($id) => $this->companyOf('remote_sales', $id), [1, 2, 3]));
        $this->assertSame('cancelled', RemoteSale::where('remote_id', 1)->value('status'));
    }

    #[Test]
    public function lignes_et_paiements_suivent_leur_vente_quel_que_soit_l_ordre_d_arrivee()
    {
        [$a, $b] = [$this->company('A'), $this->company('B')];
        $this->assign($a, ['111']);
        $this->assign($b, ['111']);

        // Vente ouverte avant le changement, lignes et paiement ajoutés après.
        $after = '2026-12-20T12:30:00Z';
        $this->send('order_lines', [['id' => 1, 'sale_id' => 9, 'product_name' => 'Pizza', 'quantity' => 1, 'total' => 10, 'created_at' => $after]]);
        $this->assertSame($b->id, $this->companyOf('remote_order_lines', 1));
        $this->send('sales', [$this->sale(9, '2026-12-20T11:50:00Z')]);
        $this->send('sale_payments', [['id' => 1, 'sale_id' => 9, 'amount' => 10, 'created_at' => $after]]);

        $this->assertSame($a->id, $this->companyOf('remote_order_lines', 1));
        $this->assertSame($a->id, $this->companyOf('remote_sale_payments', 1));

        $this->send('cash_transactions', [['id' => 1, 'type' => 'in', 'amount' => 5, 'session_id' => 4, 'created_at' => $after]]);
        $this->send('cash_register_sessions', [['id' => 4, 'opened_at' => '2026-12-20T07:00:00Z']]);
        $this->assertSame($a->id, $this->companyOf('remote_cash_register_sessions', 4));
        $this->assertSame($a->id, $this->companyOf('remote_cash_transactions', 1));
    }

    #[Test]
    public function l_import_d_historique_est_rattache_aussi()
    {
        [$a, $b] = [$this->company('A'), $this->company('B')];
        $this->assign($a, ['111']);
        $this->assign($b, ['111']);

        $this->withToken('cle-test')->postJson('/api/sync/import-historical', [
            'terminal_id' => 'pos-111', 'restaurant_id' => '111',
            'resources' => ['sales' => [$this->sale(1, '2026-11-01 08:00:00'), $this->sale(2, '2026-12-25 08:00:00')]],
        ])->assertOk()->assertJsonPath('inserted', 2);

        $this->assertSame([$a->id, $b->id], [$this->companyOf('remote_sales', 1), $this->companyOf('remote_sales', 2)]);
    }

    #[Test]
    public function un_rattachement_fait_par_erreur_peut_etre_corrige()
    {
        [$a, $b, $c] = [$this->company('A'), $this->company('B'), $this->company('C')];
        $this->assign($a, ['111']);
        $this->send('sales', [$this->sale(1, '2026-12-19T08:00:00Z')]);
        $this->assign($b, ['111']);
        Carbon::setTestNow('2026-12-22 09:00:00');
        $this->send('sales', [$this->sale(2, '2026-12-21T08:00:00Z')]);

        // B était une erreur : c'était C. Les ventes de A ne bougent pas.
        $this->assign($c, ['111'], ['111']);

        $this->assertSame([$a->id, $c->id], [$this->companyOf('remote_sales', 1), $this->companyOf('remote_sales', 2)]);
    }

    #[Test]
    public function un_point_de_vente_detache_laisse_ses_ventes_a_la_societe()
    {
        $a = $this->company('A');
        $this->assign($a, ['111']);
        $this->send('sales', [$this->sale(1, '2026-12-19T08:00:00Z')]);
        $this->assign($a, []);
        $this->send('sales', [$this->sale(2, '2026-12-21T08:00:00Z')]);

        $this->assertSame([$a->id, null], [$this->companyOf('remote_sales', 1), $this->companyOf('remote_sales', 2)]);
    }

    #[Test]
    public function une_societe_avec_des_ventes_est_archivee_puis_peut_revenir()
    {
        $admin = $this->user('admin');
        [$a, $empty] = [$this->company('A'), $this->company('Vide')];
        $this->assign($a, ['111']);
        $this->send('sales', [$this->sale(1, '2026-12-19T08:00:00Z', 700)]);

        $this->actingAs($admin, 'sanctum');
        $this->deleteJson("/api/companies/{$empty->id}")->assertOk()->assertJsonPath('archived', false);
        $this->deleteJson("/api/companies/{$a->id}")->assertOk()->assertJsonPath('archived', true);

        $this->assertSame(['A'], Company::pluck('name')->all());
        $this->getJson('/api/companies')->assertJsonPath('companies.0.archived', true)->assertJsonPath('companies.0.restaurants', []);
        $this->assertSame(700.0, $this->revenue($admin, ['company_id' => $a->id]));
        $this->putJson("/api/companies/{$a->id}", ['name' => 'A', 'primary_color' => '#14783c'])->assertUnprocessable();

        $this->postJson("/api/companies/{$a->id}/restore")->assertOk()->assertJsonPath('archived', false);
        $this->putJson("/api/companies/{$a->id}", ['name' => 'A2', 'primary_color' => '#14783c'])->assertOk();
    }

    #[Test]
    public function la_somme_des_societes_egale_le_total()
    {
        $admin = $this->user('admin');
        [$a, $b] = [$this->company('A'), $this->company('B')];
        $this->send('sales', [$this->sale(1, '2026-12-10T08:00:00Z', 100)], '111');
        $this->send('sales', [$this->sale(1, '2026-12-10T08:00:00Z', 20)], '108');
        $this->send('sales', [$this->sale(1, '2026-12-10T08:00:00Z', 3)], '105');
        $before = $this->revenue($admin);

        $this->assign($a, ['111']);
        $this->assign($b, ['108']);

        $this->assertSame(123.0, $before);
        $this->assertSame($before, $this->revenue($admin));
        $this->assertSame([100.0, 20.0, 3.0], [
            $this->revenue($admin, ['company_id' => $a->id]),
            $this->revenue($admin, ['company_id' => $b->id]),
            $this->revenue($admin, ['company_id' => 'none']),
        ]);
    }

    // ── Accès ───────────────────────────────────────────────────────────────

    /**
     * Deux sociétés avec les mêmes sortes de données ; tout ce qui vient de B
     * porte la marque « SECRET » ou le montant 98765.
     */
    private function twoCompanies(): array
    {
        [$a, $b] = [$this->company('Societe-A'), $this->company('SECRET-B')];
        // 111 appartient à A, SECRET-1 à B. 222 est passé de B à A : ses
        // anciennes ventes et son ancien écart de caisse restent à B.
        $this->assign($b, ['SECRET-1', '222']);
        $rows = function (string $restaurant, string $tag, float $amount, string $at) {
            $this->send('sales', [$this->sale(1, $at, $amount, ['seller_name' => "{$tag}-vendeur", 'point_of_sale_name' => "{$tag}-pdv"])], $restaurant);
            $this->send('order_lines', [['id' => 1, 'sale_id' => 1, 'product_name' => "{$tag}-produit", 'category_name' => "{$tag}-cat", 'quantity' => 1, 'price' => $amount, 'total' => $amount, 'created_at' => $at]], $restaurant);
            $this->send('cash_register_sessions', [['id' => 1, 'starting_amount' => $amount, 'total_sales' => $amount, 'has_discrepancy' => true, 'is_closed' => true, 'actual_cash_amount' => $amount, 'expected_cash_amount' => 0, 'opened_at' => $at, 'closed_at' => $at]], $restaurant);
        };
        $rows('SECRET-1', 'SECRET', 98765, '2026-12-20T09:00:00Z');
        $rows('222', 'SECRET', 98765, '2026-12-20T09:00:00Z');
        $rows('111', 'visible', 500, '2026-12-20T09:00:00Z');
        Terminal::where('restaurant_id', 'SECRET-1')->update(['region' => 'SECRET-region']);
        Terminal::where('restaurant_id', '111')->update(['region' => 'Nord']);
        Product::create(['ref' => 'P1', 'name' => 'Pizza', 'price' => 10, 'category_id' => DB::table('categories')->insertGetId(['name' => 'Pizzas'])]);
        foreach (['SECRET-1' => 98765, '111' => 500] as $restaurant => $price) {
            PointOfSalePrice::create(['restaurant_id' => $restaurant, 'terminal_id' => "pos-{$restaurant}", 'product_ref' => 'P1', 'price' => $price, 'is_local_override' => false, 'reported_at' => now()]);
        }
        $this->artisan('alerts:check');
        $this->assign($a, ['111', '222']);

        return [$a, $b];
    }

    #[Test]
    public function un_lecteur_limite_ne_recoit_rien_des_autres_societes()
    {
        [$a] = $this->twoCompanies();
        $params = ['terminal' => 'pos-SECRET-1', 'id' => 1];
        $dates = 'date_from=2026-12-01&date_to=2026-12-31';
        $viewer = $this->user('viewer', [$a]);
        $free = $this->user('viewer');
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            if (!in_array('GET', $route->methods(), true) || !in_array(ScopeToCompany::class, $route->gatherMiddleware(), true)) {
                continue;
            }
            $path = '/' . preg_replace_callback('/\{(\w+)\}/', fn ($m) => $params[$m[1]], $route->uri());

            foreach (['', '&restaurant_id=222', '&terminal_id=pos-222', '&terminal_id=pos-SECRET-1', '&region=SECRET-region'] as $filter) {
                $response = $this->actingAs($viewer, 'sanctum')->getJson("{$path}?{$dates}{$filter}");
                // La réponse reprend le filtre demandé : seul le reste compte.
                $body = str_replace(['"region":"SECRET-region"', '"terminal_id":"pos-SECRET-1"},"totals"'], ['', '"totals"'], $response->getContent());
                $body = preg_replace('/"filters":\{[^}]*\}/', '', $body);
                $this->assertStringNotContainsString('SECRET', $body, "{$path} {$filter}");
                $this->assertStringNotContainsString('98765', $body, "{$path} {$filter}");
                $this->assertStringNotContainsString('98 765', $body, "{$path} {$filter}");
            }
            $checked++;

            // Le contrôle n'a de sens que si un compte complet, lui, voit B.
            if (!in_array($path, ['/api/alerts/counts'], true)) {
                $this->assertMatchesRegularExpression('/SECRET|98765/', $this->actingAs($free, 'sanctum')->getJson("{$path}?{$dates}")->getContent(), $path);
            }
        }

        $this->assertSame(16, $checked);
        $this->assertSame(500.0, $this->revenue($viewer));
        $this->actingAs($viewer, 'sanctum')->getJson('/api/terminals/pos-SECRET-1')->assertNotFound();
        $this->assertStringContainsString('visible-vendeur', $this->get('/api/export/sales?' . $dates)->getContent());
    }

    #[Test]
    public function toute_route_du_dashboard_est_limitee_ou_reservee_a_l_admin()
    {
        foreach (Route::getRoutes() as $route) {
            $middleware = $route->gatherMiddleware();
            if (!in_array('auth:sanctum', $middleware, true) || preg_match('#^api/(auth/|broadcasting/auth)#', $route->uri())) {
                continue;
            }
            $this->assertNotEmpty(array_intersect([ScopeToCompany::class, RequireAdmin::class], $middleware), $route->uri());
        }
    }

    #[Test]
    public function un_lecteur_limite_ne_choisit_pas_une_autre_societe()
    {
        [$a, $b] = $this->twoCompanies();
        $this->actingAs($this->user('viewer', [$a]), 'sanctum');

        foreach ([$b->id, 'none', 999] as $id) {
            $this->getJson("/api/dashboard?company_id={$id}")->assertForbidden();
        }
        $this->getJson('/api/dashboard?company_id=x')->assertUnprocessable();
        $this->getJson("/api/dashboard?company_id={$a->id}")->assertOk();
        $this->getJson('/api/company-options')->assertExactJson([
            'restricted' => true, 'companies' => [['id' => $a->id, 'name' => 'Societe-A', 'archived' => false]],
        ]);
    }

    #[Test]
    public function un_lecteur_limite_a_aucune_societe_ne_voit_rien()
    {
        $this->twoCompanies();
        $this->send('sales', [$this->sale(1, '2026-12-20T09:00:00Z')], '333');
        $nobody = $this->user('viewer', []);

        $this->assertSame(0.0, $this->revenue($nobody));
        $this->getJson('/api/terminals')->assertExactJson([]);
        $this->getJson('/api/alerts')->assertExactJson([]);
    }

    #[Test]
    public function les_alertes_d_une_autre_societe_ne_peuvent_pas_etre_resolues()
    {
        [$a, $b] = $this->twoCompanies();
        $foreign = Alert::where('company_id', $b->id)->firstOrFail();
        $own = Alert::where('company_id', $a->id)->firstOrFail();
        $this->actingAs($this->user('viewer', [$a]), 'sanctum');

        $this->postJson("/api/alerts/{$foreign->id}/resolve")->assertNotFound();
        $this->postJson("/api/alerts/{$own->id}/resolve")->assertOk();
        $this->assertNull(Alert::find($foreign->id)->resolved_at);
        $this->assertNotNull(Alert::find($own->id)->resolved_at);
    }

    #[Test]
    public function seul_un_admin_gere_les_terminaux()
    {
        Terminal::create(['terminal_id' => 'pos-1', 'restaurant_id' => '111', 'status' => 'online']);
        $this->actingAs($this->user('viewer'), 'sanctum');
        $this->postJson('/api/terminals', ['terminal_id' => 'x', 'restaurant_id' => 'y'])->assertForbidden();
        $this->postJson('/api/terminals/pos-1/rotate-key')->assertForbidden();
        $this->deleteJson('/api/terminals/pos-1')->assertForbidden();

        $this->actingAs($this->user('admin'), 'sanctum');
        $this->deleteJson('/api/terminals/pos-1')->assertOk();
    }

    #[Test]
    public function l_admin_regle_les_societes_d_un_lecteur()
    {
        $a = $this->company('A');
        $this->actingAs($this->user('admin'), 'sanctum');
        $base = ['name' => 'L', 'email' => 'l@test.mg', 'password' => 'motdepasse', 'role' => 'viewer'];

        $id = $this->postJson('/api/users', $base)->assertCreated()->assertJsonPath('company_restricted', false)->json('id');
        $this->assertNull(User::find($id)->allowedCompanyIds());

        $this->putJson("/api/users/{$id}", ['company_restricted' => true, 'company_ids' => [$a->id]])
            ->assertOk()->assertJsonPath('company_ids', [$a->id]);
        $this->assertSame([$a->id], User::find($id)->allowedCompanyIds());

        $this->putJson("/api/users/{$id}", ['name' => 'Autre'])->assertOk()->assertJsonPath('company_ids', [$a->id]);
        $this->putJson("/api/users/{$id}", ['company_ids' => [999]])->assertUnprocessable();
        $this->putJson("/api/users/{$id}", ['role' => 'admin'])->assertOk();
        $this->assertNull(User::find($id)->allowedCompanyIds());
    }

    #[Test]
    public function la_synchro_des_caisses_n_est_jamais_limitee()
    {
        [$a] = $this->twoCompanies();
        $this->revenue($this->user('viewer', [$a]));

        $this->assertFalse(app(CompanyAccess::class)->isLimited());
        $this->assertSame(3, RemoteSale::count());
    }

    #[Test]
    public function les_canaux_temps_reel_suivent_les_droits()
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb' => [
            'driver' => 'reverb', 'key' => 'k', 'secret' => 's', 'app_id' => '1', 'options' => ['host' => 'x', 'port' => 1, 'scheme' => 'http'],
        ]]);
        require base_path('routes/channels.php');
        [$a, $b] = [$this->company('A'), $this->company('B')];
        $join = fn (string $channel) => $this->postJson('/api/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => "private-{$channel}"]);

        $join('central-dashboard')->assertUnauthorized();

        $this->actingAs($this->user('viewer', [$a]), 'sanctum');
        $join('central-dashboard')->assertForbidden();
        $join("company.{$b->id}")->assertForbidden();
        $join("company.{$a->id}")->assertOk();

        $this->actingAs($this->user('viewer'), 'sanctum');
        $join('central-dashboard')->assertOk();
    }
}
