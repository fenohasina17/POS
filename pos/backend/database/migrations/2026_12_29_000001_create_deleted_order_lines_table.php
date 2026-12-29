<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Lignes de vente supprimées ici, à signaler au Central. */
    public function up(): void
    {
        Schema::create('deleted_order_lines', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary(); // celui de la ligne supprimée
            $table->unsignedBigInteger('sale_id');
            $table->timestamps();
            $table->timestamp('synced_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deleted_order_lines');
    }
};
