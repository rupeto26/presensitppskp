@extends('layout')
@section('title', $title)
@php
    $pageIcon = match ($catalog) {
        'unit' => 'building',
        'tipe-pegawai' => 'list',
        'kantor' => 'map-pin',
        'ip-kantor' => 'network',
        'hari-libur' => 'calendar',
    };
    $itemLabel = $catalog === 'ip-kantor' ? 'IP kantor' : strtolower($title);
@endphp
@section('page-icon', $pageIcon)
@section('page-description', match ($catalog) {
    'unit' => 'Kelola daftar unit kerja',
    'tipe-pegawai' => 'Kelola daftar tipe pegawai',
    'kantor' => 'Kelola lokasi dan radius kantor',
    'ip-kantor' => 'Kelola alamat IP jaringan kantor',
    'hari-libur' => '',
})
@section('content')
    @if ($catalog === 'ip-kantor')
        <p class="current-ip">@include('partials.icon', ['icon' => 'network']) <span>IP Anda saat ini: <strong>{{ $currentIp }}</strong></span></p>
    @endif
    <div class="card admin-toolbar">
        @if ($catalog === 'hari-libur')
            <form action="{{ route('admin.catalog.index', $catalog) }}" method="get" class="actions holiday-year">
                <label for="holiday-year">Tahun</label>
                <input type="number" name="year" id="holiday-year" min="1" max="9999" value="{{ $year }}" required>
                <button class="secondary" type="submit" data-loading-text="Memuat...">Tampilkan</button>
            </form>
        @endif
        <div class="admin-toolbar-end">
            @if ($catalog === 'hari-libur')
                <form action="{{ route('admin.holidays.sync') }}" method="post">
                    @csrf
                    <button class="secondary" type="submit" data-loading-text="Mengambil kalender...">Ambil dari kalender nasional</button>
                </form>
            @else
                <span class="admin-count">{{ $records->count() }} {{ $itemLabel }}</span>
            @endif
            <button class="primary" type="button" data-drawer-open="catalog-create" aria-haspopup="dialog">@include('partials.icon', ['icon' => 'plus']) Tambah {{ $itemLabel }}</button>
        </div>
    </div>
    <div class="card admin-list">
        <table class="admin-table catalog-table{{ $catalog === 'kantor' ? ' office-table' : '' }}">
            <thead><tr>
                <th scope="col">{{ $catalog === 'ip-kantor' ? 'Label' : 'Nama' }}</th>
                @if ($catalog === 'kantor')
                    <th scope="col">Status</th>
                    <th scope="col" class="admin-radius">Radius</th>
                    <th scope="col">Wi-Fi</th>
                @elseif ($catalog === 'ip-kantor')
                    <th scope="col">CIDR</th>
                @elseif ($catalog === 'hari-libur')
                    <th scope="col">Tipe</th>
                @endif
                <th scope="col" class="admin-action-column">Tindakan</th>
            </tr></thead>
            <tbody>
                @forelse ($records as $record)
                    @php($recordName = $record->name ?? $record->label)
                    <tr data-row-id="{{ $record->id }}" @if (session('highlight') === $record->id) data-row-highlight @endif>
                        <th scope="row">{{ $recordName }}
                            @if ($catalog === 'hari-libur')
                                <div class="employee-username"><time datetime="{{ $record->date }}">{{ \Illuminate\Support\Carbon::parse($record->date)->locale('id')->translatedFormat('j M Y') }}</time></div>
                            @endif
                        </th>
                        @if ($catalog === 'kantor')
                            <td><span class="admin-badge badge-dot {{ $record->is_active ? 'badge-positive' : 'badge-inactive' }}">{{ $record->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                            <td class="admin-radius">{{ $record->radius_m }} m</td>
                            <td class="admin-wifi">@include('admin.wifi-badge')</td>
                        @elseif ($catalog === 'ip-kantor')
                            <td class="admin-cidr">{{ $record->cidr }}</td>
                        @elseif ($catalog === 'hari-libur')
                            <td>{{ \App\Models\Holiday::TYPES[$record->type] }}</td>
                        @endif
                        <td class="admin-action-column">
                            <div class="admin-actions">
                                <button class="admin-icon" type="button" data-drawer-open="catalog-edit-{{ $record->id }}" aria-haspopup="dialog" aria-label="Ubah" data-tooltip="Ubah">@include('partials.icon', ['icon' => 'pencil'])</button>
                                @if ($catalog === 'kantor')
                                    <button class="admin-icon" type="button" data-drawer-open="wifi-{{ $record->id }}" aria-haspopup="dialog" aria-label="Gangguan Wi-Fi" data-tooltip="Gangguan Wi-Fi">@include('partials.icon', ['icon' => 'wifi-off'])</button>
                                @endif
                                <form action="{{ route('admin.catalog.destroy', [$catalog, $record]) }}" method="post"
                                    data-confirm-title="Hapus data?" data-confirm="{{ $recordName }} akan dihapus permanen." data-confirm-label="Hapus">
                                    @csrf
                                    @method('DELETE')
                                    <button class="admin-icon admin-delete" type="submit" aria-label="Hapus" data-tooltip="Hapus" data-loading-text="Menghapus..." disabled>@include('partials.icon', ['icon' => 'trash'])</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ match ($catalog) { 'kantor' => 5, 'ip-kantor', 'hari-libur' => 3, default => 2 } }}">
                        <div class="admin-empty">
                            @include('partials.icon', ['icon' => $pageIcon])
                            <p>{{ $catalog === 'hari-libur' ? "Data hari libur tahun {$year} belum tersedia." : "Belum ada data {$itemLabel}." }}</p>
                        </div>
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <x-admin.drawer id="catalog-create" form-key="create" :heading="'Tambah '.$itemLabel" :action="route('admin.catalog.store', $catalog)" submit="Tambahkan">
        @include('admin.catalog-fields', ['record' => null, 'formKey' => 'create', 'drawerId' => 'catalog-create'])
    </x-admin.drawer>
    @foreach ($records as $record)
        @php($editKey = 'edit-'.$record->id)
        <x-admin.drawer :id="'catalog-'.$editKey" :form-key="$editKey" :heading="'Ubah '.$itemLabel.' '.($record->name ?? $record->label)" :action="route('admin.catalog.update', [$catalog, $record])" submit="Simpan perubahan" :patch="true">
            @include('admin.catalog-fields', ['formKey' => $editKey, 'drawerId' => 'catalog-'.$editKey])
        </x-admin.drawer>
        @if ($catalog === 'kantor')
            @include('admin.wifi-drawer')
        @endif
    @endforeach
@endsection
