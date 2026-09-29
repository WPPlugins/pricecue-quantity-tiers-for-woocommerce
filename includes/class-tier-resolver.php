<?php

declare(strict_types=1);

namespace PriceCue\QuantityTiers;

defined('ABSPATH') || exit;

final class Tier_Resolver
{
    /**
     * @param array<int,array<string,mixed>> $tiers
     * @return array<string,mixed>|null
     */
    public function resolve(array $tiers, int $quantity): ?array
    {
        if ($quantity < 1) {
            return null;
        }

        $best = null;
        foreach ($tiers as $tier) {
            $threshold = absint($tier['threshold'] ?? 0);
            if ($threshold < 1 || $threshold > $quantity) {
                continue;
            }

            if (null === $best || $threshold > absint($best['threshold'] ?? 0)) {
                $best = $tier;
            }
        }

        return $best;
    }
}
