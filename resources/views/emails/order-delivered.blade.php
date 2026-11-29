@extends('emails.layouts.karima', ['title' => $locale === 'en' ? 'Order Completed' : 'Pesanan Selesai', 'locale' => $locale])

@section('content')
    <p style="margin:0 0 8px;">{{ $locale === 'en' ? 'Hello' : 'Halo' }} {{ $order->customer_name }},</p>
    <p style="margin:0 0 16px;">
        @if ($locale === 'en')
            Alhamdulillah, your order <strong>#{{ $order->code }}</strong> has been marked as delivered. Thank you for shopping with Karima! We would love to hear your review on the products you received.
        @else
            Alhamdulillah, pesanan Anda <strong>#{{ $order->code }}</strong> telah selesai diterima. Terima kasih telah berbelanja di Karima! Kami sangat menghargai ulasan Anda untuk produk yang telah diterima.
        @endif
    </p>
    <p style="margin:0;">
        <a href="{{ $orderUrl }}" style="display:inline-block;background-color:#7B4A2F;color:#ffffff;text-decoration:none;padding:12px 24px;border-radius:4px;font-size:14px;font-weight:700;">
            {{ $locale === 'en' ? 'View Order Summary' : 'Lihat Ringkasan Pesanan' }}
        </a>
    </p>
@endsection
