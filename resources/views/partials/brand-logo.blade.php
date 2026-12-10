<picture>
    <source type="image/webp" srcset="{{ asset("images/logo-$logo-$standard.webp") }} 1x, {{ asset("images/logo-$logo-$retina.webp") }} 2x">
    <img src="{{ asset("images/logo-$logo-$standard.png") }}"
        srcset="{{ asset("images/logo-$logo-$standard.png") }} 1x, {{ asset("images/logo-$logo-$retina.png") }} 2x"
        width="{{ $size }}" height="{{ $size }}" alt="{{ $alt }}">
</picture>
