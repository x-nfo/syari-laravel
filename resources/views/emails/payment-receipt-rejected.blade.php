@extends('emails.layouts.karima', ['title' => $locale === 'en' ? 'Payment Proof Rejected' : 'Bukti Transfer Ditolak', 'locale' => $locale])

@section('content')
    <p style="margin:0 0 8px;">{{ $locale === 'en' ? 'Hello' : 'Halo' }} {{ $order->customer_name }},</p>
    <p style="margin:0 0 16px;">
        @if ($locale === 'en')
            We could not verify the payment receipt for your order <strong>#{{ $order->code }}</strong>. Please upload a clear and valid transfer proof so we can process your order.
        @else
            Mohon maaf, kami belum dapat memverifikasi bukti transfer untuk pesanan <strong>#{{ $order->code }}</strong>. Silakan unggah ulang bukti transfer yang jelas dan sesuai nominal agar pesanan Anda dapat segera diproses.
        @endif
    </p>
    <div style="background-color:#fef2f2;border:1px solid #fecaca;border-radius:6px;padding:14px;margin-bottom:18px;font-size:13px;color:#991b1b;">
        <strong>{{ $locale === 'en' ? 'Reason' : 'Alasan' }}:</strong> {{ $reason }}
    </div>
    @if (! empty($paymentExpiresAt))
        <p style="margin:0 0 16px;font-size:13px;color:#7B4A2F;">
            @if ($locale === 'en')
                Your payment deadline has been extended until <strong>{{ $paymentExpiresAt }}</strong>.
            @else
                Batas waktu unggah ulang pembayaran Anda diperpanjang hingga <strong>{{ $paymentExpiresAt }}</strong>.
            @endif
        </p>
    @endif
    <p style="margin:0;">
        <a href="{{ $confirmUrl }}" style="display:inline-block;background-color:#7B4A2F;color:#ffffff;text-decoration:none;padding:12px 24px;border-radius:4px;font-size:14px;font-weight:700;">
            {{ $locale === 'en' ? 'Re-upload Payment Proof' : 'Unggah Ulang Bukti Transfer' }}
        </a>
    </p>
@endsection
