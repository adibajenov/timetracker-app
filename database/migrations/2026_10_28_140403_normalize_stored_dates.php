<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        DB::statement('update time_entries set date = substr(date, 1, 10)');
        DB::statement('update month_approvals set month = substr(month, 1, 10)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
