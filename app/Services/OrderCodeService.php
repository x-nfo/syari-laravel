<?php

namespace App\Services;

use App\Models\Order;
use Carbon\CarbonImmutable;

class OrderCodeService
{
    private const string CHARS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';

    /**
     * Generate a Karima order code matching legacy format:
     * KRM-[8 RANDOM ALPHANUM][YYMMDD][HHmm] in Asia/Jakarta timezone.
     */
    public function generate(?CarbonImmutable $now = null): string
    {
        $timestamp = ($now ?? CarbonImmutable::now('Asia/Jakarta'))
            ->setTimezone('Asia/Jakarta')
            ->format('ymdHi');

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $code = 'KRM-'.$this->randomAlphanumeric(8).$timestamp;

            if (! Order::query()->where('code', $code)->exists()) {
                return $code;
            }
        }

        return 'KRM-'.$this->randomAlphanumeric(10).$timestamp;
    }

    private function randomAlphanumeric(int $length): string
    {
        $maxIndex = strlen(self::CHARS) - 1;
        $result = '';

        for ($i = 0; $i < $length; $i++) {
            $result .= self::CHARS[random_int(0, $maxIndex)];
        }

        return $result;
    }
}
