<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rendelők választható célállomásként (felhasználói döntés, 2026-12-16): az orvos alapértelmezett rendelője és a heti
 * műszak rendelője. A szabadszöveges staff.default_destination értékeiből rendelő lesz, majd az oszlop megszűnik.
 * A rooms nincs a demó-visszaállítás TRUNCATE-listáján, ezért a rá mutató idegen kulcs ott nem akadály.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40)->unique();
            $table->timestamps();
        });

        Schema::table('staff', function (Blueprint $table) {
            $table->foreignId('default_room_id')->nullable()->constrained('rooms')->nullOnDelete();
        });

        Schema::table('shift_rules', function (Blueprint $table) {
            $table->foreignId('room_id')->nullable()->constrained('rooms')->nullOnDelete();
        });

        $now = now();
        $names = DB::table('staff')->whereNotNull('default_destination')->pluck('default_destination')
            ->map(fn (string $name): string => trim($name))->filter()->unique();

        foreach ($names as $name) {
            DB::table('rooms')->insert(['name' => $name, 'created_at' => $now, 'updated_at' => $now]);
        }

        DB::statement('UPDATE staff SET default_room_id = rooms.id FROM rooms WHERE rooms.name = TRIM(staff.default_destination)');

        Schema::table('staff', function (Blueprint $table) {
            $table->dropColumn('default_destination');
        });
    }

    public function down(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->string('default_destination', 40)->nullable();
        });

        DB::statement('UPDATE staff SET default_destination = rooms.name FROM rooms WHERE rooms.id = staff.default_room_id');

        Schema::table('shift_rules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('room_id');
        });

        Schema::table('staff', function (Blueprint $table) {
            $table->dropConstrainedForeignId('default_room_id');
        });

        Schema::dropIfExists('rooms');
    }
};
