<ul class="admin-account-cards" role="list" aria-label="All users">
    @forelse($rows as $row)
        <li class="admin-account-card">
            <div class="admin-account-card-heading">
                <h3>{{ $row->name }}</h3>
                <span @class(['admin-account-status', 'admin-account-status-active' => $row->account_status === 'active'])>
                    {{ ucfirst($row->account_status ?? 'Unknown') }}
                </span>
            </div>
            <p class="admin-account-email">{{ $row->email }}</p>

            <dl class="admin-account-metrics">
                <div><dt>Plan</dt><dd>{{ $row->plan ?? 'Free' }}</dd></div>
                <div><dt>Subscription credits</dt><dd>{{ $row->subscription_credits ?? '—' }}</dd></div>
                <div><dt>Welcome credits</dt><dd>{{ $row->welcome_credits ?? '—' }}</dd></div>
                <div><dt>Top-up credits</dt><dd>{{ $row->topup_credits ?? '—' }}</dd></div>
                <div><dt>Receipts</dt><dd>@include('admin.partials.user-receipts-link')</dd></div>
            </dl>

            <div class="admin-account-card-footer">
                <dl>
                    <dt>Last activity</dt>
                    <dd>{{ $row->last_activity ? \Carbon\CarbonImmutable::createFromTimestamp((int) $row->last_activity, config('app.timezone'))->format('d M Y H:i T') : '—' }}</dd>
                </dl>
                <a class="admin-primary-button admin-account-view" href="{{ route('admin.users.show', $row->id) }}" aria-label="View {{ $row->name }}">View</a>
            </div>
        </li>
    @empty
        <li>No records yet.</li>
    @endforelse
</ul>
