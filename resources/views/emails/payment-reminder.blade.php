@extends('emails.layouts.karima', ['title' => $locale === 'en' ? 'Payment Reminder' : 'Pengingat Pembayaran', 'locale' => $locale])

@section('content')
    <p style="margin:0 0 8px;">{{ $locale === 'en' ? 'Hello' : 'Halo' }} {{ $order->customer_name }},</p>
    <p style="margin:0 0 18px;">
        @if ($locale === 'en')
            This is a friendly reminder that your order <strong>#{{ $order->code }}</strong> is still awaiting payment. Please complete your transfer before the deadline so your reserved items are not automatically cancelled.
        @else
            Kami mengingatkan bahwa pesanan Anda <strong>#{{ $order->code }}</strong> masih menunggu pembayaran. Mohon segera selesaikan transfer sebelum batas waktu berakhir agar pesanan tidak dibatalkan otomatis oleh sistem.
        @endif
    </p>

    <div style="background-color:#faf6f2;border:1px solid #e8ddd5;border-radius:8px;padding:20px;text-align:center;margin-bottom:20px;">
        <div style="font-size:11px;color:#9b7b6a;text-transform:uppercase;letter-spacing:1px;">
            {{ $locale === 'en' ? 'Total Payment' : 'Total Pembayaran' }}
        </div>
        <div style="font-size:24px;font-weight:800;color:#7B4A2F;margin:4px 0 8px;">
            Rp {{ number_format($order->grand_total, 0, ',', '.') }}
        </div>
        @if (! empty($paymentExpiresAt))
            <div style="display:inline-block;background-color:#fef3c7;color:#92400e;border:1px solid #fde68a;border-radius:999px;padding:4px 12px;font-size:12px;font-weight:700;margin-bottom:12px;">
                {{ $locale === 'en' ? 'Pay before' : 'Bayar sebelum' }}: {{ $paymentExpiresAt }}
            </div>
        @endif
        <hr style="border:none;border-top:1px solid #e8ddd5;margin:12px 0;">
        <div style="font-size:15px;font-weight:700;color:#2c1f16;">{{ $bankName }}</div>
        <div style="font-size:20px;font-weight:800;color:#7B4A2F;margin:4px 0;">{{ $bankAccountNumber }}</div>
        <div style="font-size:13px;font-weight:600;color:#2c1f16;margin-bottom:14px;">a.n. {{ $bankAccountHolder }}</div>
        @if (! empty($paymentInstructions))
            <div style="font-size:12px;color:#4a3d35;margin-bottom:14px;line-height:1.5;">
                {{ $paymentInstructions }}
            </div>
        @endif
        <a href="{{ $confirmUrl }}" style="display:inline-block;background-color:#7B4A2F;color:#ffffff;text-decoration:none;padding:12px 24px;border-radius:4px;font-size:14px;font-weight:700;">
            {{ $locale === 'en' ? 'Upload Transfer Proof' : 'Unggah Bukti Transfer' }}
        </a>
    </div>
@endsection
