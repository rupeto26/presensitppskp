@extends('layout')
@section('title', 'Pegawai & admin')
@section('page-icon', 'users')
@section('page-description', 'Kelola akun dan wajah referensi pegawai')
@section('content')
    <div class="card admin-toolbar">
        <form class="admin-search" method="get" action="{{ route('admin.employees.index') }}">
            <label>
                <span class="sr-only">Cari akun</span>
                @include('partials.icon', ['icon' => 'search'])
                <input type="search" name="cari" value="{{ $search }}" placeholder="Nama, nama pengguna, atau NIK">
            </label>
            <button type="submit" class="secondary" data-loading-text="Mencari...">Cari</button>
        </form>
        <div class="admin-toolbar-end">
            <div class="admin-count">
                {{ $employees->total() }} akun
                @if ($search !== '')<a href="{{ route('admin.employees.index') }}">Hapus pencarian</a>@endif
            </div>
            <button class="primary" type="button" data-drawer-open="employee-create" aria-haspopup="dialog">@include('partials.icon', ['icon' => 'plus']) Tambah akun</button>
        </div>
    </div>
    <div class="card admin-list employee-list">
        <table class="admin-table" role="table">
            <thead role="rowgroup"><tr role="row">
                <th scope="col">Pegawai</th>
                <th scope="col">Unit kerja</th>
                <th scope="col">Peran</th>
                <th scope="col">Status</th>
                <th scope="col" class="admin-action-column">Tindakan</th>
            </tr></thead>
            <tbody role="rowgroup">
                @forelse ($employees as $employee)
                    <tr role="row" data-mobile-card data-reference-url="{{ route('reference.photo', $employee) }}"
                        data-row-id="{{ $employee->id }}" @if (session('highlight') === $employee->id) data-row-highlight @endif>
                        <th scope="row" role="rowheader" class="employee-identity">
                            <div class="identity">
                                @include('partials.avatar', ['person' => $employee])
                                <div>{{ $employee->name }}<span class="employee-username">{{ $employee->username }}</span></div>
                            </div>
                        </th>
                        <td role="cell" class="employee-unit"><span class="mobile-label">Unit kerja: </span>{{ $employee->unit?->name ?? '-' }}</td>
                        <td role="cell" class="employee-role"><span class="admin-badge {{ $employee->role === 'admin' ? 'badge-admin' : 'badge-employee' }}">{{ $employee->role === 'admin' ? 'Administrator' : 'Pegawai' }}</span></td>
                        <td role="cell" class="employee-status">
                            <div class="admin-badges">
                                <span class="admin-badge badge-dot {{ $employee->is_active ? 'badge-positive' : 'badge-inactive' }}">{{ $employee->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                                @if ($employee->role === 'pegawai')
                                    <span class="admin-badge badge-dot {{ $employee->face_descriptor ? 'badge-positive' : 'badge-missing' }}" data-face-state>{{ $employee->face_descriptor ? 'Wajah terdaftar' : 'Belum ada wajah' }}</span>
                                @endif
                            </div>
                        </td>
                        <td role="cell" class="admin-action-column employee-actions">
                            <div class="admin-actions">
                                <button class="admin-icon" type="button" data-drawer-open="employee-edit-{{ $employee->id }}" aria-haspopup="dialog" aria-label="Ubah" data-tooltip="Ubah">@include('partials.icon', ['icon' => 'pencil'])</button>
                                @if ($employee->role === 'pegawai')
                                    <button class="admin-icon" type="button" data-drawer-open="employee-face-{{ $employee->id }}" aria-haspopup="dialog" aria-label="Wajah referensi" data-tooltip="Wajah referensi">@include('partials.icon', ['icon' => 'camera'])</button>
                                    @php
                                        $activeWfh = $employee->wfhLocations
                                            ->filter(fn ($location) => in_array($location->validityStatus($today), ['limited', 'open'], true))
                                            ->count();
                                    @endphp
                                    <button class="admin-icon" type="button" data-drawer-open="wfh-{{ $employee->id }}" aria-haspopup="dialog" aria-label="Lokasi WFH{{ $activeWfh ? ', '.$activeWfh.' aktif' : '' }}" data-tooltip="Lokasi WFH">
                                        @include('partials.icon', ['icon' => 'home'])
                                        @if ($activeWfh)<span class="admin-location-count" aria-hidden="true">{{ $activeWfh }}</span>@endif
                                    </button>
                                @endif
                                <button class="admin-icon" type="button" popovertarget="employee-more-{{ $employee->id }}" aria-label="Lainnya" data-tooltip="Lainnya">@include('partials.icon', ['icon' => 'more'])</button>
                                <div class="admin-popover" id="employee-more-{{ $employee->id }}" popover>
                                    <form action="{{ route('admin.employees.reset', $employee) }}" method="post"
                                        data-confirm-title="Reset kata sandi?" data-confirm="{{ $employee->name }} harus membuat kata sandi baru saat masuk lagi.">
                                        @csrf
                                        <button type="submit" data-loading-text="Mereset..." disabled>@include('partials.icon', ['icon' => 'rotate-ccw']) Reset kata sandi</button>
                                    </form>
                                    @unless ($employee->is(auth()->user()))
                                        <form action="{{ route('admin.employees.destroy', $employee) }}" method="post"
                                            data-confirm-title="Hapus akun?" data-confirm="Akun {{ $employee->name }} akan dihapus permanen.">
                                            @csrf
                                            @method('DELETE')
                                            <button class="admin-delete" type="submit" data-loading-text="Menghapus..." disabled>@include('partials.icon', ['icon' => 'trash']) Hapus akun</button>
                                        </form>
                                    @endunless
                                </div>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr role="row"><td role="cell" colspan="5">
                        <div class="admin-empty">
                            @include('partials.icon', ['icon' => 'users'])
                            <p>{{ $search === '' ? 'Belum ada akun.' : 'Tidak ada akun yang cocok dengan pencarian.' }}</p>
                            @if ($search !== '')<a href="{{ route('admin.employees.index') }}">Hapus pencarian</a>@endif
                        </div>
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('partials.pagination', ['pages' => $employees, 'label' => 'Halaman akun'])

    <x-admin.drawer id="employee-create" form-key="create" heading="Tambah akun" :action="route('admin.employees.store')" submit="Tambahkan akun">
        @include('admin.employee-fields', ['employee' => null, 'formKey' => 'create', 'drawerId' => 'employee-create'])
    </x-admin.drawer>
    @foreach ($employees as $employee)
        @php
            $editKey = 'edit-'.$employee->id;
            $faceKey = 'face-'.$employee->id;
            $faceId = 'employee-'.$faceKey;
            $faceErrors = old('_form') === $faceKey;
            $photoInvalid = $faceErrors && ($errors->has('reference_photo') || $errors->has('face_descriptor'));
        @endphp
        <x-admin.drawer :id="'employee-'.$editKey" :form-key="$editKey" :heading="'Ubah akun '.$employee->name" :action="route('admin.employees.update', $employee)" submit="Simpan perubahan" :patch="true">
            @include('admin.employee-fields', ['formKey' => $editKey, 'drawerId' => 'employee-'.$editKey])
        </x-admin.drawer>
        @if ($employee->role === 'pegawai')
            <x-admin.drawer :id="$faceId" :form-key="$faceKey" heading="Wajah referensi" :action="route('admin.employees.face', $employee)" submit="Simpan wajah referensi" :face="$employee->id">
                <img class="drawer-reference" data-current-reference width="160" height="160" alt="Foto referensi {{ $employee->name }}"
                    @if ($employee->reference_photo_path) src="{{ route('reference.photo', $employee) }}" @else hidden @endif>
                <div class="drawer-field">
                    <label for="{{ $faceId }}-photo">Foto referensi</label>
                    <input id="{{ $faceId }}-photo" type="file" name="reference_photo" accept="image/jpeg,image/png,image/webp" required
                        aria-describedby="{{ $faceId }}-help{{ $photoInvalid ? ' '.$faceId.'-error' : '' }}" @if ($photoInvalid) aria-invalid="true" @endif>
                    <small id="{{ $faceId }}-help">Gunakan foto satu orang yang menghadap kamera, maksimal 5 MB.</small>
                    <div class="admin-field-error error" id="{{ $faceId }}-error" data-face-errors @unless ($photoInvalid) hidden @endunless>
                        @if ($faceErrors)
                            @foreach (['reference_photo', 'face_descriptor'] as $field)
                                @error($field)<p>@include('partials.icon', ['icon' => 'info']) {{ $message }}</p>@enderror
                            @endforeach
                        @endif
                    </div>
                </div>
                <img class="face-preview" width="320" height="240" alt="Pratinjau foto referensi {{ $employee->name }}" hidden>
                <p role="status"></p>
                <noscript><p>Aktifkan JavaScript untuk memeriksa wajah pada foto.</p></noscript>
            </x-admin.drawer>
            @include('admin.wfh-drawer')
        @endif
    @endforeach
@endsection
