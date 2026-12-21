<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A foglalás beküldési kulcsa (ATVETEL 03 spec, E5): az ismételt beküldés ugyanazt a vizitet adja, új írás nélkül.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->uuid('request_key')->nullable()->unique();
            // A beküldött törzs SHA-256-ja (hex): azonos kulcs eltérő törzzsel elutasítandó.
            $table->char('request_fingerprint', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn(['request_key', 'request_fingerprint']);
        });
    }
};
