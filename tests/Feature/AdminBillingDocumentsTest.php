<?php

namespace Tests\Feature;

use App\Models\BillingPayment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Billing\BillingRecords;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminBillingDocumentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_preview_can_open_document_lists(): void
    {
        config(['app.env' => 'local', 'admin.dashboard_preview_without_2fa' => true]);
        $this->actingAs(User::factory()->superAdmin()->create(), 'admin');

        foreach (['invoices', 'receipts', 'credit-notes'] as $type) {
            $this->get(route('admin.billing.documents.index', $type))->assertOk();
        }
        $this->get(route('admin.billing.documents.download', ['receipts', 1]))->assertRedirect(route('admin.2fa.challenge'));
    }

    public function test_billing_documents_and_customer_receipts_use_verified_records(): void
    {
        $this->seed(SubscriptionPlanSeeder::class);
        $customer = User::factory()->create();
        $other = User::factory()->create();
        $paid = $this->payment($customer);
        $refund = $this->payment($customer, 'Refunded');
        $dispute = $this->payment($other, 'Disputed');
        $sandbox = $this->payment($customer, 'Paid', 'test');

        $index = fn (string $type) => route('admin.billing.documents.index', $type);
        $download = fn (string $type, BillingPayment $payment) => route('admin.billing.documents.download', [$type, $payment->id]);
        $profile = route('admin.users.show', ['user' => $customer->id, 'tab' => 'receipts']);

        $this->get($index('receipts'))->assertRedirect(route('admin.login'));
        $this->actingAs($customer)->get($download('receipts', $paid))->assertForbidden();

        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin, 'admin')->get($index('receipts'))->assertRedirect(route('admin.2fa.challenge'));
        $this->withSession(['admin_2fa_verified_at' => now()->timestamp]);
        $this->withoutExceptionHandling();
        $this->get(route('admin.section', 'accounts'))->assertOk()->assertSee('<th>Receipts</th>', false)
            ->assertSee($profile)->assertViewHas('rows', fn ($rows) => (int) $rows->firstWhere('id', $customer->id)->receipts === 2);
        $this->get($profile)->assertOk()->assertSee('ATS-'.$paid->id)->assertSee('ATS-'.$refund->id)
            ->assertDontSee('ATS-'.$dispute->id)->assertDontSee('ATS-'.$sandbox->id);
        $this->get($index('receipts'))->assertOk()->assertSee('ATS-'.$dispute->id)->assertDontSee('ATS-'.$sandbox->id);
        $this->get($index('invoices'))->assertOk()->assertSee('INV-'.$paid->id)->assertDontSee('INV-'.$sandbox->id);
        $this->get($index('credit-notes'))->assertOk()->assertSee('CN-'.$refund->id)->assertDontSee('CN-'.$dispute->id);
        $this->get($download('receipts', $paid))->assertOk()->assertDownload('ATS-'.$paid->id.'.pdf');
        $this->get($download('invoices', $paid))->assertOk()->assertDownload('INV-'.$paid->id.'.pdf');
        $this->get($download('credit-notes', $refund))->assertOk()->assertDownload('CN-'.$refund->id.'.pdf');
        $this->withExceptionHandling();
        $this->get($download('credit-notes', $dispute))->assertNotFound();
        $this->get($index('unknown'))->assertNotFound();
    }

    private function payment(User $customer, string $providerStatus = 'Paid', string $mode = 'live'): BillingPayment
    {
        $plan = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();
        $payment = BillingPayment::create([
            'reference' => (string) Str::uuid(),
            'user_id' => $customer->id,
            'subscription_plan_id' => $plan->id,
            'provider' => 'paynow',
            'mode' => $mode,
            'amount_cents' => $plan->price_cents,
            'currency' => 'USD',
            'billing_interval' => $plan->billing_interval,
            'status' => 'paid',
            'provider_status' => 'Paid',
            'paid_at' => now(),
            'verified_at' => now(),
        ]);
        app(BillingRecords::class)->record($payment);

        if ($providerStatus !== 'Paid') {
            $payment->update(['status' => 'reversed', 'provider_status' => $providerStatus]);
        }

        return $payment;
    }
}
