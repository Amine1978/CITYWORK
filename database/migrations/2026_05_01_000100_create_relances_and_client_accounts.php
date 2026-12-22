<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6 : relances des impayés et comptes du portail client (un compte par client).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('client_id')->nullable()->after('id')->unique()->constrained()->nullOnDelete();
        });

        Schema::create('relances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facture_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('niveau');
            $table->string('canal', 12)->default('email');
            $table->string('destinataire', 190);
            $table->string('objet', 190);
            $table->text('message');
            // Reste à payer cité dans la relance, en millimes.
            $table->unsignedBigInteger('montant');
            $table->string('statut', 12);
            $table->string('erreur', 255)->nullable();
            $table->boolean('automatique')->default(false);
            $table->timestamp('envoyee_le')->nullable();
            $table->foreignId('envoye_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['facture_id', 'statut']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('relances');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('client_id');
        });
    }
};
