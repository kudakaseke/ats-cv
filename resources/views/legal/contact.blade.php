<x-public-layout title="Contact Support">
<article class="reference-container ats-guide policy-document">
<header class="ats-guide-intro"><span class="reference-eyebrow">QUESTIONS? WE CAN HELP.</span><h1>Contact support</h1><p>Get help with <strong>atscvdetector.com</strong> through our support email below.</p><p>For account help, CV tools, privacy requests, refund questions or complaints, email <a href="mailto:info@atscvdetector.com">info@atscvdetector.com</a>.</p></header>
@php($organization = app(\App\Services\SiteDiscovery::class)->organization())
<section class="ats-guide-section">
    <h2>Business details</h2>
    @if (isset($organization['telephone']))
        <p>Phone {{ $organization['telephone'] }}</p>
    @endif
    @if (isset($organization['address']))
        <p>{{ implode(', ', \Illuminate\Support\Arr::except($organization['address'], ['@type'])) }}</p>
    @endif
    <p>Follow ATS CV Detector on
        @foreach (config('site-discovery.profiles') as $label => $url)
            <a href="{{ $url }}">{{ $label }}</a>@if ($loop->remaining === 1) and @endif
        @endforeach
    </p>
</section>
<section class="ats-guide-section"><h2>What to include</h2><p>Describe which feature you used and what happened, and include your account email. For payment enquiries, add a transaction reference if available. Send only information needed to investigate. Never send passwords, payment PINs, full card numbers or security codes.</p><p>We aim to acknowledge enquiries within five business days. Complex issues may take longer; we will provide updates. These targets do not replace deadlines required by law.</p></section>
<section class="ats-guide-section"><h2>Your account</h2><p>Update your name and password in <a href="{{ route('profile.edit') }}">your profile</a> or use <a href="{{ route('password.request') }}">password recovery</a>. If Google sign-in prevents password-based deletion, contact support for verified assistance.</p></section>
<section class="ats-guide-section"><h2>Our policies</h2><p>We provide CV building, analysis and document improvement tools. We do not offer job placement or guarantee employment. Available payment methods and their current status are shown when you choose a plan.</p><p>Read our <a href="{{ route('terms') }}">Terms and Conditions</a>, <a href="{{ route('privacy') }}">Privacy Policy</a> and <a href="{{ route('refund') }}">Refund Policy</a>.</p></section>
</article>
</x-public-layout>
