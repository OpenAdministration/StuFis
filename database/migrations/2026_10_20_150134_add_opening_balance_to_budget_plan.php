<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OP#652/OP#653: a plan's Anfangsbestand. The estimate is entered while drafting; the accounts
 * picked here replace it with their real balance at the fiscal year's start once the fiscal year
 * has begun. See App\Support\Budget\OpeningBalance.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('budget_plan', static function (Blueprint $table): void {
            $table->decimal('estimated_opening_balance', 12, 2)->nullable()->after('justification');
        });

        Schema::create('budget_plan_bank_account', static function (Blueprint $table): void {
            $table->foreignId('budget_plan_id')->constrained('budget_plan')->cascadeOnDelete();
            // konto_type.id is a signed int (legacy schema) — a foreignId() would not match it
            $table->integer('konto_type_id');
            $table->foreign('konto_type_id')->references('id')->on('konto_type')->cascadeOnDelete();
            $table->primary(['budget_plan_id', 'konto_type_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_plan_bank_account');

        Schema::table('budget_plan', static function (Blueprint $table): void {
            $table->dropColumn('estimated_opening_balance');
        });
    }
};
