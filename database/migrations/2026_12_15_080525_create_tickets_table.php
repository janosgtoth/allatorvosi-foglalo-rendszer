<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Behívójegy (MUSZAKI-TERV 2.): előjegyzéshez vagy önállóan (sorszámkiadó, QR). A kód a rendelési napon egyedi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('service_date');
            $table->char('code', 4);
            $table->enum('source', ['appointment', 'kiosk', 'qr']);
            $table->enum('status', ['reserved', 'waiting', 'called', 'serving', 'done', 'void']);
            $table->timestampTz('arrived_at')->nullable();
            $table->foreignId('assigned_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();

            $table->unique(['service_date', 'code']);
        });

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX one_live_ticket_per_booking
              ON tickets (appointment_id)
              WHERE appointment_id IS NOT NULL
                AND status IN ('reserved', 'waiting', 'called', 'serving')
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};
