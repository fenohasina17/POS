<?php

use App\Services\CompanyAttributionService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'remote_sales', 'remote_cash_register_sessions', 'remote_cash_transactions',
        'remote_order_lines', 'remote_sale_payments', 'alerts',
    ];

    public function up(): void
    {
        // Historique des rattachements. Une période court jusqu'au début de la
        // suivante ; starts_at vide = depuis toujours, company_id vide = sans
        // société. company_restaurants garde le rattachement du moment.
        Schema::create('company_periods', function (Blueprint $table) {
            $table->id();
            $table->string('restaurant_id', 100);
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('starts_at')->nullable();
            $table->index(['restaurant_id', 'starts_at']);
        });

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                // Une société qui a des ventes s'archive : la base refuse sa suppression.
                $key = $table->foreignId('company_id')->nullable()->index()->constrained();
                $name === 'alerts' ? $key->nullOnDelete() : $key->restrictOnDelete();
            });
        }

        Schema::table('companies', fn (Blueprint $table) => $table->timestamp('archived_at')->nullable());

        // Lecteur limité à certaines sociétés ; les comptes existants gardent tout.
        Schema::table('users', fn (Blueprint $table) => $table->boolean('company_restricted')->default(false));
        Schema::create('company_user', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_id', 'company_id']);
        });

        DB::statement('INSERT INTO company_periods (restaurant_id, company_id) SELECT restaurant_id, company_id FROM company_restaurants');
        app(CompanyAttributionService::class)->stampRestaurants(DB::table('company_restaurants')->pluck('restaurant_id')->all());
    }

    public function down(): void
    {
        Schema::dropIfExists('company_user');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('company_restricted'));
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('archived_at'));
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('company_id'));
        }
        Schema::dropIfExists('company_periods');
    }
};
