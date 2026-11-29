<?php

namespace App\Enums;

enum OrderState: string
{
    case AwaitingPayment = 'awaiting_payment';
    case PaymentSubmitted = 'payment_submitted';
    case Paid = 'paid';
    case Processing = 'processing';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    /**
     * Explicit finite-state machine transition table.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::AwaitingPayment => [self::PaymentSubmitted, self::Paid, self::Cancelled],
            self::PaymentSubmitted => [self::Paid, self::AwaitingPayment, self::Cancelled],
            self::Paid => [self::Processing, self::Cancelled],
            self::Processing => [self::Shipped, self::Cancelled],
            self::Shipped => [self::Delivered],
            self::Delivered => [],
            self::Cancelled => [self::Refunded],
            self::Refunded => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    public function canUploadReceipt(): bool
    {
        return in_array($this, [self::AwaitingPayment, self::PaymentSubmitted], true);
    }

    public function canVerifyPayment(): bool
    {
        return in_array($this, [self::AwaitingPayment, self::PaymentSubmitted], true);
    }

    public function canRejectReceipt(): bool
    {
        return $this === self::PaymentSubmitted;
    }

    public function canStartProcessing(): bool
    {
        return $this === self::Paid;
    }

    public function canShip(): bool
    {
        return $this === self::Processing;
    }

    public function canMarkDelivered(): bool
    {
        return $this === self::Shipped;
    }

    public function canBeCancelledByCustomer(): bool
    {
        return $this === self::AwaitingPayment;
    }

    public function canBeCancelledByAdmin(): bool
    {
        return in_array($this, [
            self::AwaitingPayment,
            self::PaymentSubmitted,
            self::Paid,
            self::Processing,
        ], true);
    }

    public function canBeRefunded(): bool
    {
        return $this === self::Cancelled;
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Delivered, self::Refunded], true);
    }

    public function isCleanupEligible(): bool
    {
        return in_array($this, self::cleanupEligibleStates(), true);
    }

    /**
     * @return list<self>
     */
    public static function cleanupEligibleStates(): array
    {
        return [
            self::Paid,
            self::Delivered,
            self::Cancelled,
            self::Refunded,
        ];
    }

    /**
     * @return list<self>
     */
    public static function revenueStates(): array
    {
        return [
            self::Paid,
            self::Processing,
            self::Shipped,
            self::Delivered,
        ];
    }

    public function label(?string $locale = null): string
    {
        if ($locale === 'en') {
            return match ($this) {
                self::AwaitingPayment => 'Awaiting Payment',
                self::PaymentSubmitted => 'Payment Proof Uploaded',
                self::Paid => 'Payment Verified',
                self::Processing => 'Processing',
                self::Shipped => 'Shipped',
                self::Delivered => 'Delivered',
                self::Cancelled => 'Cancelled',
                self::Refunded => 'Refunded',
            };
        }

        return match ($this) {
            self::AwaitingPayment => 'Menunggu Pembayaran',
            self::PaymentSubmitted => 'Bukti Transfer Diupload',
            self::Paid => 'Pembayaran Terverifikasi',
            self::Processing => 'Sedang Diproses',
            self::Shipped => 'Dikirim',
            self::Delivered => 'Selesai',
            self::Cancelled => 'Dibatalkan',
            self::Refunded => 'Dana Dikembalikan',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::AwaitingPayment => 'warning',
            self::PaymentSubmitted => 'info',
            self::Paid, self::Delivered => 'success',
            self::Processing, self::Shipped => 'primary',
            self::Cancelled => 'danger',
            self::Refunded => 'gray',
        };
    }
}
