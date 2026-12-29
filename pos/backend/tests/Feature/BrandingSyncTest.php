<?php

namespace Tests\Feature;

use App\Events\BrandingUpdated;
use App\Models\Branding;
use App\Services\BrandingSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Nom, logo et couleurs de la société reçus du Central.
 */
class BrandingSyncTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private mixed $central = null;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'sync.central_url'   => 'https://central.test',
            'sync.api_key'       => 'cle-test',
            'sync.restaurant_id' => '111',
        ]);
        Http::fake([
            'central.test/api/branding*' => fn () => value($this->central),
            'central.test/api/*'         => fn () => Http::response(['categories' => [], 'products' => []]),
        ]);
    }

    private function company(array $overrides = [], string $version = 'v1'): array
    {
        $shades = ['50', '100', '200', '300', '400', '500', '600', '700', '800', '900', '950'];

        return ['version' => $version, 'company' => $overrides + [
            'name' => 'Burger du Port', 'palette' => array_fill_keys($shades, '20 120 60'),
            'logo' => self::PNG, 'ticket_logo' => self::PNG,
        ]];
    }

    private function pull(mixed $body, int $status = 200): bool
    {
        $this->central = Http::response($body, $status);

        return app(BrandingSyncService::class)->pull();
    }

    #[Test]
    public function sans_societe_la_caisse_garde_son_identite_d_origine()
    {
        $this->assertFalse($this->pull(['version' => null, 'unchanged' => true]));
        $this->getJson('/api/branding')->assertOk()->assertExactJson(['branding' => null]);
    }

    #[Test]
    public function l_identite_recue_est_enregistree_et_lisible_sans_connexion()
    {
        $this->assertTrue($this->pull($this->company()));

        $this->getJson('/api/branding')->assertOk()
            ->assertJsonPath('branding.name', 'Burger du Port')
            ->assertJsonPath('branding.palette.600', '20 120 60')
            ->assertJsonPath('branding.logo', self::PNG);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'restaurant_id=111') && $r->hasHeader('Authorization', 'Bearer cle-test'));
    }

    #[Test]
    public function une_identite_inchangee_n_est_pas_reecrite()
    {
        $this->pull($this->company());
        $this->assertFalse($this->pull(['version' => 'v1', 'unchanged' => true]));

        Http::assertSent(fn ($r) => str_contains($r->url(), 'version=v1'));
        $this->assertSame(1, Branding::count());
    }

    #[Test]
    public function une_nouvelle_identite_remplace_l_ancienne()
    {
        $this->pull($this->company());
        $this->assertTrue($this->pull($this->company(['name' => 'Autre'], 'v2')));

        $this->assertSame(['Autre'], Branding::pluck('name')->all());
    }

    #[Test]
    public function un_point_de_vente_detache_retrouve_l_identite_d_origine()
    {
        $this->pull($this->company());
        $this->assertTrue($this->pull(['version' => null, 'company' => null]));

        $this->getJson('/api/branding')->assertExactJson(['branding' => null]);
    }

    #[Test]
    public function une_panne_ou_un_central_plus_ancien_ne_change_rien()
    {
        $this->pull($this->company());

        $this->assertFalse($this->pull(['message' => 'Not Found'], 404));
        $this->assertFalse($this->pull('', 500));
        $this->assertFalse($this->pull('<html>', 200));
        $this->central = fn () => throw new \Illuminate\Http\Client\ConnectionException('coupure');
        $this->assertFalse(app(BrandingSyncService::class)->pull());

        $this->assertSame('Burger du Port', Branding::first()->name);
    }

    #[Test]
    #[DataProvider('contenusInvalides')]
    public function un_contenu_invalide_est_refuse(array $overrides)
    {
        $this->assertFalse($this->pull($this->company($overrides)));
        $this->assertSame(0, Branding::count());
    }

    public static function contenusInvalides(): array
    {
        return [
            'svg'           => [['logo' => 'data:image/svg+xml;base64,PHN2Zy8+']],
            'faux png'      => [['logo' => 'data:image/png;base64,PHN2Zy8+']],
            'url externe'   => [['ticket_logo' => 'https://exemple.test/x.png']],
            'css injecté'   => [['palette' => array_fill_keys(['50', '100', '200', '300', '400', '500', '600', '700', '800', '900', '950'], '0 0 0;}')]],
            'nuance absente'=> [['palette' => ['600' => '1 2 3']]],
            'nom vide'      => [['name' => '']],
        ];
    }

    #[Test]
    public function la_synchro_du_catalogue_previent_les_ecrans_une_seule_fois()
    {
        Event::fake([BrandingUpdated::class]);
        $this->central = Http::response($this->company());

        $this->artisan('pos:sync-catalog')->assertSuccessful();
        $this->artisan('pos:sync-catalog')->assertSuccessful();

        Event::assertDispatchedTimes(BrandingUpdated::class, 1);
    }
}
