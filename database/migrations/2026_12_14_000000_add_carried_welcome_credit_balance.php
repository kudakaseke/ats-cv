<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('ai_wallets', 'welcome_credits')) {
            Schema::table('ai_wallets', fn (Blueprint $table) => $table->unsignedInteger('welcome_credits')->default(0));
        }
        if (! Schema::hasColumn('ai_operations', 'welcome_spent')) {
            Schema::table('ai_operations', fn (Blueprint $table) => $table->unsignedInteger('welcome_spent')->default(0));
        }
        if (! Schema::hasColumn('ai_credit_transactions', 'welcome_delta')) {
            Schema::table('ai_credit_transactions', fn (Blueprint $table) => $table->integer('welcome_delta')->default(0));
        }
    }

    public function down(): void
    {
        Schema::table('ai_credit_transactions', fn (Blueprint $table) => $table->dropColumn('welcome_delta'));
        Schema::table('ai_operations', fn (Blueprint $table) => $table->dropColumn('welcome_spent'));
        Schema::table('ai_wallets', fn (Blueprint $table) => $table->dropColumn('welcome_credits'));
    }
};
