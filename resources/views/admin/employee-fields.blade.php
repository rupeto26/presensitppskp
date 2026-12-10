@php
    $activeForm = old('_form') === $formKey;
    $ownAccount = $employee?->is(auth()->user());
    $fields = [
        'name' => ['Nama', null, null],
        'username' => ['Nama pengguna', null, null],
        'nik' => ['NIK', null, null],
        'email' => ['Alamat surel', null, null],
        'role' => ['Peran', 'pegawai', ['pegawai' => 'Pegawai', 'admin' => 'Administrator']],
        'unit_id' => ['Unit kerja', null, ['' => 'Belum ditentukan'] + $units->pluck('name', 'id')->all()],
        'employee_type_id' => ['Tipe pegawai', null, ['' => 'Belum ditentukan'] + $types->pluck('name', 'id')->all()],
        'is_active' => ['Aktif', '1', ['1' => 'Ya', '0' => 'Tidak']],
    ];
@endphp
@foreach ($fields as $field => [$label, $default, $options])
    @php
        $id = $drawerId.'-'.$field;
        $value = $employee ? $employee->{$field} : $default;
        $value = $activeForm ? old($field, $value) : $value;
        $value = is_bool($value) ? (int) $value : $value;
        $value = is_scalar($value) ? (string) $value : '';
        $invalid = $activeForm && $errors->has($field);
        $required = in_array($field, ['name', 'username', 'role', 'is_active'], true);
    @endphp
    <div class="drawer-field">
        @if ($ownAccount && in_array($field, ['role', 'is_active'], true))
            @if ($field === 'role')<p>Administrator</p>@endif
        @else
            <label for="{{ $id }}">{{ $label }}</label>
            @if ($options !== null)
                <select id="{{ $id }}" name="{{ $field }}" @required($required)
                    @if ($invalid) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
                    @foreach ($options as $option => $text)
                        <option value="{{ $option }}" @selected((string) $option === $value)>{{ $text }}</option>
                    @endforeach
                </select>
            @else
                <input id="{{ $id }}" name="{{ $field }}" value="{{ $value }}" @required($required)
                    @if ($field === 'username') pattern="[A-Za-z0-9_.\-]+" @endif
                    @if ($field === 'nik') inputmode="numeric" pattern="[0-9]{16}" maxlength="16" @endif
                    @if ($field === 'email') type="email" @endif
                    @if ($invalid) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
            @endif
        @endif
        @if ($activeForm)
            @error($field)
                <p id="{{ $id }}-error" class="admin-field-error error">@include('partials.icon', ['icon' => 'info']) {{ $message }}</p>
            @enderror
        @endif
    </div>
@endforeach
