<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A munkatárs alapértelmezett célállomása a behíváshoz (ATVETEL 05/08, K3). Üresen a kijelző csak a kódot mutatja.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->string('default_destination', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->dropColumn('default_destination');
        });
    }
};
