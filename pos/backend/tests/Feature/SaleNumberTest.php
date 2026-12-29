<?php

namespace Tests\Feature;

use App\Models\CashRegisterSession;
use App\Models\Payment;
use App\Models\PointOfSale;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Le numéro d'une vente supprimée n'est jamais repris : la base le refuserait
 * et la caisse ne pourrait plus vendre.
 */
class SaleNumberTest extends TestCase
{
    use RefreshDatabase;

    private PointOfSale $pos;
    private User $user;
    private CashRegisterSession $session;
    private Product $product;
    private Payment $cash;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pos     = PointOfSale::factory()->create();
        $this->user    = User::factory()->create();
        $this->session = CashRegisterSession::factory()->create();
        $this->product = Product::factory()->create();
        $this->cash    = Payment::create(['name' => 'Espèce']);
    }

    private function sell(): Sale
    {
        return app(SaleService::class)->createSale([
            'user_id' => $this->user->id, 'point_of_sale_id' => $this->pos->id, 'cash_register_session_id' => $this->session->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 1000]],
            'payments' => [['payment_id' => $this->cash->id, 'amount' => 1000]],
        ], $this->user);
    }

    private function order(): Sale
    {
        return app(SaleService::class)->createPendingOrder([
            'user_id' => $this->user->id, 'point_of_sale_id' => $this->pos->id, 'cash_register_session_id' => $this->session->id,
            'table_id' => null, 'order_lines' => [['product_id' => $this->product->id, 'quantity' => 1, 'price' => 1000]],
        ], $this->user);
    }

    private function number(Sale $sale): int
    {
        return (int) substr($sale->sale_number, -6);
    }

    #[Test]
    public function on_peut_vendre_apres_avoir_supprime_la_derniere_vente()
    {
        $this->assertSame(1, $this->number($this->sell()));
        $this->sell()->delete();

        $this->assertSame(3, $this->number($this->sell()));
        $this->sell()->delete();
        $this->assertSame(5, $this->number($this->order())); // commande de table
    }

    #[Test]
    public function on_peut_vendre_apres_avoir_supprime_toutes_les_ventes()
    {
        $this->sell()->delete();
        $this->sell()->delete();

        $this->assertSame(3, $this->number($this->sell()));
    }

    #[Test]
    public function sans_suppression_la_numerotation_ne_change_pas()
    {
        $this->assertSame([1, 2, 3], [$this->number($this->sell()), $this->number($this->order()), $this->number($this->sell())]);
    }
}
