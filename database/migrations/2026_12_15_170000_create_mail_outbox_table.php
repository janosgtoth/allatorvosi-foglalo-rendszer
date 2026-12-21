<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Foglalási levelek kimenője (04 spec, „Levélkimenő”). Címzettet nem tárol: küldéskor a booking_details-ből olvassa,
 * így az anonimizálás után a cím sehol nem marad.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_outbox', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->constrained()->restrictOnDelete();
            $table->enum('kind', ['request_received', 'confirmation', 'rejection', 'expiry', 'cancellation', 'reschedule']);
            $table->unsignedInteger('appointment_revision');
            $table->jsonb('payload')->nullable();
            $table->enum('status', ['pending', 'sent', 'failed', 'skipped'])->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->string('last_error', 500)->nullable();
            $table->timestampTz('last_attempt_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();

            $table->unique(['appointment_id', 'kind', 'appointment_revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_outbox');
    }
};
