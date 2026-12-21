<?php

use App\Domains\Appointments\Species;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Váróterem (ATVETEL 05/01): a behívások naplója és a jegy időpont nélküli kiadásához, érvénytelenítéséhez kellő mezők.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->uuid('request_key')->nullable()->unique();
            $table->string('complaint', 200)->nullable();
            $table->enum('species', array_column(Species::cases(), 'value'))->nullable();
            $table->string('void_reason', 200)->nullable();
        });

        Schema::create('call_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->restrictOnDelete();
            $table->bigInteger('sequence')->unique();
            $table->enum('kind', ['call', 'repeat']);
            $table->foreignId('staff_id')->constrained('staff');
            $table->string('destination', 40)->nullable();
            $table->timestampTz('called_at');
            $table->timestamps();

            $table->index(['ticket_id', 'sequence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_events');

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn(['request_key', 'complaint', 'species', 'void_reason']);
        });
    }
};
