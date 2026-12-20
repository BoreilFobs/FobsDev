@extends('dashboard.layout')

@section('title', 'Notifications')
@section('page-title', 'Notifications')

@php $devices = auth()->user()->adminDevices; @endphp

@section('content')
    <x-admin.page-head title="Notifications" subtitle="Recevez une alerte dès qu’un devis, un message ou un changement de prospect arrive." />

    <div class="row g-3">
        <div class="col-12 col-lg-5">
            <section class="card h-100">
                <div class="card-header"><h5><i class="bi bi-laptop" aria-hidden="true"></i>Cet appareil</h5></div>
                <div class="card-body">
                    <p id="notification-status" class="d-flex align-items-center gap-2 mb-3" role="status">
                        <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                        Vérification de l’autorisation…
                    </p>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" id="enable-notifications-btn" class="btn btn-primary" hidden><i class="bi bi-bell" aria-hidden="true"></i>Activer les notifications</button>
                        <button type="button" id="test-notification-btn" class="btn btn-outline-primary" hidden><i class="bi bi-send" aria-hidden="true"></i>Envoyer une notification de test</button>
                    </div>
                    <p class="form-text mt-3 mb-0">Le navigateur demande votre accord la première fois. S’il a été refusé, autorisez fobs.dev dans les réglages du site.</p>
                </div>
            </section>
        </div>

        <div class="col-12 col-lg-7">
            <section class="card h-100">
                <div class="card-header">
                    <h5><i class="bi bi-phone" aria-hidden="true"></i>Appareils enregistrés</h5>
                    <span class="badge bg-secondary">{{ $devices->count() }}</span>
                </div>
                @if($devices->isEmpty())
                    <x-admin.empty icon="bell-slash" text="Aucun appareil enregistré. Activez les notifications sur celui-ci." />
                @else
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-cards">
                                <thead>
                                    <tr>
                                        <th scope="col">Appareil</th>
                                        <th scope="col">Type</th>
                                        <th scope="col">Dernière utilisation</th>
                                        <th scope="col"><span class="visually-hidden">Actions</span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($devices as $device)
                                        <tr>
                                            <td data-label="Appareil" class="small" title="{{ $device->device_name }}">{{ Str::limit($device->device_name, 48) }}</td>
                                            <td data-label="Type"><span class="badge bg-secondary">{{ $device->device_type }}</span></td>
                                            <td data-label="Dernière utilisation">{{ $device->last_used_at?->diffForHumans() ?? 'Jamais' }}</td>
                                            <td class="cell-actions text-end">
                                                <button type="button" class="btn btn-sm btn-outline-danger" data-remove-device="{{ $device->device_token }}" aria-label="Retirer cet appareil"><i class="bi bi-trash" aria-hidden="true"></i>Retirer</button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            </section>
        </div>
    </div>
@endsection

@section('scripts')
<script>
(() => {
    const status = document.getElementById('notification-status');
    const enableBtn = document.getElementById('enable-notifications-btn');
    const testBtn = document.getElementById('test-notification-btn');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const post = (url, body) => fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify(body ?? {}),
    }).then((r) => r.json());

    const show = (icon, tone, text) => {
        status.innerHTML = `<i class="bi bi-${icon} text-${tone}" aria-hidden="true"></i>`;
        status.append(text);
    };

    function check() {
        enableBtn.hidden = testBtn.hidden = true;
        if (!('Notification' in window)) return show('x-octagon', 'danger', 'Ce navigateur ne gère pas les notifications.');
        if (Notification.permission === 'granted') { show('check-circle', 'success', 'Notifications activées sur cet appareil.'); testBtn.hidden = false; }
        else if (Notification.permission === 'denied') show('slash-circle', 'danger', 'Notifications bloquées dans les réglages du navigateur.');
        else { show('exclamation-circle', 'warning', 'Notifications pas encore activées.'); enableBtn.hidden = false; }
    }

    check();
    navigator.permissions?.query({ name: 'notifications' }).then((p) => { p.onchange = check; }).catch(() => {});
    enableBtn.addEventListener('click', () => requestNotificationPermission());

    testBtn.addEventListener('click', () => {
        testBtn.disabled = true;
        post(@json(route('dashboard.notifications.test')))
            .then((d) => adminToast(d.success ? 'Notification de test envoyée.' : (d.message || 'La notification de test n’est pas partie.'), d.success ? 'success' : 'error'))
            .catch(() => adminToast('La notification de test n’est pas partie.', 'error'))
            .finally(() => { testBtn.disabled = false; });
    });

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-remove-device]');
        if (!btn || !confirm('Retirer cet appareil ? Il ne recevra plus de notifications.')) return;
        post(@json(route('dashboard.notifications.unregister')), { token: btn.dataset.removeDevice })
            .then((d) => { if (!d.success) throw new Error(); location.reload(); })
            .catch(() => adminToast('L’appareil n’a pas été retiré.', 'error'));
    });
})();
</script>
@endsection
