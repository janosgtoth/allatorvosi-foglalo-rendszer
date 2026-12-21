<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Beosztás (spec ATVETEL 02, „Műszaki döntések”): heti nyitvatartás, heti műszakszabály, dátumos bejegyzések
 * és sávok egy táblában, valamint a rendelő egysoros beállításai. Minden dátum és idő budapesti helyi érték
 * (date, time), az átváltás a feloldóban történik. Éles alapérték nincs: üres nyitvatartás = zárva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opening_hours', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('weekday')->unique();
            $table->time('start_time');
            $table->time('end_time');
            $table->timestamps();
        });

        DB::statement('ALTER TABLE opening_hours ADD CONSTRAINT opening_hours_weekday CHECK (weekday BETWEEN 1 AND 7)');
        DB::statement('ALTER TABLE opening_hours ADD CONSTRAINT opening_hours_time_order CHECK (end_time > start_time)');

        Schema::create('shift_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->unsignedSmallInteger('weekday');
            $table->enum('parity', ['every', 'odd', 'even']);
            $table->time('start_time');
            $table->time('end_time');
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->timestamps();

            $table->index(['staff_id', 'weekday']);
        });

        DB::statement('ALTER TABLE shift_rules ADD CONSTRAINT shift_rules_weekday CHECK (weekday BETWEEN 1 AND 7)');
        DB::statement('ALTER TABLE shift_rules ADD CONSTRAINT shift_rules_time_order CHECK (end_time > start_time)');
        DB::statement('ALTER TABLE shift_rules ADD CONSTRAINT shift_rules_validity_order CHECK (valid_until >= valid_from)');

        Schema::create('schedule_blocks', function (Blueprint $table) {
            $table->id();
            $table->enum('kind', [
                'opening_override', 'shift_override', 'break', 'leave', 'closure', 'online_window', 'internal_window',
            ]);
            $table->foreignId('staff_id')->nullable()->constrained('staff')->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->boolean('recurring')->default(false);
            $table->date('recurring_until')->nullable();
            $table->foreignId('target_category_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->foreignId('target_service_id')->nullable()->constrained('services')->restrictOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['staff_id', 'starts_on']);
        });

        foreach ([
            // A szabadság és a zárás egész napos (ends_on az utolsó nap); a többi egy napon belüli időszak.
            'schedule_blocks_time_shape' => "CASE WHEN kind IN ('leave', 'closure')
                THEN start_time IS NULL AND end_time IS NULL AND ends_on >= starts_on
                ELSE start_time IS NOT NULL AND end_time IS NOT NULL AND end_time > start_time AND ends_on = starts_on END",
            // Munkatárshoz kötött, csak a teljes rendelőé, vagy (a szünet) bármelyik.
            'schedule_blocks_scope' => "CASE
                WHEN kind IN ('leave', 'shift_override', 'online_window', 'internal_window') THEN staff_id IS NOT NULL
                WHEN kind IN ('closure', 'opening_override') THEN staff_id IS NULL
                ELSE TRUE END",
            'schedule_blocks_recurrence' => "(NOT recurring OR kind IN ('break', 'online_window', 'internal_window'))
                AND (recurring_until IS NULL OR (recurring AND recurring_until >= starts_on))",
            // A belső sávnak pontosan egy célja van (kategória vagy szolgáltatás), más típusnak egy sem.
            'schedule_blocks_target' => "num_nonnulls(target_category_id, target_service_id)
                = CASE WHEN kind = 'internal_window' THEN 1 ELSE 0 END",
            // Tervezet (közzététel nélkül) csak sáv lehet (K6).
            'schedule_blocks_published' => "published_at IS NOT NULL OR kind IN ('online_window', 'internal_window')",
        ] as $name => $check) {
            DB::statement("ALTER TABLE schedule_blocks ADD CONSTRAINT {$name} CHECK ({$check})");
        }

        Schema::create('clinic_settings', function (Blueprint $table) {
            $table->id();
            $table->enum('week_parity_mode', ['iso', 'anchored'])->default('iso');
            $table->date('week_parity_anchor')->nullable();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE clinic_settings ADD CONSTRAINT clinic_settings_single_row CHECK (id = 1)');
        DB::statement("ALTER TABLE clinic_settings ADD CONSTRAINT clinic_settings_parity_anchor CHECK (
            (week_parity_anchor IS NULL OR EXTRACT(ISODOW FROM week_parity_anchor) = 1)
            AND (week_parity_mode = 'iso' OR week_parity_anchor IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('clinic_settings');
        Schema::dropIfExists('schedule_blocks');
        Schema::dropIfExists('shift_rules');
        Schema::dropIfExists('opening_hours');
    }
};
