<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A sorszámkiadó kézi szüneteltetése és a tableten mutatott tájékoztató (ATVETEL 05/07).
     */
    public function up(): void
    {
        Schema::table('clinic_settings', function (Blueprint $table) {
            $table->boolean('kiosk_issuing_paused')->default(false);
            $table->string('kiosk_paused_message', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clinic_settings', function (Blueprint $table) {
            $table->dropColumn(['kiosk_issuing_paused', 'kiosk_paused_message']);
        });
    }
};
