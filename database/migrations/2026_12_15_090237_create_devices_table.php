<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A két közös tablet (sorszámkiadó, kijelző) jóváhagyott eszközként. Sem a párosítókód, sem az
 * eszköztoken nincs nyíltan tárolva, csak a SHA-256 lenyomatuk.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->enum('profile', ['kiosk', 'display']);
            $table->char('pairing_code_hash', 64)->nullable()->unique();
            $table->timestampTz('pairing_expires_at')->nullable();
            $table->char('token_hash', 64)->nullable()->unique();
            $table->timestampTz('paired_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampTz('last_seen_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Profilonként egy élő (nem visszavont) eszköz: két egyidejű párosításindítás sem ad kettőt.
        DB::statement('CREATE UNIQUE INDEX one_live_device_per_profile ON devices (profile) WHERE revoked_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('devices');
    }
};
