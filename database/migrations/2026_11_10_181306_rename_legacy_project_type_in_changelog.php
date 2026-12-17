<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The project models moved from App\Models\Legacy to App\Models. LogModelChange stores the
 * model's class name in changelog.type, so older rows are renamed to keep the log uniform.
 */
return new class extends Migration
{
    private const array RENAMED = [
        'App\\Models\\Legacy\\Project' => 'App\\Models\\Project',
        'App\\Models\\Legacy\\ProjectPost' => 'App\\Models\\ProjectPost',
    ];

    public function up(): void
    {
        foreach (self::RENAMED as $old => $new) {
            DB::table('changelog')->where('type', $old)->update(['type' => $new]);
        }
    }

    public function down(): void
    {
        foreach (self::RENAMED as $old => $new) {
            DB::table('changelog')->where('type', $new)->update(['type' => $old]);
        }
    }
};
