<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Terminal;
use App\Models\User;
use App\Services\BrandingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Sociétés gérées au Central et identité servie aux caisses.
 */
class CompanyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.central_api_key' => 'cle-test']);
    }

    private function actingAsRole(string $role): self
    {
        $user = User::create([
            'name' => $role, 'email' => "{$role}@test.mg", 'password' => 'motdepasse', 'role' => $role,
        ]);

        return $this->actingAs($user, 'sanctum');
    }

    /** PNG blanc avec un rectangle de couleur au centre. */
    private function png(array $rgb, int $size = 200, bool $transparent = false): string
    {
        $image = imagecreatetruecolor($size, $size);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 255, 255, 255, $transparent ? 127 : 0));
        imagefilledrectangle($image, $size / 4, $size / 4, $size * 3 / 4, $size / 2, imagecolorallocate($image, ...$rgb));
        ob_start();
        imagepng($image);

        return ob_get_clean();
    }

    private function logo(array $rgb = [20, 120, 60]): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('logo.png', $this->png($rgb));
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Burger du Port', 'primary_color' => '#14783C',
            'logo' => $this->logo(), 'restaurants' => ['111'],
        ];
    }

    private function branding(string $restaurant, ?string $version = null)
    {
        return $this->withToken('cle-test')->getJson('/api/branding?' . http_build_query(array_filter([
            'restaurant_id' => $restaurant, 'version' => $version,
        ])));
    }

    private function contrastWithWhite(string $rgb): float
    {
        [$r, $g, $b] = array_map(function ($v) {
            $v /= 255;

            return $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, explode(' ', $rgb));

        return 1.05 / (0.2126 * $r + 0.7152 * $g + 0.0722 * $b + 0.05);
    }

    #[Test]
    public function seul_un_admin_gere_les_societes()
    {
        $this->actingAsRole('viewer');
        $this->getJson('/api/companies')->assertForbidden();
        $this->post('/api/companies', $this->payload(), ['Accept' => 'application/json'])->assertForbidden();
        $this->assertSame(0, Company::count());
    }

    #[Test]
    public function un_admin_cree_une_societe_et_sa_caisse_la_recoit()
    {
        $this->actingAsRole('admin')
            ->post('/api/companies', $this->payload(), ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('name', 'Burger du Port')
            ->assertJsonPath('primary_color', '#14783c')
            ->assertJsonPath('restaurants', ['111']);

        $response = $this->branding('111')->assertOk()->assertJsonPath('company.name', 'Burger du Port');
        $this->assertStringStartsWith('data:image/png;base64,', $response->json('company.logo'));
        $this->assertCount(11, $response->json('company.palette'));

        // Version déjà connue : aucune image renvoyée.
        $this->branding('111', $response->json('version'))
            ->assertJsonPath('unchanged', true)
            ->assertJsonMissingPath('company');
    }

    #[Test]
    public function un_point_de_vente_sans_societe_garde_l_identite_d_origine()
    {
        $this->branding('108')->assertOk()->assertExactJson(['version' => null, 'unchanged' => true]);
        $this->branding('108', 'ancienne')->assertExactJson(['version' => null, 'company' => null]);
    }

    #[Test]
    public function l_identite_demande_la_cle_api()
    {
        $this->getJson('/api/branding?restaurant_id=111')->assertUnauthorized();
    }

    #[Test]
    public function un_point_de_vente_n_appartient_qu_a_une_societe()
    {
        $this->actingAsRole('admin');
        Terminal::create(['terminal_id' => 'pos-a', 'restaurant_id' => '108', 'status' => 'online']);
        $headers = ['Accept' => 'application/json'];

        $this->post('/api/companies', $this->payload(['restaurants' => ['108', '111']]), $headers)->assertCreated();
        $second = $this->post('/api/companies', $this->payload(['name' => 'Autre', 'restaurants' => ['111']]), $headers)->json('id');

        $this->assertSame('Autre', $this->branding('111')->json('company.name'));
        $this->assertSame('Burger du Port', $this->branding('108')->json('company.name'));

        $this->deleteJson("/api/companies/{$second}")->assertOk();
        $this->assertNull($this->branding('111')->json('version'));
        $this->getJson('/api/companies')->assertJsonCount(1, 'companies')->assertJsonCount(1, 'restaurants');
    }

    #[Test]
    public function modifier_le_nom_garde_le_logo_et_change_la_version()
    {
        $this->actingAsRole('admin');
        $company = $this->post('/api/companies', $this->payload(), ['Accept' => 'application/json'])->json();
        $before = $this->branding('111')->json('version');

        $this->putJson("/api/companies/{$company['id']}", [
            'name' => 'Nouveau nom', 'primary_color' => '#14783c', 'restaurants' => ['111'],
        ])->assertOk()->assertJsonPath('logo', $company['logo'])->assertJsonPath('ticket_logo', $company['ticket_logo']);

        $this->assertNotSame($before, $this->branding('111')->json('version'));
    }

    #[Test]
    public function un_logo_de_ticket_separe_est_garde_puis_peut_etre_retire()
    {
        $this->actingAsRole('admin');
        $headers = ['Accept' => 'application/json'];
        $company = $this->post('/api/companies', $this->payload(), $headers)->json();
        $base = ['_method' => 'PUT', 'name' => 'X', 'primary_color' => '#14783c'];
        $url = "/api/companies/{$company['id']}";

        $wide = UploadedFile::fake()->createWithContent('t.png', $this->png([0, 0, 0], 120));
        $custom = $this->post($url, $base + ['ticket_logo' => $wide], $headers)->assertOk()->json();
        $this->assertTrue($custom['ticket_logo_custom']);

        // Nouveau logo d'écran : le logo de ticket choisi à la main reste.
        $kept = $this->post($url, $base + ['logo' => $this->logo([200, 0, 0])], $headers)->json();
        $this->assertSame($custom['ticket_logo'], $kept['ticket_logo']);

        $reset = $this->post($url, $base + ['ticket_logo_reset' => 1], $headers)->json();
        $this->assertFalse($reset['ticket_logo_custom']);
        $this->assertNotSame($custom['ticket_logo'], $reset['ticket_logo']);
    }

    #[Test]
    public function les_fichiers_dangereux_ou_hors_limites_sont_refuses()
    {
        $this->actingAsRole('admin');
        $files = [
            UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->createWithContent('logo.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->createWithContent('logo.png', '<?php echo 1;'),
            UploadedFile::fake()->createWithContent('logo.png', $this->png([0, 0, 0], 2100)),
            UploadedFile::fake()->createWithContent('logo.png', $this->png([0, 0, 0]) . str_repeat('x', 2100 * 1024)),
        ];
        foreach ($files as $file) {
            $this->post('/api/companies', $this->payload(['logo' => $file]), ['Accept' => 'application/json'])
                ->assertUnprocessable()->assertJsonValidationErrors('logo');
        }
        $this->post('/api/companies', $this->payload(['primary_color' => 'red;}']), ['Accept' => 'application/json'])
            ->assertJsonValidationErrors('primary_color');
        $this->assertSame(0, Company::count());
    }

    #[Test]
    public function le_logo_est_reencode_sans_contenu_cache()
    {
        $clean = app(BrandingService::class)->screenLogo($this->png([200, 0, 0]) . '<script>alert(1)</script>');

        $this->assertStringNotContainsString('script', $clean);
        $this->assertSame([101, 51], array_slice(getimagesizefromstring($clean), 0, 2)); // marges retirées
    }

    #[Test]
    public function la_couleur_est_deduite_du_logo()
    {
        $this->actingAsRole('admin');
        $this->post('/api/companies/preview', ['logo' => UploadedFile::fake()->createWithContent('l.png', $this->pngWithHole([20, 120, 60], false))], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('suggested_color', '#14783c')->assertJsonPath('warnings', []);

        $this->assertNull(app(BrandingService::class)->dominantColor($this->png([90, 90, 90])));
    }

    #[Test]
    #[DataProvider('couleurs')]
    public function le_texte_blanc_reste_lisible_sur_les_boutons(string $hex)
    {
        $palette = app(BrandingService::class)->palette($hex);

        foreach (['500', '600', '700', '800', '900', '950'] as $shade) {
            $this->assertGreaterThanOrEqual(4.45, $this->contrastWithWhite($palette[$shade]), "{$hex} nuance {$shade}");
        }
        // Texte de la couleur posé sur son fond le plus pâle.
        $ratio = $this->contrastWithWhite($palette['600']) / $this->contrastWithWhite($palette['50']);
        $this->assertGreaterThanOrEqual(4.45, $ratio, "{$hex} sur fond pâle");
    }

    public static function couleurs(): array
    {
        return array_map(fn ($c) => [$c], [
            '#ffffff', '#000000', '#ffd400', '#00ff00', '#00ffff', '#ff8800', '#ffc0cb', '#d81f33', '#1e3a8a', '#7c3aed', '#808080',
        ]);
    }

    #[Test]
    #[DataProvider('logos')]
    public function le_logo_du_ticket_est_en_noir_et_blanc_et_visible(array $rgb, bool $transparent)
    {
        $branding = app(BrandingService::class);
        $ticket = $branding->ticketLogo($this->pngWithHole($rgb, $transparent));

        $image = imagecreatefromstring($ticket);
        $colors = [];
        for ($x = 0; $x < imagesx($image); $x++) {
            for ($y = 0; $y < imagesy($image); $y++) {
                $colors[implode(',', array_slice(imagecolorsforindex($image, imagecolorat($image, $x, $y)), 0, 3))] = true;
            }
        }
        ksort($colors);
        $this->assertSame(['0,0,0', '255,255,255'], array_map('strval', array_keys($colors)));
        $this->assertEqualsWithDelta(0.75, $branding->inkRatio($ticket), 0.05);
    }

    public static function logos(): array
    {
        return [
            'rouge'               => [[216, 31, 51], false],
            'jaune'               => [[255, 212, 0], false],
            'bleu pâle'           => [[150, 200, 255], false],
            'noir'                => [[0, 0, 0], false],
            'rouge transparent'   => [[216, 31, 51], true],
            'blanc transparent'   => [[255, 255, 255], true],
        ];
    }

    /** Cadre de couleur percé au centre d'un trou du quart de sa surface. */
    private function pngWithHole(array $rgb, bool $transparent): string
    {
        $image = imagecreatetruecolor(200, 200);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $back = imagecolorallocatealpha($image, 255, 255, 255, $transparent ? 127 : 0);
        imagefill($image, 0, 0, $back);
        imagefilledrectangle($image, 20, 20, 179, 179, imagecolorallocate($image, ...$rgb));
        imagefilledrectangle($image, 60, 60, 139, 139, $back);
        ob_start();
        imagepng($image);

        return ob_get_clean();
    }
}
