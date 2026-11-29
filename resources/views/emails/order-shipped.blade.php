@extends('emails.layouts.karima', ['title' => $locale === 'en' ? 'Order Shipped' : 'Pesanan Dikirim', 'locale' => $locale])

@section('content')
    <p style="margin:0 0 8px;">{{ $locale === 'en' ? 'Hello' : 'Halo' }} {{ $order->customer_name }},</p>
    <p style="margin:0 0 16px;">
        @if ($locale === 'en')
            Good news! Your order <strong>#{{ $order->code }}</strong> has been shipped.
        @else
            Kabar baik! Pesanan Anda <strong>#{{ $order->code }}</strong> telah dikirim.
        @endif
    </p>
    <div style="background-color:#faf6f2;border:1px solid #e8ddd5;border-radius:8px;padding:16px;margin-bottom:18px;font-size:14px;">
        @if ($order->shipping_courier)
            <p style="margin:0 0 6px;">
                <strong>{{ $locale === 'en' ? 'Courier' : 'Kurir' }}:</strong>
                {{ strtoupper($order->shipping_courier) }} {{ $order->shipping_service ?? '' }}
            </p>
        @endif
        @if ($order->shipping_tracking_number)
            <p style="margin:0;">
                <strong>{{ $locale === 'en' ? 'Tracking Number' : 'Nomor Resi' }}:</strong>
                <span style="font-family:monospace;font-weight:700;color:#7B4A2F;">{{ $order->shipping_tracking_number }}</span>
            </p>
        @endif
    </div>
    <p style="margin:0;">
        <a href="{{ $orderUrl }}" style="display:inline-block;background-color:#7B4A2F;color:#ffffff;text-decoration:none;padding:12px 24px;border-radius:4px;font-size:14px;font-weight:700;">
            {{ $locale === 'en' ? 'View Order Details' : 'Lihat Detail Pesanan' }}
        </a>
    </p>
@endsection
