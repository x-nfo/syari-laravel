<?php

namespace App\Filament\Resources\Orders\Actions;

use App\Models\Order;
use App\Models\User;
use App\Services\BankTransferService;
use DomainException;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Schemas\Components\Component;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\HtmlString;

class VerifyPaymentAction
{
    public static function modalHeading(Order $record): string
    {
        return "Verifikasi Lunas Pesanan #{$record->code}";
    }

    public static function modalDescription(Order $record): string
    {
        if ($record->hasPaymentReceipt()) {
            return 'Periksa bukti transfer dan nominal tagihan berikut sebelum menandai pesanan lunas.';
        }

        return 'Bukti transfer belum tersedia. Unggah bukti transfer terlebih dahulu (misalnya screenshot transfer atau konfirmasi WhatsApp) sebelum verifikasi lunas.';
    }

    /**
     * Build the modal form schema based on whether a payment receipt already exists.
     *
     * @return array<int, Component>
     */
    public static function formSchema(Order $record): array
    {
        $formattedTotal = 'Rp '.number_format((float) $record->grand_total, 0, ',', '.');
        $customerName = e($record->customer_name);
        $orderCode = e($record->code);

        $schema = [
            Placeholder::make('billing_summary')
                ->label('Nominal Tagihan')
                ->content(new HtmlString(
                    '<div class="space-y-1 text-sm">'
                    ."<div class=\"text-base font-semibold text-gray-950 dark:text-white\">{$formattedTotal}</div>"
                    ."<div class=\"text-gray-600 dark:text-gray-400\">Pesanan {$orderCode} &middot; {$customerName}</div>"
                    .'</div>'
                )),
        ];

        if ($record->hasPaymentReceipt()) {
            $schema[] = Placeholder::make('existing_receipt_preview')
                ->label('Bukti Transfer Tersimpan')
                ->content(static function () use ($record): HtmlString|string {
                    $url = $record->paymentReceiptUrl();
                    if ($url === null) {
                        return 'Bukti transfer tidak dapat dimuat.';
                    }

                    $safeUrl = e($url);
                    $uploadedAt = $record->payment_receipt_uploaded_at !== null
                        ? '<div class="text-xs text-gray-500">Diunggah pada '.$record->payment_receipt_uploaded_at->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB</div>'
                        : '';
                    $isPdf = str_ends_with(strtolower((string) $record->payment_receipt_path), '.pdf');
                    $previewHtml = $isPdf
                        ? ''
                        : "<div class=\"mt-2\"><img src=\"{$safeUrl}\" alt=\"Bukti Transfer\" style=\"max-height:320px;border-radius:8px;border:1px solid #e5e7eb;\" /></div>";

                    return new HtmlString(
                        '<div class="space-y-2">'
                        .$uploadedAt
                        ."<a href=\"{$safeUrl}\" target=\"_blank\" rel=\"noopener\" class=\"text-primary-600 underline font-medium\">Buka Bukti Transfer di Tab Baru &rarr;</a>"
                        .$previewHtml
                        .'</div>'
                    );
                });

            return $schema;
        }

        $schema[] = FileUpload::make('payment_receipt')
            ->label('Unggah Bukti Transfer')
            ->helperText('Wajib unggah bukti transfer (JPG, PNG, WEBP, atau PDF, maks. 5 MB).')
            ->acceptedFileTypes([
                'image/jpeg',
                'image/png',
                'image/webp',
                'application/pdf',
            ])
            ->maxSize(5120)
            ->storeFiles(false)
            ->required()
            ->validationMessages([
                'required' => 'Bukti transfer wajib diunggah sebelum memverifikasi lunas.',
            ]);

        return $schema;
    }

    /**
     * Execute payment verification with strict server-side receipt enforcement.
     *
     * @param  array<string, mixed>  $data
     */
    public static function execute(Order $record, array $data, ?User $actor): Order
    {
        $uploadedFile = $data['payment_receipt'] ?? null;

        if ($uploadedFile !== null && ! $uploadedFile instanceof UploadedFile) {
            throw new DomainException('File bukti transfer tidak valid.');
        }

        return app(BankTransferService::class)->verifyPayment(
            order: $record,
            actor: $actor,
            receiptFile: $uploadedFile,
            requireReceipt: true,
        );
    }
}
