<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Identité de la société reçue du Central (une seule ligne). Table vide :
    // la caisse affiche son identité d'origine. Les logos sont en base pour
    // rester disponibles hors connexion et dans la sauvegarde.
    public function up(): void
    {
        Schema::create('brandings', function (Blueprint $table) {
            $table->id();
            $table->string('version', 40);
            $table->string('name');
            $table->json('palette');
            $table->longText('logo');
            $table->longText('ticket_logo');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brandings');
    }
};
