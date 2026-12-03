<div class="table-wrap">
    <table>
        <thead><tr><th>Request</th><th>Type</th><th>From</th><th>Status</th><th>Waiting</th></tr></thead>
        <tbody>
        @forelse($requests as $r)
            <tr>
                <td class="title"><a href="{{ route('requests.show', $r) }}">{{ $r->title }}</a><div class="ref">{{ $r->reference }} · v{{ $r->current_version }}</div></td>
                <td>{{ $r->type->name }}</td>
                <td>{{ $r->submitter->name }}</td>
                <td>
                    <x-badge :tone="$r->status->tone()">{{ $r->status->label() }}</x-badge>
                    @if($r->overdue_flagged_at)<x-badge tone="warn">Waiting too long</x-badge>@endif
                </td>
                <td class="num muted">{{ $r->waiting_since ? $r->waiting_since->diffForHumans(null, true) : '-' }}</td>
            </tr>
        @empty
            <tr><td colspan="5"><div class="empty"><strong>Nothing here</strong>No requests match.</div></td></tr>
        @endforelse
        </tbody>
    </table>
</div>
