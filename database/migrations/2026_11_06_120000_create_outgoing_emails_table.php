<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('outgoing_emails', function (Blueprint $table) {
            $table->id();
            $table->string('subject');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('to_email');
            $table->json('cc')->nullable();
            $table->json('bcc')->nullable();
            $table->longText('html_body');
            $table->boolean('sent')->default(false);
            $table->unsignedInteger('error_count')->default(0);
            $table->text('error_details')->nullable();
            $table->timestamps();

            $table->index(['sent', 'error_count']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('outgoing_emails');
    }
};
