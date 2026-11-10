<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The project model moved from App\Models\Legacy to App\Models. LogModelChange stores the model's
 * class name in changelog.type, so older project rows are renamed to keep the log uniform.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('changelog')
            ->where('type', 'App\\Models\\Legacy\\Project')
            ->update(['type' => 'App\\Models\\Project']);
    }

    public function down(): void
    {
        DB::table('changelog')
            ->where('type', 'App\\Models\\Project')
            ->update(['type' => 'App\\Models\\Legacy\\Project']);
    }
};
