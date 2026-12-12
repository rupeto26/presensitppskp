@php
    $wifiKey = 'wifi-'.$record->id;
    $reasonError = old('_form') === $wifiKey && $errors->has('reason');
@endphp
<dialog class="drawer" id="{{ $wifiKey }}" aria-labelledby="{{ $wifiKey }}-title" @if (old('_form') === $wifiKey) data-drawer-autoopen @endif>
    <div class="drawer-content">
        <header class="drawer-header">
            <h2 id="{{ $wifiKey }}-title">Gangguan Wi-Fi {{ $record->name }}</h2>
            <button class="admin-icon" type="button" aria-label="Tutup" data-drawer-close>@include('partials.icon', ['icon' => 'x'])</button>
        </header>
        <div class="drawer-body stack">
            <div>@include('admin.wifi-badge')</div>
            @if ($record->wifiOutageActive())
                <dl class="stack">
                    <div><dt>Admin</dt><dd>{{ $record->outageBy?->name ?? '-' }}</dd></div>
                    <div><dt>Mulai</dt><dd>{{ $record->outageLogs->firstWhere('action', 'start')?->created_at->copy()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i:s') ?? '-' }} WIB</dd></div>
                    <div><dt>Alasan</dt><dd>{{ $record->wifi_outage_reason }}</dd></div>
                </dl>
                @if ($record->is_active)
                    <form method="post" action="{{ route('admin.offices.outage.end', $record) }}" data-confirm-title="Akhiri gangguan Wi-Fi?"
                        data-confirm="Presensi WFO di {{ $record->name }} kembali memerlukan jaringan kantor.">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="_form" value="{{ $wifiKey }}">
                        <button type="submit" class="secondary" disabled data-loading-text="Menyimpan...">Akhiri gangguan</button>
                    </form>
                @endif
            @elseif ($record->is_active)
                <form class="stack" method="post" action="{{ route('admin.offices.outage.start', $record) }}">
                    @csrf
                    <input type="hidden" name="_form" value="{{ $wifiKey }}">
                    <div class="drawer-field">
                        <label for="{{ $wifiKey }}-reason">Alasan</label>
                        <input id="{{ $wifiKey }}-reason" name="reason" minlength="3" maxlength="255" required
                            value="{{ $reasonError && is_string(old('reason')) ? old('reason') : '' }}"
                            @if ($reasonError) aria-invalid="true" aria-describedby="{{ $wifiKey }}-error" @endif>
                        @if ($reasonError)<p class="admin-field-error error" id="{{ $wifiKey }}-error">{{ $errors->first('reason') }}</p>@endif
                    </div>
                    <div><button type="submit" class="danger" data-loading-text="Menyimpan...">Aktifkan mode gangguan</button></div>
                </form>
            @endif
            @unless ($record->is_active)
                <p class="quiet">Aktifkan kantor untuk mengubah status gangguan Wi-Fi.</p>
            @endunless
            <section class="stack">
                <h3>Riwayat</h3>
                @if ($record->outageLogs->isEmpty())
                    <p class="quiet">Belum ada riwayat gangguan Wi-Fi.</p>
                @else
                    <ul class="admin-location-list admin-outage-history">
                        @foreach ($record->outageLogs as $log)
                            <li>
                                <time datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->copy()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i:s') }} WIB</time>
                                · {{ $log->user?->name ?? '-' }} · {{ $log->action === 'start' ? 'Mulai' : 'Selesai' }}
                                @if ($log->reason)<p>{{ $log->reason }}</p>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>
</dialog>
