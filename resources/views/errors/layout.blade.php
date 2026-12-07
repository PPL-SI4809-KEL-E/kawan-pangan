{{-- PSKE-141 · Layout halaman error kustom Design System v3 (acuan PSKE-65 / keadaan-khusus.html) --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#F2F3EF">
    <title>@yield('title') | Kawan Pangan</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap">
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/design-system.css'])
    @endif
    <style>
        .err-shell {
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: var(--space-6, 24px) var(--space-4, 16px);
            background: var(--color-canvas, #F2F3EF);
            color: var(--color-text, #17201C);
            font-family: var(--font-sans, "Instrument Sans", system-ui, sans-serif);
        }
        .err-wrap {
            width: 100%;
            max-width: 520px;
            display: grid;
            gap: var(--space-4, 16px);
        }
        .err-brand {
            display: inline-flex;
            align-items: center;
            gap: var(--space-2, 8px);
            color: var(--color-text, #17201C);
            text-decoration: none;
            font-weight: 600;
            font-size: var(--font-size-md, 16px);
        }
        .err-brand-mark {
            display: grid;
            place-items: center;
            width: 32px;
            height: 32px;
            border-radius: var(--radius-md, 8px);
            background: var(--color-primary, #0E5E6F);
            color: #FFFFFF;
            font-size: var(--font-size-xs, 12px);
            font-weight: 700;
            letter-spacing: 0.02em;
        }
        .err-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: var(--space-3, 12px);
            margin-bottom: var(--space-4, 16px);
        }
        .err-code {
            font-family: var(--font-mono, ui-monospace, monospace);
            font-size: var(--font-size-xs, 12px);
            color: var(--color-text-muted, #56605B);
        }
    </style>
</head>
<body>
@include('layouts.partials.ikon')
@php
    $pengguna = rescue(fn () => auth()->user(), null, false);
    $tautanPanel = null;
    if ($pengguna) {
        $tautanPanel = match ($pengguna->role?->value ?? null) {
            'SUPERADMIN' => url('/admin'),
            'KEPALA_WILAYAH' => url('/panel/wilayah'),
            'BADAN_RESMI' => url('/panel/instansi'),
            default => null,
        };
    }
@endphp
<main class="err-shell" id="content">
    <div class="err-wrap">
        <a class="err-brand" href="{{ url('/') }}">
            <span class="err-brand-mark" aria-hidden="true">KP</span>
            <span>Kawan Pangan</span>
        </a>

        <section class="sheet" aria-labelledby="err-judul">
            <div class="sheet-section">
                <div class="err-meta">
                    <span class="badge @yield('badge', 'badge-netral')">@yield('label_status')</span>
                    <span class="err-code">Kode @yield('code')</span>
                </div>

                <div class="state @yield('state_class')">
                    <span class="state-icon" aria-hidden="true">
                        <svg class="icon"><use href="@yield('ikon', '#i-alert')"/></svg>
                    </span>
                    <div class="state-content">
                        <h1 class="state-title" id="err-judul">@yield('heading')</h1>
                        <p class="state-text">@yield('message')</p>
                        <div class="state-actions cluster">
                            @if ($tautanPanel)
                                <a class="btn btn-primary btn-sm" href="{{ $tautanPanel }}">Kembali ke panel saya</a>
                                <a class="btn btn-secondary btn-sm" href="{{ url('/') }}">Ke beranda</a>
                            @else
                                <a class="btn btn-primary btn-sm" href="{{ url('/') }}">Kembali ke beranda</a>
                                @hasSection('extra_action')
                                    @yield('extra_action')
                                @endif
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</main>
</body>
</html>
