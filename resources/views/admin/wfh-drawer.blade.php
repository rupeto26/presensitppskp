@php
    $wfhKey = 'wfh-'.$employee->id;
    $locations = $employee->wfhLocations;
    $editLocation = $locations->first(fn ($location) => old('_form') === $wfhKey.'-'.$location->id);
    $canAdd = $locations->count() < 5;
    $forms = $canAdd ? [null, ...$locations] : $locations;
    $firstLocation = $locations->first();
@endphp
<dialog class="drawer drawer-wide" id="{{ $wfhKey }}" aria-labelledby="{{ $wfhKey }}-title" @if ($editLocation || old('_form') === $wfhKey) data-drawer-autoopen @endif>
    <div class="drawer-content">
        <header class="drawer-header">
            <h2 id="{{ $wfhKey }}-title">Lokasi WFH {{ $employee->name }}</h2>
            <button class="admin-icon" type="button" aria-label="Tutup" data-drawer-close>@include('partials.icon', ['icon' => 'x'])</button>
        </header>
        <div class="drawer-body stack">
            @if ($locations->isEmpty())
                <div class="wfh-empty">
                    @include('partials.icon', ['icon' => 'home'])
                    <p>Belum ada lokasi WFH. Tambahkan titik rumah pegawai di bawah.</p>
                </div>
            @else
                <ul class="wfh-location-list">
                    @foreach ($locations as $location)
                        <li class="wfh-location-row">
                            <span class="wfh-location-icon">@include('partials.icon', ['icon' => 'home'])</span>
                            <div class="wfh-location-copy">
                                <strong>{{ $location->name }}</strong>
                                <p>Radius {{ $location->radius_m }} m · {{ number_format($location->latitude, 5, '.', '') }}, {{ number_format($location->longitude, 5, '.', '') }}</p>
                            </div>
                            <span class="admin-badge {{ $location->is_active ? 'badge-positive' : 'badge-inactive' }}">{{ $location->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                            <div class="admin-actions">
                                <button class="admin-icon" type="button" data-wfh-edit="{{ $wfhKey }}-{{ $location->id }}" aria-label="Ubah {{ $location->name }}" data-tooltip="Ubah">@include('partials.icon', ['icon' => 'pencil'])</button>
                                <form method="post" action="{{ route('admin.employees.wfh.destroy', [$employee, $location]) }}"
                                    data-confirm-title="Hapus lokasi WFH?" data-confirm="Lokasi {{ $location->name }} akan dihapus." data-confirm-label="Hapus">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="_form" value="{{ $wfhKey }}-{{ $location->id }}">
                                    <button class="admin-icon admin-delete" type="submit" aria-label="Hapus {{ $location->name }}" data-tooltip="Hapus" data-loading-text="Menghapus..." disabled>@include('partials.icon', ['icon' => 'trash'])</button>
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
            @unless ($canAdd)<p class="quiet" data-wfh-limit @if ($editLocation) hidden @endif>Maksimal 5 lokasi. Hapus salah satu untuk menambah.</p>@endunless
            @if (!$canAdd && old('_form') === $wfhKey)
                @error('name')<p class="admin-field-error error">{{ $message }}</p>@enderror
            @endif
            @foreach ($forms as $location)
                @php
                    $formKey = $wfhKey.($location ? '-'.$location->id : '');
                @endphp
                <form class="wfh-form stack" id="{{ $formKey }}-form" method="post" data-wfh-form="{{ $formKey }}" @if ($location?->id !== $editLocation?->id) hidden @endif
                    action="{{ $location ? route('admin.employees.wfh.update', [$employee, $location]) : route('admin.employees.wfh.store', $employee) }}">
                    @csrf
                    @if ($location) @method('PATCH') @endif
                    <input type="hidden" name="_form" value="{{ $formKey }}">
                    <h3>{{ $location ? 'Ubah '.$location->name : 'Tambah lokasi WFH' }}</h3>
                    @include('admin.catalog-fields', ['catalog' => 'wfh', 'record' => $location, 'drawerId' => $formKey])
                </form>
            @endforeach
        </div>
        @foreach ($forms as $location)
            @php($formKey = $wfhKey.($location ? '-'.$location->id : ''))
            <footer class="drawer-footer" data-wfh-footer="{{ $formKey }}" @if ($location?->id !== $editLocation?->id) hidden @endif>
                @if ($location)<button type="button" class="secondary" data-wfh-edit="{{ $wfhKey }}">Batal</button>@endif
                <button type="submit" class="primary" form="{{ $formKey }}-form" data-loading-text="Menyimpan...">{{ $location ? 'Simpan perubahan' : 'Simpan lokasi' }}</button>
            </footer>
        @endforeach
    </div>
</dialog>
