<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kézi (személyzeti) foglalásnál a „Járt már nálunk?” nem kötelező (felhasználói döntés, 2026-12-16): null = nincs megadva.
 * A new_pet_needs_species kényszer null mellett is teljesül, így marad.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_details', function (Blueprint $table) {
            $table->boolean('returning')->nullable()->change();
        });
    }

    public function down(): void
    {
        // A megadatlan választ visszatérőnek veszi: így a fajkényszer sem sérül.
        DB::table('booking_details')->whereNull('returning')->update(['returning' => true]);

        Schema::table('booking_details', function (Blueprint $table) {
            $table->boolean('returning')->nullable(false)->change();
        });
    }
};
