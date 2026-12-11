@php
    $activeForm = old('_form') === $formKey;
@endphp
@foreach ($fields as $field => $label)
    @php
        $id = $drawerId.'-'.$field;
        $default = match ($field) { 'radius_m' => 100, 'is_active' => true, default => null };
        $value = $record?->{$field} ?? $default;
        $value = $activeForm ? old($field, $value) : $value;
        $value = is_bool($value) ? (int) $value : $value;
        $value = is_scalar($value) ? (string) $value : '';
        $invalid = $activeForm && $errors->has($field);
    @endphp
    <div class="drawer-field">
        <label for="{{ $id }}">{{ $label }}</label>
        @if (in_array($field, ['office_id', 'is_active'], true))
            @php($options = $field === 'office_id' ? ['' => 'Pilih kantor'] + $offices->pluck('name', 'id')->all() : ['1' => 'Aktif', '0' => 'Nonaktif'])
            <select id="{{ $id }}" name="{{ $field }}" required
                @if ($invalid) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
                @foreach ($options as $option => $text)
                    <option value="{{ $option }}" @selected((string) $option === $value)>{{ $text }}</option>
                @endforeach
            </select>
        @else
            <input id="{{ $id }}" name="{{ $field }}" value="{{ $value }}" required
                @if ($field === 'latitude' || $field === 'longitude')
                    @php($max = $field === 'latitude' ? 90 : 180)
                    type="number" step="any" min="{{ -$max }}" max="{{ $max }}"
                @elseif ($field === 'radius_m')
                    type="number" step="1" min="{{ $catalog === 'wfh' ? 20 : 1 }}" max="{{ $catalog === 'wfh' ? 1000 : 5000 }}"
                @elseif ($field === 'name' && $catalog === 'wfh')
                    maxlength="100"
                @endif
                @if ($invalid) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
        @endif
        @if ($activeForm)
            @error($field)
                <p id="{{ $id }}-error" class="admin-field-error error">@include('partials.icon', ['icon' => 'info']) {{ $message }}</p>
            @enderror
        @endif
    </div>
@endforeach
@if ($catalog === 'ip-kantor')
    <div><button class="secondary" type="button" data-fill-ip="{{ $currentIp }}/{{ str_contains($currentIp, ':') ? 128 : 32 }}">Isi dengan IP saya</button></div>
@elseif (in_array($catalog, ['kantor', 'wfh'], true))
    <p class="quiet">Klik peta untuk mengisi koordinat, atau masukkan lintang dan bujur di atas.</p>
    <p data-office-coordinates role="status"></p>
    <div class="map" data-office-map role="region" aria-label="Peta untuk memilih titik {{ $catalog === 'wfh' ? 'WFH' : 'kantor' }}"></div>
    <p data-map-status role="status"></p>
@endif
