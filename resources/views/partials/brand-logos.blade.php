<div class="brand-logos">
    @foreach (['pskp' => 'Logo Ditjen PSKP', 'atrbpn' => 'Logo Kementerian ATR/BPN'] as $logo => $alt)
        @include('partials.brand-logo', ['logo' => $logo, 'alt' => $alt])
    @endforeach
</div>
