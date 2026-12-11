<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Test mode starts On: store it as a real row so the Settings page and the code agree. An
     * existing value is never overwritten.
     */
    public function up(): void
    {
        DB::table('settings')->insertOrIgnore([
            'key' => 'test_mode',
            'value' => '1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Remove the row again, so test mode falls back to Off.
     */
    public function down(): void
    {
        DB::table('settings')->where('key', 'test_mode')->delete();
    }
};
