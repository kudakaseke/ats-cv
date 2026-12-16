<a href="{{ route('admin.users.show', ['user' => $row->id, 'tab' => 'receipts']) }}" aria-label="View receipts for {{ $row->name }}">{{ number_format($row->receipts) }}</a>
