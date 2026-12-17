<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A tax budget's plan is its budget_item's plan (OP#673). The separate `plan_id` copy would have to
 * follow every re-homing of the item an amendment does on apply/revert; without it the tax link
 * moves with its budget on its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tax_budget', static function (Blueprint $table): void {
            $table->dropForeign(['plan_id']);
            $table->dropColumn('plan_id');
        });
    }

    public function down(): void
    {
        Schema::table('tax_budget', static function (Blueprint $table): void {
            $table->unsignedBigInteger('plan_id')->nullable()->after('id');
        });

        $prefix = DB::getTablePrefix();
        DB::statement("UPDATE {$prefix}tax_budget t JOIN {$prefix}budget_item i ON i.id = t.budget_id SET t.plan_id = i.budget_plan_id");

        Schema::table('tax_budget', static function (Blueprint $table): void {
            $table->unsignedBigInteger('plan_id')->nullable(false)->change();
            $table->foreign('plan_id')->references('id')->on('budget_plan');
        });
    }
};
