<?php

namespace App\Services\Billing;

use App\Jobs\SendBillingMessage;
use App\Models\BillingPayment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BillingRecords
{
    public const LEGACY_RENEWAL_SUBJECT = 'Subscription renewal reminder';

    public function message(int $user, string $key, string $subject, string $message, bool $queueNow = false): void
    {
        $created = DB::table('billing_messages')->insertOrIgnore(['user_id' => $user, 'event_key' => $key,
            'subject' => $subject, 'message' => $message, 'created_at' => now(), 'updated_at' => now()]);

        if ($created && $queueNow) {
            DB::afterCommit(function () use ($key): void {
                try {
                    $messageId = DB::table('billing_messages')->where('event_key', $key)->value('id');
                    if ($messageId !== null) {
                        SendBillingMessage::dispatch($messageId);
                    }
                } catch (\Throwable) {
                    // Billing maintenance can still dispatch the committed outbox row.
                    Log::warning('Billing email could not be queued immediately.', ['event_key' => $key]);
                }
            });
        }
    }

    public function record(BillingPayment $payment): void
    {
        if ($payment->provider !== 'paynow') {
            return;
        }
        $plan = SubscriptionPlan::findOrFail($payment->subscription_plan_id);
        if ($payment->status === 'paid' && $payment->paid_at) {
            $user = User::findOrFail($payment->user_id);
            $subscription = $payment->subscription_id ? Subscription::find($payment->subscription_id) : null;
            $productName = $payment->kind === 'topup' ? 'AI credit top-up' : $plan->name;
            DB::table('billing_receipts')->insertOrIgnore(['billing_payment_id' => $payment->id,
                'number' => 'ATS-'.$payment->id,
                'details' => json_encode(['business' => config('billing.business_name'), 'address' => config('billing.business_address'),
                    'customer' => $user->name, 'email' => $user->email, 'reference' => $payment->reference,
                    'paynow_reference' => $payment->provider_reference, 'plan' => $productName, 'credits' => $payment->credits,
                    'amount_cents' => $payment->amount_cents, 'currency' => $payment->currency,
                    'paid_at' => $payment->paid_at->toIso8601String(), 'starts_at' => $subscription?->starts_at?->toIso8601String(),
                    'ends_at' => $subscription?->ends_at?->toIso8601String()], JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now()]);
            $amount = $payment->currency.' '.number_format($payment->amount_cents / 100, 2);
            $text = 'We received your payment of '.$amount.'.';
            if ($subscription) {
                $text .= "\n\n".'Your '.$plan->name.' subscription is confirmed from '.$subscription->starts_at->format('j M Y').' to '.$subscription->ends_at->format('j M Y').'. It includes '.number_format($payment->credits).' AI credits.';
                if (! $subscription->credits_granted_upfront && $subscription->starts_at->gt($payment->paid_at)) {
                    $text .= ' Your credits become available when that period starts.';
                }
                $text .= ' Renew when you are ready. Paynow payments are one-time.';
            } else {
                $text .= "\n\n".'Your top-up includes exactly '.$payment->credits.' AI credits.';
            }
            $this->message($user->id, 'payment:'.$payment->id.':paid', 'Your ATS CV Detector payment is confirmed', $text,
                queueNow: $payment->mode === 'live');
        } elseif (in_array($payment->status, ['cancelled', 'failed', 'reversed'], true)) {
            $this->message($payment->user_id, 'payment:'.$payment->id.':'.$payment->status, 'Payment update: '.$payment->status,
                'Payment '.$payment->reference.' is '.$payment->status.'. Provider status: '.$payment->provider_status.'. View your Subscription page for details or contact support.',
                queueNow: $payment->mode === 'live' && $payment->status === 'cancelled' && $payment->verified_at !== null);
        }
    }

    public function renewalReminder(Subscription $subscription, int $availableCredits): void
    {
        $key = 'subscription:'.$subscription->id.':renewal';
        $subject = 'Your ATS CV Detector plan ends soon';
        $creditLabel = $availableCredits === 1 ? 'credit' : 'credits';
        $text = 'Your '.$subscription->plan->name.' plan ends on '.$subscription->ends_at->format('j M Y').'. You have '.number_format($availableCredits).' AI '.$creditLabel.' available.'
            ."\n\n".'You can renew from your Subscription page. Paynow payments are one-time.';

        // Update an earlier reminder only if it was still waiting to be sent.
        DB::table('billing_messages')->where('event_key', $key)->where('subject', self::LEGACY_RENEWAL_SUBJECT)->whereNull('sent_at')
            ->update(['subject' => $subject, 'message' => $text, 'next_attempt_at' => null, 'updated_at' => now()]);
        $this->message($subscription->user_id, $key, $subject, $text);
    }
}
