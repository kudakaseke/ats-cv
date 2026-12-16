<x-admin-layout :title="$title">
    <section class="admin-page-heading">
        <div>
            <h1>{{ $title }}</h1>
            <p>{{ match ($type) {
                'invoices' => 'Invoices for verified purchases.',
                'receipts' => 'Receipts issued for completed payments.',
                'credit-notes' => 'Credit notes for refunds confirmed by Paynow.',
            } }}</p>
        </div>
    </section>
    <section class="admin-panel admin-data-panel">
        @include('admin.partials.billing-documents-table', ['showCustomer' => true])
    </section>
</x-admin-layout>
