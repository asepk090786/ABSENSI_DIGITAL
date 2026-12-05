<tr data-event-id="{{ $log['event_id'] ?? '' }}">
    <td class="text-nowrap">{{ \Carbon\Carbon::parse($log['timestamp'])->format('d/m/Y H:i:s') }}</td>
    <td>{{ $log['entity'] }}</td>
    <td>{{ $log['subject']['name'] ?? '-' }}</td>
    <td>{{ $log['subject']['date'] ?? '-' }}</td>
    <td>{{ $log['action'] }}</td>
    <td>
        @forelse($log['changes'] ?? [] as $field => $change)
            {{ $field }}: {{ $change['before'] ?? '-' }} &rarr; {{ $change['after'] ?? '-' }}<br>
        @empty
            -
        @endforelse
    </td>
    <td>{{ $log['actor']['name'] ?? '-' }}</td>
    <td>{{ implode(', ', $log['actor']['roles'] ?? []) ?: '-' }}</td>
    <td>{{ $log['ip_address'] ?? '-' }}</td>
</tr>
