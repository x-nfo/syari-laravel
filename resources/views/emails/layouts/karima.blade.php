<!DOCTYPE html>
<html lang="{{ $locale ?? 'id' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'Karima Syari' }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f5f0eb;font-family:'Lato',Arial,sans-serif;color:#3d3d3d;line-height:1.7;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#f5f0eb;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellspacing="0" cellpadding="0" style="max-width:600px;width:100%;background-color:#ffffff;border-radius:8px;overflow:hidden;">
                    <tr>
                        <td style="background-color:#7B4A2F;height:4px;font-size:0;line-height:0;">&nbsp;</td>
                    </tr>
                    @php
                        $siteSetting = \App\Models\SiteSetting::current();
                        $logoUrl = $siteSetting?->logoUrl();
                    @endphp
                    <tr>
                        <td align="center" style="padding:20px 30px 10px;">
                            @if (filled($logoUrl))
                                <a href="{{ config('app.url') }}" style="text-decoration:none;">
                                    <img src="{{ $logoUrl }}" alt="Karima Syari" width="180" style="display:inline-block;max-width:180px;height:auto;border:0;outline:none;text-decoration:none;" />
                                </a>
                            @else
                                <a href="{{ config('app.url') }}" style="text-decoration:none;color:#7B4A2F;font-family:Georgia,serif;font-size:24px;font-weight:600;letter-spacing:2px;">
                                    KARIMA SYARI
                                </a>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:0 30px 14px;border-bottom:1px solid #e8ddd5;">
                            <h1 style="margin:0;font-family:Georgia,serif;font-size:20px;font-weight:500;color:#7B4A2F;letter-spacing:0.5px;">
                                {{ $title ?? 'Karima Syari' }}
                            </h1>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px 32px;">
                            @yield('content')
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:18px 30px;background-color:#faf6f2;border-top:1px solid #e8ddd5;font-size:12px;color:#9b7b6a;">
                            &copy; {{ date('Y') }} Karima Syari. All rights reserved.<br>
                            <a href="{{ config('app.url') }}" style="color:#7B4A2F;text-decoration:none;">karimasyari.com</a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
