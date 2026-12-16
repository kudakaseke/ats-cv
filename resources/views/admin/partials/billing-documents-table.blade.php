@php
    $creditNote = $type === 'credit-notes';
@endphp
<div class="admin-table-wrap">
    <table class="admin-table">
        <thead>
            <tr>
                <th scope="col">Document number</th>
                @if($showCustomer)<th scope="col">Customer</th>@endif
                <th scope="col">Description</th>
                <th scope="col">{{ $creditNote ? 'Refund last verified' : 'Date paid' }}</th>
                <th scope="col">{{ $creditNote ? 'Amount credited' : 'Amount' }}</th>
                <th scope="col">Status</th>
                <th scope="col">PDF</th>
            </tr>
        </thead>
        <tbody>
            @forelse($documents as $document)
                @php
                    $details = json_decode($document->details, true) ?? [];
                    $number = \App\Services\Billing\BillingDocuments::number($type, $document->id, $document->number);
                    $date = $creditNote ? $document->verified_at : ($details['paid_at'] ?? $document->paid_at);
                @endphp
                <tr>
                    <td>{{ $number }}</td>
                    @if($showCustomer)
                        <td><a href="{{ route('admin.users.show', ['user' => $document->user_id, 'tab' => 'receipts']) }}">{{ $details['customer'] ?? 'User #'.$document->user_id }}</a></td>
                    @endif
                    <td>{{ $details['plan'] ?? '—' }}</td>
                    <td>{{ $date ? \Carbon\CarbonImmutable::parse($date)->setTimezone(config('app.timezone'))->format('d M Y') : '—' }}</td>
                    <td>{{ $details['currency'] ?? $document->currency }} {{ number_format(($details['amount_cents'] ?? $document->amount_cents) / 100, 2) }}</td>
                    <td>{{ $creditNote ? 'Refunded' : ucfirst($document->status) }}</td>
                    <td><a href="{{ route('admin.billing.documents.download', ['type' => $type, 'payment' => $document->id]) }}" aria-label="Download {{ $number }} PDF">Download</a></td>
                </tr>
            @empty
                <tr><td colspan="{{ $showCustomer ? 7 : 6 }}">No {{ strtolower(\App\Services\Billing\BillingDocuments::TITLES[$type]) }} recorded.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
{{ $documents->links() }}
