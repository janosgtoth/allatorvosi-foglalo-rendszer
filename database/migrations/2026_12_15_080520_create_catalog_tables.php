<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Szolgáltatásmenü (MUSZAKI-TERV 2.): önhivatkozó kategóriafa, szolgáltatások, jogosult munkatársak.
 * A kategória és a szolgáltatás sort_order értéke ugyanazon a szülőn belül közös sorrendet ad.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->string('name');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->integer('duration_min');
            $table->enum('visibility', ['public', 'internal']);
            $table->enum('approval_mode', ['manual', 'auto']);
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestampTz('archived_at')->nullable();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE services ADD CONSTRAINT services_positive_duration CHECK (duration_min > 0)');

        // Pozitív engedélyező lista: egy új szolgáltatás alapból senkinél sem foglalható.
        Schema::create('service_staff', function (Blueprint $table) {
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->primary(['service_id', 'staff_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_staff');
        Schema::dropIfExists('services');
        Schema::dropIfExists('categories');
    }
};
