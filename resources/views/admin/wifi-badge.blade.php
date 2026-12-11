<span class="admin-badge {{ $record->wifiOutageActive() ? 'badge-missing' : 'badge-positive' }}">
    {{ $record->wifiOutageActive() ? 'Gangguan s.d. '.$record->wifi_outage_until->copy()->setTimezone('Asia/Jakarta')->format('H.i') : 'Normal' }}
</span>
