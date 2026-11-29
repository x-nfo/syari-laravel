@extends('emails.layouts.karima', ['title' => 'Pesan Kontak Baru', 'locale' => 'id'])

@section('content')
    <p style="margin:0 0 12px;">Pesan baru dari halaman Kontak Karima Syari:</p>
    <table role="presentation" width="100%" cellspacing="0" cellpadding="6" style="background-color:#faf6f2;border-radius:6px;font-size:14px;margin-bottom:16px;">
        <tr>
            <td style="color:#6b6b6b;">Nama</td>
            <td><strong>{{ $senderName }}</strong></td>
        </tr>
        <tr>
            <td style="color:#6b6b6b;">Email</td>
            <td>{{ $senderEmail }}</td>
        </tr>
        @if ($subjectLine)
            <tr>
                <td style="color:#6b6b6b;">Subjek</td>
                <td>{{ $subjectLine }}</td>
            </tr>
        @endif
    </table>
    <div style="white-space:pre-line;font-size:14px;color:#3d3d3d;">{{ $messageBody }}</div>
@endsection
