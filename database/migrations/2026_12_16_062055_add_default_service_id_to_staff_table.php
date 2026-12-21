<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Az orvos alapértelmezett vizittípusa a kézi foglaláshoz (Admin › Fiókok). Üresen a Szolgáltatások sorrendjének első
 * foglalható típusa van kiválasztva. Idegen kulcs nélkül: a demó visszaállítása CASCADE nélkül üríti a services táblát
 * (DemoResetCommand), és ezt egy rá hivatkozó kulcs megakasztaná. A kliens csak a kínálatban lévő azonosítót veszi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->unsignedBigInteger('default_service_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->dropColumn('default_service_id');
        });
    }
};
