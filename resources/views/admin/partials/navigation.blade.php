<nav class="admin-nav-list" aria-label="Super admin navigation">
    <h2 class="admin-sidebar-label">Overview</h2>
    <a href="{{ route('admin.dashboard') }}" @class(['admin-nav-link', 'active' => request()->routeIs('admin.dashboard')])><x-icon name="chart-no-axes-combined" /><span><b>Overview</b></span></a>
    <div class="admin-nav-section-label admin-nav-analytics">Analytics</div>
    <a href="{{ route('admin.section','users') }}" @class(['admin-nav-link', 'active' => request()->routeIs('admin.section') && request()->route('section') === 'users'])><x-icon name="users-round" /><span><b>Users</b></span></a>
    <a href="{{ route('admin.section','revenue') }}" @class(['admin-nav-link', 'active' => request()->route('section') === 'revenue' || request()->routeIs('admin.billing', 'admin.billing.reconcile', 'admin.billing.review')])><x-icon name="credit-card" /><span><b>Revenue</b></span></a>
    <a href="{{ route('admin.section','cv') }}" @class(['admin-nav-link', 'active' => request()->route('section') === 'cv'])><x-icon name="file-text" /><span><b>CVs</b></span></a>
    <a href="{{ route('admin.section','ai') }}" @class(['admin-nav-link', 'active' => request()->route('section') === 'ai'])><x-icon name="cpu" /><span><b>AI costs</b></span></a>
    <a href="{{ route('admin.section','credits') }}" @class(['admin-nav-link', 'active' => request()->route('section') === 'credits'])><x-icon name="coins" /><span><b>Credits</b></span></a>
    <h2 class="admin-nav-section-label">Manage</h2>
    <a href="{{ route('admin.section','accounts') }}" @class(['admin-nav-link', 'active' => request()->route('section') === 'accounts' || request()->routeIs('admin.users.*')])><x-icon name="user-cog" /><span><b>Manage users</b></span></a>
    <a href="{{ route('admin.section','reviews') }}" @class(['admin-nav-link', 'active' => request()->route('section') === 'reviews'])><x-icon name="message-square" /><span><b>Feedback</b></span></a>
    <h2 class="admin-nav-section-label">Billing</h2>
    @foreach(\App\Services\Billing\BillingDocuments::TITLES as $type => $label)
        <a href="{{ route('admin.billing.documents.index', $type) }}" @class(['admin-nav-link', 'active' => request()->routeIs('admin.billing.documents.index') && request()->route('type') === $type])>
            <x-icon :name="['invoices' => 'file-text', 'receipts' => 'file-check-2', 'credit-notes' => 'history'][$type]" /><span><b>{{ $label }}</b></span>
        </a>
    @endforeach
    <h2 class="admin-nav-section-label">System</h2>
    <a href="{{ route('admin.section','system') }}" @class(['admin-nav-link', 'active' => request()->route('section') === 'system'])><x-icon name="activity" /><span><b>System</b></span></a>
</nav>
