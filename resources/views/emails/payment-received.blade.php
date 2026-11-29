@extends('emails.layouts.karima', ['title' => $locale === 'en' ? 'Payment Verified' : 'Pembayaran Terverifikasi', 'locale' => $locale])

@section('content')
    <p style="margin:0 0 8px;">{{ $locale === 'en' ? 'Hello' : 'Halo' }} {{ $order->customer_name }},</p>
    <p style="margin:0 0 16px;">
        @if ($locale === 'en')
            Alhamdulillah, your payment for order <strong>#{{ $order->code }}</strong> (Rp {{ number_format($order->grand_total, 0, ',', '.') }}) has been verified. We are preparing your order for shipment.
        @else
            Alhamdulillah, pembayaran Anda untuk pesanan <strong>#{{ $order->code }}</strong> sebesar <strong>Rp {{ number_format($order->grand_total, 0, ',', '.') }}</strong> telah kami verifikasi. Pesanan Anda segera kami proses untuk pengiriman.
        @endif
    </p>
@endsection
