<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Foglalás és foglalási adatok (MUSZAKI-TERV 2.), az időbeli átfedést kizáró PostgreSQL-kényszerrel.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');

        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('staff_id')->constrained('staff')->restrictOnDelete();
            $table->foreignId('service_id')->constrained()->restrictOnDelete();
            // Pillanatkép: a régi foglalás az akkori nevet és hosszt őrzi.
            $table->string('service_name');
            $table->integer('duration_min');
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->enum('status', ['pending', 'confirmed', 'rejected', 'expired', 'cancelled', 'no_show', 'completed']);
            $table->enum('source', ['online', 'staff']);
            $table->unsignedInteger('credential_version')->default(1);
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['staff_id', 'starts_at']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE appointments
              ADD CONSTRAINT positive_duration CHECK (ends_at > starts_at),
              ADD CONSTRAINT appointments_positive_duration_min CHECK (duration_min > 0),
              ADD CONSTRAINT no_staff_overlap
              EXCLUDE USING gist (
                staff_id WITH =,
                tstzrange(starts_at, ends_at, '[)') WITH &&
              ) WHERE (status IN ('pending', 'confirmed', 'completed'))
            SQL);

        // A név, a kisállat neve és az e-mail nullázható: az éjszakai anonimizálás törli őket (felhasználói döntés).
        Schema::create('booking_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('owner_name')->nullable();
            $table->string('pet_name')->nullable();
            $table->boolean('returning');
            $table->enum('species', ['dog', 'cat', 'rabbit', 'small_rodent', 'other'])->nullable();
            $table->string('email')->nullable();
            $table->text('optional_note')->nullable();
            $table->timestampTz('anonymized_at')->nullable();
            $table->timestamps();
        });

        // Új állatnál a faj kötelező („returning” foglalt SQL-szó, ezért idézőjeles); az alkalmazás magyar hibaüzenettel szól (BookingDetails::rules), ez a végső védőháló.
        DB::statement('ALTER TABLE booking_details ADD CONSTRAINT new_pet_needs_species CHECK ("returning" OR species IS NOT NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_details');
        Schema::dropIfExists('appointments');
    }
};
