<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\RemoteSale;
use App\Services\AlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Vérification planifiée des alertes (toutes les 2 minutes).
 */
class AlertServiceTest extends TestCase
{
    use RefreshDatabase;

    private function sales(string $terminal, int $count, string $status, int $minutesAgo = 5): void
    {
        foreach (range(1, $count) as $i) {
            RemoteSale::create([
                'terminal_id' => $terminal, 'restaurant_id' => '111', 'remote_id' => $i,
                'status' => $status, 'remote_created_at' => now()->subMinutes($minutesAgo),
            ]);
        }
    }

    #[Test]
    public function un_pic_d_annulations_cree_une_seule_alerte()
    {
        $this->sales('pos-pic', 3, 'cancelled');
        $this->sales('pos-peu', 2, 'cancelled');
        $this->sales('pos-ancien', 3, 'cancelled', 90);
        $this->sales('pos-normal', 5, 'completed');

        app(AlertService::class)->checkAll();
        app(AlertService::class)->checkAll();

        $alert = Alert::where('type', 'cancelled_sales_spike')->sole();
        $this->assertSame('pos-pic', $alert->terminal_id);
        $this->assertSame(3, $alert->context['count']);
    }
}
