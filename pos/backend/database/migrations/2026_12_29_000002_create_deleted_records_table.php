<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Ventes, sessions, paiements et mouvements supprimés ici, à signaler au Central. */
    public function up(): void
    {
        Schema::create('deleted_records', function (Blueprint $table) {
            $table->id();
            $table->string('resource'); // deleted_sales, deleted_sale_payments...
            $table->json('record');     // identifiants envoyés au Central
            $table->timestamps();
            $table->timestamp('synced_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deleted_records');
    }
};
