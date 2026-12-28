<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Les logos sont gardés en base (PNG encodé en base64, quelques dizaines
    // de Ko chacun) : ils sont ainsi compris dans la sauvegarde quotidienne,
    // qui ne couvre que la base de données.
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('primary_color', 7);
            $table->longText('logo');
            $table->longText('ticket_logo');
            $table->boolean('ticket_logo_custom')->default(false);
            $table->timestamps();
        });

        // Un point de vente (RESTAURANT_ID des caisses) appartient à une seule
        // société. Sans ligne ici, la caisse garde l'identité d'origine.
        Schema::create('company_restaurants', function (Blueprint $table) {
            $table->string('restaurant_id', 100)->primary();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_restaurants');
        Schema::dropIfExists('companies');
    }
};
