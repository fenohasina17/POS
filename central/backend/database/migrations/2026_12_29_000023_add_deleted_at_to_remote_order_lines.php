<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ligne supprimée sur la caisse : marquée plutôt qu'effacée, pour qu'un
     * envoi en retard ne la fasse pas revenir dans les rapports.
     */
    public function up(): void
    {
        Schema::table('remote_order_lines', fn (Blueprint $table) => $table->softDeletes());
    }

    public function down(): void
    {
        Schema::table('remote_order_lines', fn (Blueprint $table) => $table->dropSoftDeletes());
    }
};
