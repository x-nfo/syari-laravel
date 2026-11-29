@extends('emails.layouts.karima', ['title' => $locale === 'en' ? 'Payment Instructions' : 'Instruksi Pembayaran', 'locale' => $locale])

@section('content')
    <p style="margin:0 0 8px;">{{ $locale === 'en' ? 'Hello' : 'Halo' }} {{ $order->customer_name }},</p>
    <p style="margin:0 0 18px;">
        @if ($locale === 'en')
            Thank you for shopping at Karima. We have received your order <strong>#{{ $order->code }}</strong>.
        @else
            Terima kasih telah berbelanja di Karima. Pesanan <strong>#{{ $order->code }}</strong> telah kami terima.
        @endif
    </p>

    <div style="background-color:#faf6f2;border:1px solid #e8ddd5;border-radius:8px;padding:20px;text-align:center;margin-bottom:20px;">
        <div style="font-size:11px;color:#9b7b6a;text-transform:uppercase;letter-spacing:1px;">
            {{ $locale === 'en' ? 'Total Payment' : 'Total Pembayaran' }}
        </div>
        <div style="font-size:24px;font-weight:800;color:#7B4A2F;margin:4px 0 12px;">
            Rp {{ number_format($order->grand_total, 0, ',', '.') }}
        </div>
        <hr style="border:none;border-top:1px solid #e8ddd5;margin:12px 0;">
        <div style="font-size:13px;color:#3d3d3d;margin-bottom:4px;">
            {{ $locale === 'en' ? 'Please transfer to the following account:' : 'Silakan transfer ke rekening:' }}
        </div>
        <div style="font-size:15px;font-weight:700;color:#2c1f16;">{{ $bankName }}</div>
        <div style="font-size:20px;font-weight:800;color:#7B4A2F;margin:4px 0;">{{ $bankAccountNumber }}</div>
        <div style="font-size:13px;font-weight:600;color:#2c1f16;margin-bottom:8px;">a.n. {{ $bankAccountHolder }}</div>
        <div style="font-size:12px;color:#7B4A2F;margin-bottom:14px;">
            @if (! empty($paymentExpiresAt))
                @if ($locale === 'en')
                    Please complete payment before <strong>{{ $paymentExpiresAt }}</strong>.
                @else
                    Mohon selesaikan pembayaran sebelum <strong>{{ $paymentExpiresAt }}</strong>.
                @endif
            @elseif ($locale === 'en')
                Please complete payment within <strong>{{ $paymentExpiryHours ?? 24 }} hours</strong>.
            @else
                Mohon selesaikan pembayaran dalam <strong>{{ $paymentExpiryHours ?? 24 }} jam</strong>.
            @endif
        </div>
        @if (! empty($paymentInstructions))
            <div style="font-size:12px;color:#4a3d35;margin-bottom:14px;line-height:1.5;">
                {{ $paymentInstructions }}
            </div>
        @endif
        <a href="{{ $confirmUrl }}" style="display:inline-block;background-color:#7B4A2F;color:#ffffff;text-decoration:none;padding:12px 24px;border-radius:4px;font-size:14px;font-weight:700;">
            {{ $locale === 'en' ? 'Confirm Payment' : 'Konfirmasi Pembayaran' }}
        </a>
        <div style="font-size:11px;color:#9b7b6a;margin-top:8px;">
            @if ($locale === 'en')
                *Include order code {{ $order->code }} in the transfer note.
            @else
                *Cantumkan kode pesanan {{ $order->code }} pada berita transfer.
            @endif
        </div>
    </div>

    <h3 style="font-family:Georgia,serif;font-size:17px;color:#7B4A2F;margin:0 0 10px;">
        {{ $locale === 'en' ? 'Order Summary' : 'Ringkasan Pesanan' }}
    </h3>
    <table role="presentation" width="100%" cellspacing="0" cellpadding="6" style="border-collapse:collapse;font-size:14px;margin-bottom:16px;">
        @foreach ($order->items as $item)
            <tr style="border-bottom:1px solid #f0e8e0;">
                <td>{{ $item->product_name }} ({{ $item->variant_name }}) &times; {{ $item->quantity }}</td>
                <td align="right" style="color:#7B4A2F;font-weight:600;">Rp {{ number_format($item->line_total, 0, ',', '.') }}</td>
            </tr>
        @endforeach
        @if ($order->discount_total > 0)
            <tr>
                <td style="color:#6b6b6b;">{{ $locale === 'en' ? 'Discount' : 'Diskon' }}</td>
                <td align="right" style="color:#15803d;">-Rp {{ number_format($order->discount_total, 0, ',', '.') }}</td>
            </tr>
        @endif
        <tr>
            <td style="color:#6b6b6b;">{{ $locale === 'en' ? 'Shipping' : 'Ongkos Kirim' }}</td>
            <td align="right">Rp {{ number_format($order->shipping_total, 0, ',', '.') }}</td>
        </tr>
        @if ($order->tax_enabled && ! $order->tax_inclusive && $order->tax_total > 0)
            <tr>
                <td style="color:#6b6b6b;">{{ $order->tax_name ?: 'PPN' }} ({{ \App\Services\TaxService::formatRate($order->tax_rate) }}%)</td>
                <td align="right">Rp {{ number_format($order->tax_total, 0, ',', '.') }}</td>
            </tr>
        @endif
        <tr>
            <td style="font-weight:700;color:#7B4A2F;padding-top:10px;">Total</td>
            <td align="right" style="font-weight:700;color:#7B4A2F;padding-top:10px;">Rp {{ number_format($order->grand_total, 0, ',', '.') }}</td>
        </tr>
        @if ($order->tax_enabled && $order->tax_inclusive && $order->tax_total > 0)
            <tr>
                <td colspan="2" align="right" style="font-size:11px;color:#6b6b6b;padding-top:2px;">
                    {{ $locale === 'en' ? 'Includes' : 'Termasuk' }} {{ $order->tax_name ?: 'PPN' }} {{ \App\Services\TaxService::formatRate($order->tax_rate) }}%: Rp {{ number_format($order->tax_total, 0, ',', '.') }} (DPP Rp {{ number_format($order->taxable_amount, 0, ',', '.') }})
                </td>
            </tr>
        @endif
    </table>

    @if ($activationUrl)
        <div style="background-color:#faf6f2;border-radius:6px;padding:16px;text-align:center;margin-top:18px;">
            <p style="margin:0 0 10px;font-size:13px;">
                @if ($locale === 'en')
                    Activate your Karima account to easily track your order and view shopping history.
                @else
                    Aktifkan akun Karima Anda untuk mempermudah pelacakan pesanan dan melihat riwayat belanja.
                @endif
            </p>
            <a href="{{ $activationUrl }}" style="display:inline-block;border:1px solid #7B4A2F;color:#7B4A2F;text-decoration:none;padding:10px 18px;border-radius:4px;font-size:13px;font-weight:700;">
                {{ $locale === 'en' ? 'ACTIVATE ACCOUNT & SET PASSWORD' : 'AKTIFKAN AKUN & ATUR PASSWORD' }}
            </a>
        </div>
    @endif
@endsection
