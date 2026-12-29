<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Services\CompanyAttributionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Facades\Excel;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Catalogue commun : sociétés qui vendent chaque produit, et leur prix.
 */
class CompanyCatalogTest extends TestCase
{
    use RefreshDatabase;

    private Company $burger;
    private Company $pizza;
    private Product $coca;
    private Product $royale;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.central_api_key' => 'cle-test']);

        $this->burger = $this->company('Burger du Port');
        $this->pizza  = $this->company('Gastronomie Pizza');
        app(CompanyAttributionService::class)->assign($this->burger, ['111']);
        app(CompanyAttributionService::class)->assign($this->pizza, ['108']);

        $category = Category::create(['name' => 'Carte']);
        $this->coca   = Product::create(['ref' => 'BO01', 'name' => 'Coca', 'category_id' => $category->id, 'price' => 3000]);
        $this->royale = Product::create(['ref' => 'PZ01', 'name' => 'Royale', 'category_id' => $category->id, 'price' => 25000]);
    }

    private function company(string $name): Company
    {
        return Company::create(['name' => $name, 'primary_color' => '#14783c', 'logo' => 'x', 'ticket_logo' => 'x']);
    }

    private function user(string $role = 'admin', ?Company $only = null): User
    {
        $user = User::create([
            'name' => $role, 'email' => uniqid() . '@test.mg', 'password' => 'motdepasse', 'role' => $role,
            'company_restricted' => $only !== null,
        ]);
        $user->companies()->sync($only ? [$only->id] : []);

        return $user;
    }

    private function saveProduct(Product $product, array $data)
    {
        return $this->actingAs($this->user(), 'sanctum')->putJson("/api/catalog-products/{$product->id}", $data);
    }

    private function catalog(?string $restaurant): array
    {
        return $this->withToken('cle-test')
            ->getJson('/api/catalog' . ($restaurant === null ? '' : "?restaurant_id={$restaurant}"))
            ->assertOk()->json();
    }

    private function prices(array $catalog): array
    {
        return array_map('floatval', array_column($catalog['products'], 'price', 'ref'));
    }

    private function report(string $restaurant, array $prices): void
    {
        $this->withToken('cle-test')->postJson('/api/sync/prices', [
            'terminal_id' => "pos-{$restaurant}", 'restaurant_id' => $restaurant,
            'prices' => array_map(fn ($ref, $price) => ['ref' => $ref, 'price' => $price, 'is_local_override' => false], array_keys($prices), $prices),
        ])->assertOk();
    }

    #[Test]
    public function sans_reglage_chaque_caisse_recoit_le_meme_catalogue_qu_avant()
    {
        $old = $this->catalog(null);
        $this->assertSame(['categories', 'products'], array_keys($old));

        foreach (['111', '108', '999'] as $restaurant) {
            $new = $this->catalog($restaurant);
            $this->assertSame($old['products'], $new['products']);
            $this->assertSame($old['categories'], $new['categories']);
            $this->assertSame([], $new['removed']);
        }
    }

    #[Test]
    public function un_produit_limite_n_est_envoye_qu_aux_caisses_de_ses_societes()
    {
        $this->saveProduct($this->royale, ['all_companies' => false, 'companies' => [['id' => $this->pizza->id]]])->assertOk();

        $this->assertSame(['BO01' => 3000.0, 'PZ01' => 25000.0], $this->prices($this->catalog('108')));

        // Autre société, puis point de vente sans société
        foreach (['111', '999'] as $restaurant) {
            $catalog = $this->catalog($restaurant);
            $this->assertSame(['BO01' => 3000.0], $this->prices($catalog));
            $this->assertSame(['PZ01'], $catalog['removed']);
            // Une catégorie vidée ici existe toujours au Central.
            $this->assertSame(['Carte'], $catalog['categories']);
        }

        // Caisse ancienne : catalogue complet, comme avant.
        $this->assertCount(2, $this->catalog(null)['products']);
    }

    #[Test]
    public function le_prix_d_une_societe_remplace_le_prix_commun_pour_elle_seule()
    {
        $this->saveProduct($this->coca, ['all_companies' => true, 'companies' => [
            ['id' => $this->burger->id, 'price' => 3500],
            ['id' => $this->pizza->id, 'price' => null],
        ]])->assertOk()->assertJsonPath('all_companies', true)->assertJsonCount(1, 'companies');

        $this->assertSame(3500.0, $this->prices($this->catalog('111'))['BO01']);
        $this->assertSame(3000.0, $this->prices($this->catalog('108'))['BO01']);
        $this->assertSame(3000.0, $this->prices($this->catalog('999'))['BO01']);
        $this->assertSame(3000.0, $this->prices($this->catalog(null))['BO01']);
    }

    #[Test]
    public function un_prix_de_societe_a_zero_n_est_pas_confondu_avec_l_absence_de_prix()
    {
        $this->saveProduct($this->coca, ['all_companies' => true, 'companies' => [['id' => $this->burger->id, 'price' => 0]]])->assertOk();

        $this->assertSame(0.0, $this->prices($this->catalog('111'))['BO01']);
    }

    #[Test]
    public function une_caisse_qui_change_de_societe_change_de_catalogue()
    {
        $this->saveProduct($this->royale, ['all_companies' => false, 'companies' => [['id' => $this->pizza->id, 'price' => 27000]]])->assertOk();
        app(CompanyAttributionService::class)->assign($this->pizza, ['108', '111']);

        $this->assertSame(27000.0, $this->prices($this->catalog('111'))['PZ01']);
    }

    #[Test]
    public function un_produit_limite_exige_au_moins_une_societe()
    {
        $this->saveProduct($this->coca, ['all_companies' => false, 'companies' => []])
            ->assertStatus(422)->assertJsonValidationErrors('companies');
        $this->saveProduct($this->coca, ['all_companies' => false])->assertStatus(422);
        $this->saveProduct($this->coca, ['all_companies' => false, 'companies' => [['id' => 99999]]])->assertStatus(422);
        $this->saveProduct($this->coca, ['all_companies' => true, 'companies' => [['id' => $this->burger->id, 'price' => -1]]])->assertStatus(422);

        $this->assertTrue($this->coca->fresh()->all_companies);
        $this->assertCount(0, $this->coca->companies()->get());
    }

    #[Test]
    public function la_creation_accepte_les_societes_et_reste_possible_sans_elles()
    {
        $base = ['category_id' => $this->coca->category_id, 'price' => 1000];
        $this->actingAs($this->user(), 'sanctum');

        $this->postJson('/api/catalog-products', $base + ['ref' => 'A1', 'name' => 'A1'])
            ->assertCreated()->assertJsonPath('all_companies', true)->assertJsonPath('companies', []);
        $this->postJson('/api/catalog-products', $base + ['ref' => 'A2', 'name' => 'A2', 'all_companies' => false, 'companies' => [['id' => $this->burger->id, 'price' => 1200]]])
            ->assertCreated()->assertJsonPath('all_companies', false)->assertJsonPath('companies.0.price', '1200.00');
    }

    #[Test]
    public function modifier_le_produit_ou_reimporter_le_fichier_garde_le_reglage_des_societes()
    {
        $this->saveProduct($this->royale, ['all_companies' => false, 'companies' => [['id' => $this->pizza->id, 'price' => 27000]]])->assertOk();
        $this->saveProduct($this->royale, ['name' => 'Royale maxi'])->assertOk()->assertJsonPath('companies.0.price', '27000.00');

        $rows = new class implements FromArray {
            public function array(): array
            {
                return [['Référence', 'Nomenclature', 'Catégorie', 'Prix de vente (Ar)'], ['PZ01', 'Royale', 'Carte', 26000]];
            }
        };
        $file = UploadedFile::fake()->createWithContent('prix.xlsx', Excel::raw($rows, \Maatwebsite\Excel\Excel::XLSX));
        $this->actingAs($this->user(), 'sanctum')->post('/api/catalog-products/import', ['file' => $file], ['Accept' => 'application/json'])
            ->assertOk()->assertJson(['created' => 0, 'updated' => 1]);

        $this->assertSame(26000.0, (float) $this->royale->fresh()->price);
        $this->assertSame(['PZ01'], $this->catalog('111')['removed']);
        $this->assertSame(27000.0, $this->prices($this->catalog('108'))['PZ01']);
    }

    #[Test]
    public function les_prix_des_caisses_sont_compares_a_ceux_de_leur_societe()
    {
        $this->report('111', ['BO01' => 3500, 'PZ01' => 25000]);
        $this->report('108', ['BO01' => 3000]);
        $this->saveProduct($this->coca, ['all_companies' => true, 'companies' => [['id' => $this->burger->id, 'price' => 3500]]])->assertOk();
        $this->saveProduct($this->royale, ['all_companies' => false, 'companies' => [['id' => $this->pizza->id]]])->assertOk();

        $rows = collect($this->actingAs($this->user(), 'sanctum')->getJson('/api/pos-prices')->assertOk()->json('products'))->keyBy('ref');

        $this->assertSame('3500.00', $rows['BO01']['prices']['111']['expected_price']);
        $this->assertSame('3000.00', $rows['BO01']['prices']['108']['expected_price']);
        // Encore annoncé par la caisse alors que sa société ne le vend plus
        $this->assertFalse($rows['PZ01']['prices']['111']['sold']);
    }

    #[Test]
    public function un_lecteur_limite_ne_voit_pas_les_produits_reserves_aux_autres()
    {
        $this->saveProduct($this->royale, ['all_companies' => false, 'companies' => [['id' => $this->pizza->id, 'price' => 27000]]])->assertOk();

        $refs = fn (User $u) => array_column($this->actingAs($u, 'sanctum')->getJson('/api/pos-prices')->assertOk()->json('products'), 'ref');

        $this->assertSame(['BO01'], $refs($this->user('viewer', $this->burger)));
        $this->assertSame(['BO01', 'PZ01'], $refs($this->user('viewer', $this->pizza)));
        $this->assertSame(['BO01', 'PZ01'], $refs($this->user('viewer')));
    }
}
