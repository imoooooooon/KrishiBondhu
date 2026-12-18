<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * What an order costs besides the goods (F4): delivery, packaging and the platform charge. The rates are in
 * config/delivery.php. All amounts are exact decimals (BigDecimal), rounded to poisha (2 places, half up) once each.
 */
class DeliveryCostService
{
    /** Delivery types with no charge here: the buyer collects, or pays their own transporter. */
    public const FREE_METHODS = ['pickup', 'buyer_arranged'];

    /**
     * The costs of one order.
     *
     * @param  string  $goodsSubtotal  taka, e.g. "2000.00"
     * @param  string  $weightKg  from weightKg(), e.g. "50"
     * @param  string  $method  pickup | buyer_arranged | farmer_arranged | seller_arranged | third_party
     * @return array{delivery: string, packaging: string, platform: string, total: string} taka with 2 decimals
     */
    public function costs(string $goodsSubtotal, string $weightKg, string $method, bool $sameDistrict): array
    {
        $goods = BigDecimal::of($goodsSubtotal);
        $weight = BigDecimal::of($weightKg);

        $delivery = BigDecimal::zero();
        if (! in_array($method, self::FREE_METHODS, true)) {
            $rate = config($sameDistrict ? 'delivery.same_district' : 'delivery.other_district');
            $delivery = BigDecimal::of($rate['base']);

            $extraKg = $weight->minus(config('delivery.base_kg'));
            if ($extraKg->isPositive()) {
                $delivery = $delivery->plus($extraKg->multipliedBy($rate['per_kg']));
            }
            if ($method === 'third_party') {
                $delivery = $delivery->plus(config('delivery.third_party_extra'));
            }
        }

        $packaging = $weight->multipliedBy(config('delivery.packaging_per_kg'));
        $platform = $goods->multipliedBy(config('delivery.platform_percent'))->dividedByExact(100);

        // Round each charge first, then add: the total is exactly the sum of the amounts the buyer sees.
        $charges = ['delivery' => $this->taka($delivery), 'packaging' => $this->taka($packaging), 'platform' => $this->taka($platform)];
        $total = $goods->plus($charges['delivery'])->plus($charges['packaging'])->plus($charges['platform']);

        return $charges + ['total' => $this->taka($total)];
    }

    /**
     * The estimated weight of an order in kilograms.
     *
     * @param  iterable<array{quantity: string, unit_code: string}>  $lines
     */
    public function weightKg(iterable $lines): string
    {
        $total = BigDecimal::zero();
        foreach ($lines as $line) {
            $total = $total->plus(BigDecimal::of($line['quantity'])->multipliedBy(config('delivery.unit_kg.'.$line['unit_code'])));
        }

        return (string) $total->strippedOfTrailingZeros();
    }

    /** An exact amount as taka with 2 decimals, half up: 0.505 becomes "0.51". */
    private function taka(BigDecimal $amount): string
    {
        return (string) $amount->toScale(2, RoundingMode::HalfUp);
    }
}
