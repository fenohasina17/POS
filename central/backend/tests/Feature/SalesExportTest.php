<?php

namespace Tests\Feature;

use App\Models\RemoteSale;
use App\Models\Terminal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SalesExportTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function l_export_des_ventes_suit_la_region_choisie()
    {
        foreach (['Nord', 'Sud'] as $region) {
            Terminal::create(['terminal_id' => "pos-{$region}", 'restaurant_id' => $region, 'region' => $region]);
            RemoteSale::create([
                'terminal_id' => "pos-{$region}", 'restaurant_id' => $region, 'remote_id' => 1,
                'status' => 'completed', 'final_amount' => 100, 'remote_created_at' => now(),
            ]);
        }
        $this->actingAs(User::create(['name' => 'L', 'email' => 'l@test.mg', 'password' => 'motdepasse', 'role' => 'viewer']), 'sanctum');
        $export = fn (string $query) => $this->get("/api/export/sales?{$query}")->assertOk()->getContent();

        $north = $export('region=Nord');
        $this->assertStringContainsString('pos-Nord', $north);
        $this->assertStringNotContainsString('pos-Sud', $north);

        $all = $export('');
        $this->assertStringContainsString('pos-Nord', $all);
        $this->assertStringContainsString('pos-Sud', $all);

        $this->assertStringNotContainsString('pos-', $export('region=Inconnue'));
    }
}
