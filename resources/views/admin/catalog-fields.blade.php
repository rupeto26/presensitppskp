@php
    $activeForm = old('_form') === $formKey;
@endphp
@if ($catalog === 'wfh')
    @php
        $wfhValue = function ($field, $default = null) use ($activeForm, $record) {
            $value = $record?->{$field} ?? $default;
            $value = $activeForm ? old($field, $value) : $value;

            return is_scalar($value) ? (string) (is_bool($value) ? (int) $value : $value) : '';
        };
        $name = $wfhValue('name');
        $radius = $wfhValue('radius_m', 100);
        $latitude = $wfhValue('latitude');
        $longitude = $wfhValue('longitude');
        $dates = [
            'valid_from' => $record?->valid_from->toDateString() ?? $today->toDateString(),
            'valid_until' => $record?->valid_until?->toDateString() ?? '',
        ];
        if ($activeForm) {
            foreach ($dates as $field => $default) {
                $value = old($field, $default);
                $dates[$field] = is_string($value) ? $value : '';
            }
        }
        $center = $record ?? $firstLocation ?? $firstActiveOffice;
        $hasPoint = is_numeric($latitude) && abs((float) $latitude) <= 90
            && is_numeric($longitude) && abs((float) $longitude) <= 180;
    @endphp
    <div class="wfh-form-grid">
        <div class="drawer-field">
            <label for="{{ $drawerId }}-name">Nama lokasi</label>
            <input id="{{ $drawerId }}-name" name="name" value="{{ $name }}" placeholder="Rumah" maxlength="100" required
                @if ($activeForm && $errors->has('name')) aria-invalid="true" aria-describedby="{{ $drawerId }}-name-error" @endif>
            <div class="wfh-chips" role="group" aria-label="Pilihan nama lokasi">
                @foreach (['Rumah', 'Kos', 'Rumah orang tua'] as $preset)
                    <button type="button" data-wfh-name="{{ $preset }}" aria-pressed="{{ $name === $preset ? 'true' : 'false' }}">{{ $preset }}</button>
                @endforeach
            </div>
            @if ($activeForm)
                @error('name')<p id="{{ $drawerId }}-name-error" class="admin-field-error error">{{ $message }}</p>@enderror
            @endif
        </div>
        <div class="drawer-field">
            <label for="{{ $drawerId }}-radius_m">Radius</label>
            <div class="wfh-chips">
                @foreach ([50, 100, 200, 300] as $preset)
                    <button type="button" data-wfh-radius="{{ $preset }}" aria-pressed="{{ is_numeric($radius) && (float) $radius === (float) $preset ? 'true' : 'false' }}">{{ $preset }} m</button>
                @endforeach
                <input class="wfh-radius" id="{{ $drawerId }}-radius_m" name="radius_m" value="{{ $radius }}"
                    type="number" step="1" min="20" max="1000" required aria-describedby="{{ $drawerId }}-radius-hint{{ $activeForm && $errors->has('radius_m') ? ' '.$drawerId.'-radius-error' : '' }}"
                    @if ($activeForm && $errors->has('radius_m')) aria-invalid="true" @endif>
            </div>
            <span id="{{ $drawerId }}-radius-hint" class="sr-only">Radius dalam meter, 20 sampai 1000.</span>
            @if ($activeForm)
                @error('radius_m')<p id="{{ $drawerId }}-radius-error" class="admin-field-error error">{{ $message }}</p>@enderror
            @endif
        </div>
    </div>
    <fieldset class="wfh-validity drawer-field" data-wfh-validity="{{ $today->toDateString() }}"
        aria-describedby="{{ $drawerId }}-validity-hint">
        <legend>Masa berlaku</legend>
        <div class="wfh-form-grid">
            @foreach (['valid_from' => 'Mulai', 'valid_until' => 'Sampai'] as $field => $label)
                <div class="drawer-field">
                    <label for="{{ $drawerId }}-{{ $field }}">{{ $label }}</label>
                    <input type="date" id="{{ $drawerId }}-{{ $field }}" name="{{ $field }}" value="{{ $dates[$field] }}"
                        @required($field === 'valid_from')
                        @if ($activeForm && $errors->has($field)) aria-invalid="true" aria-describedby="{{ $drawerId }}-{{ $field }}-error" @endif>
                    @if ($activeForm)
                        @error($field)<p id="{{ $drawerId }}-{{ $field }}-error" class="admin-field-error error">{{ $message }}</p>@enderror
                    @endif
                </div>
            @endforeach
        </div>
        <div class="wfh-chips" role="group" aria-label="Pilihan masa berlaku">
            @foreach (['today' => 'Hari ini saja', 'week' => '1 minggu', 'month' => '1 bulan', 'open' => 'Tanpa batas'] as $preset => $label)
                <button type="button" data-wfh-preset="{{ $preset }}"
                    aria-pressed="{{ $preset === 'open' && $dates['valid_from'] !== '' && $dates['valid_until'] === '' ? 'true' : 'false' }}">{{ $label }}</button>
            @endforeach
        </div>
        <p id="{{ $drawerId }}-validity-hint" class="quiet wfh-map-note">Di luar tanggal ini pegawai tidak bisa presensi dari lokasi ini.</p>
    </fieldset>
    <div class="drawer-field">
        <label for="{{ $drawerId }}-coordinates">Tempel koordinat atau tautan Google Maps</label>
        <input id="{{ $drawerId }}-coordinates" data-wfh-coordinates type="text" placeholder="-6.2088, 106.8456"
            autocomplete="off" spellcheck="false" aria-describedby="{{ $drawerId }}-coordinates-help">
        <p id="{{ $drawerId }}-coordinates-help" class="wfh-map-note" data-wfh-coordinate-help role="status"></p>
    </div>
    <div class="wfh-map-field">
        <input type="hidden" name="latitude" value="{{ $latitude }}">
        <input type="hidden" name="longitude" value="{{ $longitude }}">
        <div class="map wfh-map" data-office-map data-wfh-map data-center-lat="{{ $center?->latitude }}"
            data-center-lng="{{ $center?->longitude }}" role="region" aria-label="Peta untuk memilih titik WFH"
            aria-describedby="{{ $drawerId }}-point{{ $activeForm && $errors->has('latitude') ? ' '.$drawerId.'-latitude-error' : '' }}{{ $activeForm && $errors->has('longitude') ? ' '.$drawerId.'-longitude-error' : '' }}"></div>
        <p id="{{ $drawerId }}-point" class="wfh-map-note" data-office-coordinates role="status">
            {{ $hasPoint ? 'Titik: '.number_format((float) $latitude, 5, '.', '').', '.number_format((float) $longitude, 5, '.', '') : 'Belum ada titik. Klik peta atau tempel koordinat.' }}
        </p>
        @if ($activeForm)
            @foreach (['latitude', 'longitude'] as $field)
                @error($field)<p id="{{ $drawerId }}-{{ $field }}-error" class="admin-field-error error">{{ $message }}</p>@enderror
            @endforeach
        @endif
        <p class="wfh-map-note" data-map-status role="status"></p>
    </div>
    @if ($record)
        <input type="hidden" name="is_active" value="0">
        <label class="wfh-switch">
            <input type="checkbox" role="switch" name="is_active" value="1" @checked($wfhValue('is_active') === '1')
                @if ($activeForm && $errors->has('is_active')) aria-invalid="true" aria-describedby="{{ $drawerId }}-is_active-error" @endif>
            Lokasi aktif
        </label>
        @if ($activeForm)
            @error('is_active')<p id="{{ $drawerId }}-is_active-error" class="admin-field-error error">{{ $message }}</p>@enderror
        @endif
    @else
        <input type="hidden" name="is_active" value="1">
    @endif
@else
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
        @if (in_array($field, ['office_id', 'is_active', 'type'], true))
            @php
                $options = match ($field) {
                    'office_id' => ['' => 'Pilih kantor'] + $offices->pluck('name', 'id')->all(),
                    'type' => ['' => 'Pilih tipe'] + \App\Models\Holiday::TYPES,
                    'is_active' => ['1' => 'Aktif', '0' => 'Nonaktif'],
                };
            @endphp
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
                    type="number" step="1" min="1" max="5000"
                @elseif ($field === 'date')
                    type="date"
                @elseif ($catalog === 'hari-libur' && $field === 'name')
                    maxlength="120"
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
@elseif ($catalog === 'kantor')
    <p class="quiet">Klik peta untuk mengisi koordinat, atau masukkan lintang dan bujur di atas.</p>
    <p data-office-coordinates role="status"></p>
    <div class="map" data-office-map role="region" aria-label="Peta untuk memilih titik kantor"></div>
    <p data-map-status role="status"></p>
@endif
@endif
