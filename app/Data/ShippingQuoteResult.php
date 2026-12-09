<?php

declare(strict_types=1);

namespace App\Data;

final readonly class ShippingQuoteResult
{
    public const string STATUS_OK = 'ok';

    public const string STATUS_STALE_FALLBACK = 'stale_fallback';

    public const string STATUS_EMPTY = 'empty';

    public const string STATUS_ERROR = 'error';

    /**
     * @param  array<int, array{id: string, courier_code: string, courier_name: string, service: string, description: string, cost: int, etd: string}>  $options
     */
    public function __construct(
        public string $status,
        public array $options,
        public int $weightGrams,
        public ?string $userMessage = null,
        public ?string $errorCode = null,
    ) {}

    public function isError(): bool
    {
        return $this->status === self::STATUS_ERROR;
    }

    public function isStaleFallback(): bool
    {
        return $this->status === self::STATUS_STALE_FALLBACK;
    }

    public function isEmpty(): bool
    {
        return $this->status === self::STATUS_EMPTY;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'weight' => $this->weightGrams,
            'options' => $this->options,
            'message' => $this->userMessage,
            'error_code' => $this->errorCode,
        ];
    }
}
