@extends('emails.layouts.karima', ['title' => $locale === 'en' ? 'Order Cancelled' : 'Pesanan Dibatalkan', 'locale' => $locale])

@section('content')
    <p style="margin:0 0 8px;">{{ $locale === 'en' ? 'Hello' : 'Halo' }} {{ $order->customer_name }},</p>
    <p style="margin:0 0 16px;">
        @if ($locale === 'en')
            Your order <strong>#{{ $order->code }}</strong> has been cancelled.
        @else
            Pesanan Anda <strong>#{{ $order->code }}</strong> telah dibatalkan.
        @endif
    </p>
    @if ($order->cancel_reason)
        <p style="margin:0;font-size:13px;color:#6b6b6b;">
            {{ $locale === 'en' ? 'Reason' : 'Alasan' }}: {{ $order->cancel_reason }}
        </p>
    @endif
@endsection
