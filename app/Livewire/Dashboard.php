<?php

namespace App\Livewire;

use App\Models\BillingPayment;
use Livewire\Component;

class Dashboard extends Component
{
    public function render()
    {
        $checkout = null;
        if ($reference = session(BillingPayment::SESSION_CHECKOUT_REFERENCE)) {
            $checkout = BillingPayment::where('reference', $reference)->where('user_id', auth()->id())
                ->where('provider', 'paynow')->where('mode', 'live')->whereIn('status', ['pending', 'paid'])->first();

            if ($checkout?->status !== 'pending') {
                session()->forget(BillingPayment::SESSION_CHECKOUT_REFERENCE);
            }
        }

        return view('livewire.dashboard', compact('checkout'));
    }
}
