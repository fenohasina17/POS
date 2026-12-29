<?php

namespace Tests\Feature;

use App\Models\OrderLine;
use App\Models\PointOfSale;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Modification des lignes d'une vente (écran « Modifier Vente »).
 */
class SaleLinesEditTest extends TestCase
{
    use RefreshDatabase;

    private PointOfSale $pos;
    private Sale $sale;
    private Product $cafe;
    private Product $the;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pos  = PointOfSale::factory()->create();
        $this->cafe = Product::factory()->create();
        $this->the  = Product::factory()->create();
        $this->pos->products()->attach([$this->cafe->id, $this->the->id]);

        $this->sale = Sale::factory()->create([
            'point_of_sale_id' => $this->pos->id, 'status' => 'pending', 'discount_percentage' => 10,
        ]);
        OrderLine::create(['sale_id' => $this->sale->id, 'product_id' => $this->cafe->id, 'quantity' => 1, 'price' => 1000, 'total' => 1000]);
    }

    /** Les deux adresses qui acceptent des lignes. */
    public static function urls(): array
    {
        return ['order-lines' => ['/api/sales/%d/order-lines'], 'vente' => ['/api/sales/%d']];
    }

    private function save(string $url, array $products, string $role = 'admin')
    {
        Role::findOrCreate($role, 'api');
        $user = User::factory()->create(['point_of_sale_id' => $this->pos->id]);
        $user->assignRole($role);
        $user->pointsOfSale()->attach($this->pos->id);

        return $this->withHeaders([
            'Authorization'   => 'Bearer ' . $user->createToken('test')->plainTextToken,
            'X-Active-POS-ID' => (string) $this->pos->id,
        ])->putJson(sprintf($url, $this->sale->id), [
            'orderlines' => array_map(fn (Product $p) => ['product_id' => $p->id, 'quantity' => 2, 'price' => 1000], $products),
        ]);
    }

    private function lines(): array
    {
        return $this->sale->orderlines()->orderBy('id')->pluck('product_id')->all();
    }

    #[Test, DataProvider('urls')]
    public function les_lignes_sont_modifiees(string $url)
    {
        $this->save($url, [$this->cafe, $this->the])->assertOk();

        $this->assertSame([$this->cafe->id, $this->the->id], $this->lines());
        $this->assertEquals(4000, (float) $this->sale->fresh()->total_amount);
        $this->assertEquals(3600, (float) $this->sale->fresh()->final_amount);
    }

    #[Test, DataProvider('urls')]
    public function un_caissier_modifie_une_commande_en_attente(string $url)
    {
        $this->save($url, [$this->the], 'caissier')->assertOk();

        $this->assertSame([$this->the->id], $this->lines());
    }

    #[Test, DataProvider('urls')]
    public function un_produit_retire_de_la_vente_reste_accepte_s_il_y_est_deja(string $url)
    {
        $this->pos->products()->detach($this->cafe->id);

        $this->save($url, [$this->cafe, $this->the])->assertOk();
    }

    #[Test, DataProvider('urls')]
    public function un_produit_non_vendu_ici_est_refuse_sans_rien_changer(string $url)
    {
        $ailleurs = Product::factory()->create();
        PointOfSale::factory()->create()->products()->attach($ailleurs->id);

        $this->save($url, [$this->cafe, $ailleurs])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Un produit n\'est pas vendu dans ce point de vente.')
            ->assertJsonValidationErrors('orderlines.1.product_id');

        $this->assertSame([$this->cafe->id], $this->lines());
    }

    #[Test, DataProvider('urls')]
    public function une_vente_terminee_reste_reservee_a_l_admin(string $url)
    {
        $this->sale->update(['status' => 'completed']);

        $this->save($url, [$this->the], 'caissier')->assertStatus(422);
        $this->assertSame([$this->cafe->id], $this->lines());
    }
}
