@extends('layouts.app')

@section('title', 'Log Perubahan Absensi')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h1 class="h3 mb-1">Log Perubahan Absensi</h1>
            <p class="text-muted mb-0">Riwayat input, edit, dan penghapusan absensi guru dan siswa.</p>
        </div>
        <a class="btn btn-outline-primary" href="{{ route('admin.absensi_guru.index') }}">Kembali ke Absensi Guru</a>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="text-muted">Pembaruan otomatis setiap 3 detik</span>
                <small class="text-muted" id="attendance-log-updated">Memuat...</small>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-striped align-middle">
                    <thead>
                        <tr>
                            <th>Waktu</th>
                            <th>Jenis</th>
                            <th>Nama</th>
                            <th>Tanggal</th>
                            <th>Aksi</th>
                            <th>Perubahan</th>
                            <th>Pengguna</th>
                            <th>Role</th>
                            <th>IP</th>
                        </tr>
                    </thead>
                    <tbody id="attendance-log-rows">
                        @forelse(array_reverse($logs) as $log)
                            @include('admin.absensi_guru._audit_row', ['log' => $log])
                        @empty
                            <tr id="attendance-log-empty">
                                <td colspan="9" class="text-center text-muted">Belum ada perubahan absensi yang tercatat.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('js')
<script>
(() => {
    const feedUrl = @json(route('admin.absensi_guru.audit.feed'));
    const rows = document.getElementById('attendance-log-rows');
    const updatedAt = document.getElementById('attendance-log-updated');
    const seenEvents = new Set(
        Array.from(rows.querySelectorAll('tr[data-event-id]')).map((row) => row.dataset.eventId)
    );

    const escapeHtml = (value) => {
        const element = document.createElement('span');
        element.textContent = value ?? '-';
        return element.innerHTML;
    };

    const renderRow = (log) => {
        const fieldLabels = {
            status: 'Status',
            keterangan: 'Keterangan',
            tanggal: 'Tanggal',
            guru_id: 'ID Guru',
            siswa_id: 'ID Siswa',
            absensi_kelas_id: 'ID Absensi Kelas',
            pencatat_guru_id: 'Pencatat',
            updated_by: 'Pengubah',
            bukti_path: 'Bukti'
        };
        const actionLabels = { input: 'Input', edit: 'Edit', hapus: 'Hapus' };
        const entityLabels = { guru: 'Guru', siswa: 'Siswa' };
        const changes = Object.entries(log.changes || {}).map(([field, value]) => {
            const before = value.before ?? '-';
            const after = value.after ?? '-';
            return `${escapeHtml(fieldLabels[field] || field)}: ${escapeHtml(before)} → ${escapeHtml(after)}`;
        }).join('<br>') || '-';

        return `<tr data-event-id="${escapeHtml(log.event_id)}">
            <td class="text-nowrap">${escapeHtml(new Date(log.timestamp).toLocaleString())}</td>
            <td>${escapeHtml(entityLabels[log.entity] || log.entity)}</td>
            <td>${escapeHtml(log.subject?.name)}</td>
            <td>${escapeHtml(log.subject?.date)}</td>
            <td>${escapeHtml(actionLabels[log.action] || log.action)}</td>
            <td>${changes}</td>
            <td>${escapeHtml(log.actor?.name)}</td>
            <td>${escapeHtml((log.actor?.roles || []).join(', '))}</td>
            <td>${escapeHtml(log.ip_address)}</td>
        </tr>`;
    };

    const refresh = async () => {
        try {
            const response = await fetch(feedUrl, {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store'
            });
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const payload = await response.json();
            const unseen = payload.logs.filter((log) => !seenEvents.has(log.event_id));
            if (unseen.length) {
                document.getElementById('attendance-log-empty')?.remove();
                unseen.forEach((log) => seenEvents.add(log.event_id));
                rows.insertAdjacentHTML('afterbegin', unseen.reverse().map(renderRow).join(''));
            }
            updatedAt.textContent = `Terakhir diperbarui ${new Date(payload.checked_at).toLocaleTimeString()}`;
        } catch (error) {
            updatedAt.textContent = 'Gagal memperbarui log. Mencoba kembali...';
            console.error('Gagal memuat log perubahan absensi.', error);
        }
    };

    window.setInterval(refresh, 3000);
})();
</script>
@endpush
