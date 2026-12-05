@php
    $setting = \App\Models\SiteSetting::current();
    $logoLight = $setting->logoUrl();
    $logoDark = $setting->logoWhiteUrl();
@endphp

<div class="veloce-auth-logo">
    @if (filled($logoLight))
        <img
            src="{{ $logoLight }}"
            alt="{{ $setting->store_name }}"
            class="veloce-auth-logo-light"
        />

        @if (filled($logoDark) && $logoDark !== $logoLight)
            <img
                src="{{ $logoDark }}"
                alt="{{ $setting->store_name }}"
                class="veloce-auth-logo-dark"
            />
        @endif
    @else
        {{ view('filament.brand.logo') }}
    @endif
</div>