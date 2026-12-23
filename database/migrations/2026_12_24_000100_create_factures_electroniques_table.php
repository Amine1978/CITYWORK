<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suivi El Fatoora (TTN) : une ligne par facture ou par avoir envoyé, avec le XML TEIF signé,
 * la réponse de TTN (référence unique, QR code, XML validé) et les erreurs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('factures_electroniques', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facture_id')->nullable()->unique()->constrained('factures')->restrictOnDelete();
            $table->foreignId('avoir_id')->nullable()->unique()->constrained('avoirs')->restrictOnDelete();
            $table->string('numero', 35);
            $table->string('statut', 16)->index();
            $table->string('mode', 12);
            $table->longText('xml')->nullable();          // TEIF signé tel qu'envoyé (ou à signer)
            $table->string('id_depot', 40)->nullable();   // idSaveEfact
            $table->text('reponse')->nullable();          // réponse brute du dépôt
            $table->string('reference_ttn', 70)->nullable()->index();
            $table->dateTime('reference_date')->nullable();
            $table->longText('qr_code')->nullable();      // PNG en base64 (ReferenceCEV)
            $table->longText('xml_ttn')->nullable();      // XML validé et signé par TTN
            $table->json('erreurs')->nullable();
            $table->unsignedSmallInteger('tentatives')->default(0);
            $table->dateTime('envoyee_le')->nullable();
            $table->dateTime('validee_le')->nullable();
            $table->dateTime('consultee_le')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('factures_electroniques');
    }
};
