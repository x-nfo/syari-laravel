<!doctype html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#4a201e">
    <title>{{ $title }} — {{ $storeName }}</title>
    <meta name="description" content="{{ $message }}">
    <meta property="og:title" content="{{ $title }} — {{ $storeName }}">
    <meta property="og:description" content="{{ $message }}">
    <meta property="og:type" content="website">
    <style>
        :root {
            --brand: #4a201e;
            --brand-soft: #8c544f;
            --gold: #c5a059;
            --base: #f0ebe5;
            --ink: #261f1d;
            --muted: #6f625d;
            --line: rgba(74, 32, 30, .18);
            --serif: Georgia, "Times New Roman", serif;
            --sans: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        html { -webkit-text-size-adjust: 100%; }

        body {
            min-height: 100vh;
            min-height: 100svh;
            display: grid;
            place-items: center;
            padding: calc(2.5rem + env(safe-area-inset-top)) 1.25rem calc(2.5rem + env(safe-area-inset-bottom));
            background: radial-gradient(circle at 50% 0%, #f8f4ef 0%, var(--base) 55%, #e6ded4 100%);
            color: var(--ink);
            font-family: var(--sans);
            font-size: 1rem;
            line-height: 1.65;
            text-align: center;
        }

        .shell {
            width: 100%;
            max-width: 34rem;
            animation: rise .8s cubic-bezier(.19, 1, .22, 1) both;
        }

        @keyframes rise {
            from { opacity: 0; transform: translateY(14px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .brand {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: .75rem;
        }

        .brand img {
            display: block;
            width: auto;
            max-width: 12rem;
            height: 3rem;
            object-fit: contain;
        }

        .brand .mark {
            width: 3.5rem;
            height: 3.5rem;
            color: var(--brand);
        }

        .brand-name {
            font-family: var(--serif);
            font-size: 1.05rem;
            letter-spacing: .32em;
            text-transform: uppercase;
            color: var(--brand);
        }

        h1 {
            margin-top: 2.25rem;
            font-family: var(--serif);
            font-weight: 400;
            font-size: clamp(2rem, 9vw, 3rem);
            line-height: 1.15;
            color: var(--brand);
        }

        .lead {
            margin: 1rem auto 0;
            max-width: 28rem;
            color: var(--muted);
            font-size: .95rem;
        }

        .countdown {
            margin-top: 2.25rem;
        }

        .countdown-label {
            margin-bottom: .75rem;
            font-size: .68rem;
            font-weight: 700;
            letter-spacing: .28em;
            text-transform: uppercase;
            color: var(--brand-soft);
        }

        .units {
            display: flex;
            justify-content: center;
            gap: .5rem;
        }

        .unit {
            display: flex;
            flex-direction: column;
            align-items: center;
            min-width: 4rem;
            padding: .6rem .5rem .5rem;
            background: var(--brand);
            color: #fff;
            border-radius: .2rem;
        }

        .unit strong {
            font-family: "SFMono-Regular", ui-monospace, Menlo, Consolas, monospace;
            font-size: 1.25rem;
            font-variant-numeric: tabular-nums;
            line-height: 1;
        }

        .unit small {
            margin-top: .35rem;
            font-size: .56rem;
            letter-spacing: .16em;
            text-transform: uppercase;
            opacity: .8;
        }

        .cta {
            margin-top: 2.25rem;
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: .65rem;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 2.75rem;
            padding: .7rem 1.4rem;
            border: 1px solid var(--line);
            border-radius: .2rem;
            color: var(--brand);
            font-size: .72rem;
            font-weight: 700;
            letter-spacing: .22em;
            text-transform: uppercase;
            text-decoration: none;
            transition: background-color .2s ease, color .2s ease, border-color .2s ease;
        }

        .btn:hover,
        .btn:focus-visible {
            border-color: var(--brand);
        }

        .btn-primary {
            background: var(--brand);
            border-color: var(--brand);
            color: #fff;
        }

        .btn-primary:hover,
        .btn-primary:focus-visible {
            background: var(--brand-soft);
            border-color: var(--brand-soft);
        }

        .newsletter {
            margin-top: 2.5rem;
            padding-top: 2rem;
            border-top: 1px solid var(--line);
        }

        .newsletter h2 {
            font-family: var(--serif);
            font-weight: 400;
            font-size: 1.15rem;
            color: var(--brand);
        }

        .flash {
            margin-top: .75rem;
            font-size: .82rem;
        }

        .flash.ok { color: #2f6b4f; }
        .flash.err { color: #a3242a; }

        .newsletter form {
            display: flex;
            flex-direction: column;
            gap: .6rem;
            margin-top: 1rem;
        }

        .newsletter input {
            width: 100%;
            min-height: 2.75rem;
            padding: .7rem 1rem;
            border: 1px solid var(--line);
            border-radius: .2rem;
            background: #fff;
            color: var(--ink);
            font: inherit;
            font-size: .92rem;
        }

        .newsletter input:focus {
            outline: 2px solid var(--brand);
            outline-offset: 1px;
        }

        .newsletter button {
            min-height: 2.75rem;
            padding: .7rem 1.4rem;
            border: 0;
            border-radius: .2rem;
            background: var(--brand);
            color: #fff;
            font: inherit;
            font-size: .72rem;
            font-weight: 700;
            letter-spacing: .22em;
            text-transform: uppercase;
            cursor: pointer;
        }

        .newsletter button:hover { background: var(--brand-soft); }

        .hours {
            margin-top: 2rem;
            font-size: .78rem;
            color: var(--muted);
        }

        .sr-only {
            position: absolute;
            width: 1px;
            height: 1px;
            padding: 0;
            margin: -1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border: 0;
        }

        @media (min-width: 30rem) {
            .newsletter form {
                flex-direction: row;
                gap: .5rem;
            }

            .newsletter input { flex: 1; }
        }

        @media (prefers-reduced-motion: reduce) {
            .shell { animation: none; }
        }
    </style>
</head>
<body>
    @php
        $launch = $countdownDate instanceof \Carbon\CarbonInterface && $countdownDate->isFuture() ? $countdownDate : null;
        $remaining = $launch ? max(0, (int) now()->diffInSeconds($launch, false)) : 0;
        $two = static fn (int $value): string => str_pad((string) $value, 2, '0', STR_PAD_LEFT);
    @endphp

    <main class="shell">
        <header class="brand">
            @if ($logoUrl)
                <img src="{{ $logoUrl }}" alt="{{ $storeName }}">
            @else
                <svg class="mark" viewBox="0 0 64 64" aria-hidden="true">
                    <circle cx="32" cy="32" r="29" fill="none" stroke="currentColor" stroke-width="1.4" opacity=".35"/>
                    <path fill="currentColor" fill-rule="evenodd" d="M40.5 15.5a18 18 0 1 0 8.5 25.2A21 21 0 0 1 40.5 15.5Z"/>
                </svg>
                <span class="brand-name">{{ $storeName }}</span>
            @endif
        </header>

        <h1>{{ $title }}</h1>
        <p class="lead">{{ $message }}</p>

        @if ($launch)
            <section class="countdown" data-target="{{ $launch->toIso8601String() }}" aria-label="{{ $locale === 'en' ? 'Time until launch' : 'Waktu menuju peluncuran' }}">
                <p class="countdown-label">{{ $locale === 'en' ? 'Opening in' : 'Dibuka dalam' }}</p>
                <div class="units">
                    <div class="unit">
                        <strong data-unit="days">{{ $two(intdiv($remaining, 86400)) }}</strong>
                        <small>{{ $locale === 'en' ? 'Days' : 'Hari' }}</small>
                    </div>
                    <div class="unit">
                        <strong data-unit="hours">{{ $two(intdiv($remaining % 86400, 3600)) }}</strong>
                        <small>{{ $locale === 'en' ? 'Hours' : 'Jam' }}</small>
                    </div>
                    <div class="unit">
                        <strong data-unit="minutes">{{ $two(intdiv($remaining % 3600, 60)) }}</strong>
                        <small>{{ $locale === 'en' ? 'Minutes' : 'Menit' }}</small>
                    </div>
                    <div class="unit">
                        <strong data-unit="seconds">{{ $two($remaining % 60) }}</strong>
                        <small>{{ $locale === 'en' ? 'Seconds' : 'Detik' }}</small>
                    </div>
                </div>
            </section>
        @endif

        @if ($whatsappUrl || $email || $instagramUrl || $tiktokUrl)
            <nav class="cta" aria-label="{{ $locale === 'en' ? 'Contact us' : 'Hubungi kami' }}">
                @if ($whatsappUrl)
                    <a class="btn btn-primary" href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer">WhatsApp</a>
                @endif
                @if ($email)
                    <a class="btn" href="mailto:{{ $email }}">Email</a>
                @endif
                @if ($instagramUrl)
                    <a class="btn" href="{{ $instagramUrl }}" target="_blank" rel="noopener noreferrer">Instagram</a>
                @endif
                @if ($tiktokUrl)
                    <a class="btn" href="{{ $tiktokUrl }}" target="_blank" rel="noopener noreferrer">TikTok</a>
                @endif
            </nav>
        @endif

        <section class="newsletter">
            <h2>{{ $locale === 'en' ? 'Be the first to know when we launch' : 'Jadi yang pertama tahu saat kami dibuka' }}</h2>

            @if (session('success'))
                <p class="flash ok" role="status">{{ session('success') }}</p>
            @endif
            @if ($errors->any())
                <p class="flash err" role="alert">{{ $errors->first() }}</p>
            @endif

            <form action="{{ route('api.newsletter.subscribe') }}" method="post">
                @csrf
                <label class="sr-only" for="newsletter-email">{{ $locale === 'en' ? 'Email address' : 'Alamat email' }}</label>
                <input
                    id="newsletter-email"
                    type="email"
                    name="email"
                    value="{{ old('email') }}"
                    placeholder="{{ $locale === 'en' ? 'you@example.com' : 'nama@email.com' }}"
                    maxlength="150"
                    autocomplete="email"
                    required
                >
                <button type="submit">{{ $locale === 'en' ? 'Notify me' : 'Beri tahu saya' }}</button>
            </form>
        </section>

        @if ($csHours)
            <p class="hours">{{ $csHours }}</p>
        @endif
    </main>

    <script>
        (function () {
            var box = document.querySelector('.countdown[data-target]');
            if (!box) return;
            var target = new Date(box.getAttribute('data-target')).getTime();
            if (isNaN(target)) { box.remove(); return; }
            var units = {
                days: box.querySelector('[data-unit="days"]'),
                hours: box.querySelector('[data-unit="hours"]'),
                minutes: box.querySelector('[data-unit="minutes"]'),
                seconds: box.querySelector('[data-unit="seconds"]')
            };
            var pad = function (value) { return String(value).padStart(2, '0'); };
            var timer = null;
            function tick() {
                var diff = target - Date.now();
                if (diff <= 0) { box.remove(); clearInterval(timer); return; }
                var total = Math.floor(diff / 1000);
                units.days.textContent = pad(Math.floor(total / 86400));
                units.hours.textContent = pad(Math.floor((total % 86400) / 3600));
                units.minutes.textContent = pad(Math.floor((total % 3600) / 60));
                units.seconds.textContent = pad(total % 60);
            }
            timer = setInterval(tick, 1000);
            tick();
        })();
    </script>
</body>
</html>