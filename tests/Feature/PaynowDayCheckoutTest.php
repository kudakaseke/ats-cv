<?php

namespace Tests\Feature;

use App\Models\BillingPayment;
use App\Models\User;
use App\Services\AiCreditService;
use App\Services\Billing\PaymentService;
use App\Models\SubscriptionPlan;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaynowDayCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private function signed(array $fields, string $key): string
    {
        $fields['hash'] = strtoupper(hash('sha512', implode('', $fields).$key));

        return http_build_query($fields);
    }

    public function test_live_one_day_checkout_uses_the_live_integration_and_credits_the_account_once(): void
    {
        $this->seed(SubscriptionPlanSeeder::class);
        app()->instance('env', 'production');
        config([
            'app.env' => 'production',
            'billing.paynow.enabled' => true,
            'billing.paynow.mode' => 'live',
            'billing.paynow.live_currency_confirmed' => true,
            'billing.paynow.day_checkout_enabled' => true,
            'billing.paynow.integration_id' => 'live-92',
            'billing.paynow.integration_key' => 'live-key',
            'billing.paynow.callback_url' => 'https://checkout.example.test',
            'billing.paynow.return_url' => 'https://checkout.example.test',
            'billing.paynow.day_site.integration_id' => 'day-sandbox-id',
            'billing.paynow.day_site.integration_key' => 'day-sandbox-key',
            'billing.paynow.day_site.callback_url' => 'https://sandbox.example.test',
        ]);
        $user = User::factory()->create();
        $checkoutUrl = 'https://www.paynow.co.zw/Payment/day';
        $pollUrl = 'https://www.paynow.co.zw/interface/checkpayment?guid=live-day';
        Http::fake([
            'https://www.paynow.co.zw/interface/initiatetransaction' => Http::response($this->signed([
                'status' => 'Ok', 'browserurl' => $checkoutUrl, 'pollurl' => $pollUrl,
            ], 'live-key')),
            $pollUrl => fn () => Http::response($this->signed([
                'reference' => BillingPayment::sole()->reference, 'amount' => '0.10',
                'paynowreference' => 'LIVEDAY', 'status' => 'Paid',
            ], 'live-key')),
        ]);

        $this->actingAs($user)->withSession(['_token' => 'live-day-token'])
            ->post('/billing/paynow/day-test', ['billing_consent' => 1, '_token' => 'live-day-token'])->assertRedirect($checkoutUrl);
        $payment = BillingPayment::sole();
        $this->assertSame($user->id, $payment->user_id);
        $this->assertSame('live', $payment->mode);
        $this->assertSame(10, $payment->amount_cents);
        $this->assertDatabaseCount('subscriptions', 0);
        Http::assertSent(fn ($request) => $request['id'] === 'live-92' && $request['amount'] === '0.10'
            && $request['authemail'] === $user->email
            && $request['returnurl'] === 'https://checkout.example.test/billing/paynow/return/'.$payment->reference
            && $request['resulturl'] === 'https://checkout.example.test/billing/paynow/notify/'.$payment->reference);

        config(['billing.paynow.day_checkout_enabled' => false]);
        $return = route('billing.paynow.return', $payment->reference);
        $this->get($return)->assertRedirect(route('dashboard'))->assertSessionHas('payment_success');
        $this->get($return)->assertRedirect(route('dashboard'));
        $this->assertSame('paid', $payment->fresh()->status);
        $period = $user->subscriptions()->sole();
        $this->assertTrue($period->ends_at->equalTo($period->starts_at->copy()->addDay()));
        $wallet = app(AiCreditService::class)->wallet($user);
        $this->assertSame(15, $wallet['subscription_credits']);
        $this->assertSame(30, $wallet['credits']);
        $this->artisan('billing:maintain')->assertSuccessful();
        $this->assertDatabaseCount('billing_messages', 1);
        $this->assertDatabaseMissing('billing_messages', ['event_key' => 'subscription:'.$period->id.':renewal']);
        $this->get(route('billing.receipt', $payment->reference))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_disabling_the_live_test_offer_hides_it_and_blocks_new_checkouts(): void
    {
        $this->seed(SubscriptionPlanSeeder::class);
        app()->instance('env', 'production');
        config([
            'billing.paynow.enabled' => true,
            'billing.paynow.mode' => 'live',
            'billing.paynow.live_currency_confirmed' => true,
            'billing.paynow.day_checkout_enabled' => false,
            'billing.paynow.integration_id' => 'fixture-id',
            'billing.paynow.integration_key' => 'fixture-key',
        ]);
        Http::fake();
        $user = User::factory()->create();
        $dayUrl = route('subscription.payment-methods', 'day-test');
        $this->actingAs($user)->withSession(['_token' => 'fixture-token']);

        $this->get('/subscription')->assertOk()->assertDontSee($dayUrl)->assertDontSee('Choose test plan');
        $this->get($dayUrl)->assertNotFound();
        $this->post('/billing/paynow/day-test', ['billing_consent' => 1, '_token' => 'fixture-token'])->assertNotFound();
        $this->assertDatabaseCount('billing_payments', 0);
        foreach (['monthly', 'pro', 'annual'] as $plan) {
            $this->get(route('subscription.payment-methods', $plan))->assertOk()
                ->assertSee('action="'.route('billing.start', ['provider' => 'paynow', 'plan' => $plan]).'"', false)
                ->assertSee('with Paynow');
        }

        $plan = SubscriptionPlan::create(['slug' => 'day-test', 'name' => 'One-day test', 'price_cents' => 10,
            'currency' => 'USD', 'billing_interval' => 'daily', 'is_active' => false, 'features' => []]);
        $payment = BillingPayment::create(['reference' => (string) \Illuminate\Support\Str::uuid(), 'user_id' => $user->id,
            'subscription_plan_id' => $plan->id, 'provider' => 'paynow', 'mode' => 'live', 'currency' => 'USD',
            'amount_cents' => 10, 'billing_interval' => 'daily', 'credits' => 15, 'status' => 'failed']);
        $this->get(route('billing.show', $payment->reference))->assertOk()->assertDontSee($dayUrl)
            ->assertSee('href="'.route('subscription').'">Retry payment', false);
        Http::assertNothingSent();
    }

    public function test_unpaid_cancelled_and_awaiting_delivery_do_not_grant_day_credits(): void
    {
        app()->instance('env', 'local');
        config(['app.env' => 'local', 'billing.paynow.mode' => 'test', 'billing.paynow.local_test_credits' => true,
            'billing.paynow.day_site.integration_id' => 'day-id', 'billing.paynow.day_site.integration_key' => 'day-key']);
        $this->seed(SubscriptionPlanSeeder::class);
        $plan = SubscriptionPlan::create(['slug' => 'day-test', 'name' => 'One-day test', 'price_cents' => 10,
            'currency' => 'USD', 'billing_interval' => 'daily', 'is_active' => false, 'features' => []]);
        foreach (['Created' => 'pending', 'Cancelled' => 'cancelled', 'Awaiting Delivery' => 'pending'] as $providerStatus => $expected) {
            $payment = BillingPayment::create(['reference' => (string) \Illuminate\Support\Str::uuid(), 'user_id' => User::factory()->create()->id,
                'subscription_plan_id' => $plan->id, 'provider' => 'paynow', 'mode' => 'test', 'currency' => 'USD',
                'amount_cents' => 10, 'billing_interval' => 'daily', 'credits' => 15,
                'poll_url' => 'https://www.paynow.co.zw/interface/checkpayment?guid=day']);
            $responses[] = $this->signed(['reference' => $payment->reference, 'amount' => '0.10',
                'paynowreference' => 'DAY'.$payment->id, 'status' => $providerStatus], 'day-key');
            $payments[] = [$payment, $expected];
        }
        $sequence = Http::sequence();
        foreach ($responses as $response) {
            $sequence->push($response);
        }
        Http::fake(['*' => $sequence]);
        foreach ($payments as [$payment, $expected]) {
            app(PaymentService::class)->refresh($payment);
            $this->assertSame($expected, $payment->fresh()->status);
        }
        $this->assertDatabaseCount('subscriptions', 0);
        $this->assertDatabaseMissing('ai_credit_transactions', ['type' => 'subscription_allocation']);
    }

    public function test_day_checkout_uses_its_own_key_and_grants_once_only_after_verification(): void
    {
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        app()->instance('env', 'local');
        config(['app.env' => 'local', 'billing.paynow.enabled' => true, 'billing.paynow.mode' => 'test',
            'billing.paynow.local_test_credits' => true, 'billing.paynow.integration_id' => 'other-id',
            'billing.paynow.integration_key' => 'other-key', 'billing.paynow.day_site.integration_id' => 'day-id',
            'billing.paynow.day_site.integration_key' => 'day-key', 'billing.paynow.day_site.test_email' => 'merchant@example.com',
            'billing.paynow.day_site.callback_url' => 'https://callbacks.example.com', 'performance.queue_payment_checks' => false]);
        $this->seed(SubscriptionPlanSeeder::class);
        $user = User::factory()->create();
        Http::fake(function ($request) {
            if (str_contains($request->url(), 'initiatetransaction')) {
                return Http::response($this->signed(['status' => 'Ok', 'browserurl' => 'https://www.paynow.co.zw/Payment/test',
                    'pollurl' => 'https://www.paynow.co.zw/interface/checkpayment?guid=day'], 'day-key'));
            }

            return Http::response($this->signed(['reference' => BillingPayment::sole()->reference, 'amount' => '0.10',
                'paynowreference' => 'DAY123', 'status' => 'Paid'], 'day-key'));
        });
        $checkoutPage = '/subscription/day-test/payment-method';
        $this->actingAs($user)->from($checkoutPage)->post('/billing/paynow/day-test')
            ->assertRedirect($checkoutPage)->assertSessionHasErrors('billing_consent');
        $this->get($checkoutPage)->assertSee('Agree to the Terms and Refund Policy to continue to Paynow.');
        $this->assertDatabaseCount('billing_payments', 0);
        Http::assertNothingSent();

        $this->post('/billing/paynow/day-test', ['billing_consent' => 1])->assertRedirect('https://www.paynow.co.zw/Payment/test');
        $payment = BillingPayment::sole();
        $this->assertSame(10, $payment->amount_cents);
        $this->assertDatabaseCount('subscriptions', 0);
        Http::assertSent(fn ($request) => $request['id'] === 'day-id' && $request['amount'] === '0.10'
            && $request['resulturl'] === 'https://callbacks.example.com/billing/paynow/notify/'.$payment->reference
            && parse_url($request['returnurl'], PHP_URL_PATH) === '/billing/paynow/return/'.$payment->reference);
        Http::assertSent(function ($request) {
            $fields = $request->data();
            $order = ['id', 'reference', 'amount', 'additionalinfo', 'returnurl', 'resulturl', 'authemail', 'merchanttrace', 'status'];
            $this->assertSame([...$order, 'hash'], array_keys($fields));
            $this->assertSame('merchant@example.com', $fields['authemail']);
            $this->assertStringContainsString('authemail=merchant%40example.com', $request->body());
            $values = array_map(fn ($field) => $fields[$field], $order);
            $this->assertSame(strtoupper(hash('sha512', implode('', $values).'day-key')), $fields['hash']);

            return true;
        });
        $payload = ['reference' => $payment->reference, 'amount' => '0.10', 'paynowreference' => 'DAY123', 'status' => 'Paid'];
        $this->call('POST', '/billing/paynow/notify/'.$payment->reference, [], [], [], [], $this->signed($payload, 'other-key'))->assertBadRequest();
        $this->assertDatabaseCount('subscriptions', 0);
        $body = $this->signed($payload, 'day-key');
        $this->call('POST', '/billing/paynow/notify/'.$payment->reference, [], [], [], [], $body.'&STATUS=Paid')->assertBadRequest();
        $this->assertDatabaseCount('subscriptions', 0);
        $this->call('POST', '/billing/paynow/notify/'.$payment->reference, [], [], [], [], $body)->assertOk();
        $this->call('POST', '/billing/paynow/notify/'.$payment->reference, [], [], [], [], $body)->assertOk();
        $this->assertDatabaseCount('subscriptions', 1);
        $period = $user->subscriptions()->sole();
        $this->assertTrue($period->ends_at->equalTo($period->starts_at->copy()->addDay()));
        $this->assertSame(15, app(AiCreditService::class)->wallet($user)['subscription_credits']);
        $this->assertSame('test_paid', $payment->fresh()->status);
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true, 'role' => 'super_admin', 'account_status' => 'active'])->save();
        $this->actingAs($admin, 'admin')->withSession(['admin_2fa_verified_at' => now()->timestamp])
            ->get(route('admin.users.payments', $user->id))->assertOk()->assertSee($payment->reference)->assertSee('USD 0.10');
    }
}
