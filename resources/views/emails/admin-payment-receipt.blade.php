@extends('emails.layouts.karima', ['title' => 'Bukti Pembayaran Diterima', 'locale' => 'id'])

@section('content')
    <p style="margin:0 0 12px;">Halo Admin Karima,</p>
    <p style="margin:0 0 16px;">
        Pelanggan <strong>{{ $order->customer_name }}</strong> ({{ $order->customer_email }}) telah mengunggah bukti transfer untuk pesanan <strong>#{{ $order->code }}</strong>.
    </p>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="6" style="background-color:#faf6f2;border-radius:6px;font-size:14px;margin-bottom:18px;">
        <tr>
            <td style="color:#6b6b6b;">Nomor Pesanan</td>
            <td align="right"><strong>#{{ $order->code }}</strong></td>
        </tr>
        <tr>
            <td style="color:#6b6b6b;">Total Tagihan</td>
            <td align="right" style="color:#7B4A2F;font-weight:700;">Rp {{ number_format($order->grand_total, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td style="color:#6b6b6b;">Waktu Upload</td>
            <td align="right">{{ $order->payment_receipt_uploaded_at?->setTimezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</td>
        </tr>
    </table>

    @if ($receiptUrl)
        <p style="text-align:center;margin:0 0 16px;">
            <a href="{{ $receiptUrl }}" style="display:inline-block;background-color:#7B4A2F;color:#ffffff;text-decoration:none;padding:12px 24px;border-radius:4px;font-size:14px;font-weight:700;">
                Lihat Bukti Transfer
            </a>
        </p>
    @endif

    <p style="text-align:center;margin:0;">
        <a href="{{ $adminOrderUrl }}" style="color:#7B4A2F;font-size:13px;">Buka Pesanan di Filament Admin &rarr;</a>
    </p>
@endsection
