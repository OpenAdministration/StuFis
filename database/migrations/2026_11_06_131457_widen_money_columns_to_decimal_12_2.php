<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Money columns are decimal(12, 2) throughout (the legacy ones since change_float2decimal); these
 * two were left at (10, 2), capping a budget line or a bank saldo at 99.999.999,99 €. Widening
 * is lossless. The legacy HHP views over budget_item (haushaltstitel …) pick the type up on their own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('budget_item', static function (Blueprint $table): void {
            $table->decimal('value', 12, 2)->default(0)->change();
        });

        Schema::table('konto', static function (Blueprint $table): void {
            $table->decimal('saldo', 12, 2)->change();
        });
    }

    /** Fails if a value no longer fits (10, 2) — the data can't be narrowed back without loss. */
    public function down(): void
    {
        Schema::table('budget_item', static function (Blueprint $table): void {
            $table->decimal('value', 10, 2)->default(0)->change();
        });

        Schema::table('konto', static function (Blueprint $table): void {
            $table->decimal('saldo', 10, 2)->change();
        });
    }
};
