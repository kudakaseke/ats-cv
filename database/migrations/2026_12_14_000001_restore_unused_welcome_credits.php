<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('ai_credit_transactions')->where('type', 'welcome')->chunkById(100, function ($grants) {
            foreach ($grants as $grant) {
                DB::transaction(function () use ($grant) {
                    $userId = $grant->user_id;
                    if (! DB::table('users')->where('id', $userId)->lockForUpdate()->first()) {
                        return;
                    }

                    $ledger = DB::table('ai_credit_transactions')->where('user_id', $userId);
                    $replacement = (clone $ledger)->where('id', '>', $grant->id)
                        ->whereIn('type', ['subscription_allocation', 'subscription_upfront'])->min('id');
                    $reference = 'welcome-restored:'.$userId;
                    if (! $replacement || (clone $ledger)->whereIn('reference', [$reference, 'welcome-carried:'.$userId])->exists()) {
                        return;
                    }

                    // The ledger records usage and refunds in order, including
                    // activity in the same second as the first paid allocation.
                    $balance = (clone $ledger)->whereBetween('id', [$grant->id, $replacement - 1])->sum('subscription_delta');
                    DB::table('ai_operations')->where('user_id', $userId)->where('status', 'reserved')
                        ->where('allocation_reference', $grant->reference)->update([
                            'welcome_spent' => DB::raw('welcome_spent + subscription_spent'), 'subscription_spent' => 0,
                        ]);
                    if ($balance <= 0) {
                        return;
                    }

                    $updated = DB::table('ai_wallets')->where('user_id', $userId)->increment('welcome_credits', $balance, ['updated_at' => now()]);
                    if ($updated) {
                        DB::table('ai_credit_transactions')->insert([
                            'user_id' => $userId, 'reference' => $reference, 'type' => 'welcome_restored',
                            'subscription_delta' => 0, 'topup_delta' => 0, 'welcome_delta' => $balance, 'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }
                }, 3);
            }
        });
    }

    public function down(): void
    {
        // Restored credits are ledger entries and may already have been used.
    }
};
