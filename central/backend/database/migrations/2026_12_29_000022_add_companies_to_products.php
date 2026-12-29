<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sociétés qui vendent un produit, et leur prix éventuel. Par défaut un
     * produit est vendu partout au prix commun : rien ne change tant que rien
     * n'est réglé.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('all_companies')->default(true);
        });

        // Produit limité : une ligne par société qui le vend. Produit vendu
        // partout : une ligne seulement là où le prix diffère.
        Schema::create('company_product', function (Blueprint $table) {
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('price', 10, 2)->nullable();
            $table->primary(['company_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_product');
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('all_companies'));
    }
};
