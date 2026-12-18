<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suivi_activite_stock', function (Blueprint $table) {
            $table->id();
            $table->date('date_activite')->unique()->comment('Jour contrôlé');
            $table->unsignedInteger('nb_entrees')->default(0);
            $table->unsignedInteger('nb_sorties')->default(0);
            $table->unsignedInteger('nb_mouvements')->default(0);
            $table->boolean('a_alerte')->default(false)->comment('1 = aucun mouvement ce jour');
            $table->enum('statut', ['NOUVEAU', 'VU', 'RESOLU'])->default('NOUVEAU');
            $table->string('commentaire')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suivi_activite_stock');
    }
};
