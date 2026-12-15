<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Schedule;

use Magento\Framework\Stdlib\DateTime\TimezoneInterface;

/**
 * Judges a publication's dates on the store view's own clock, the one its emails are sent on
 *
 * Dates are stored as zero-padded Y-m-d H:i:s, which sorts lexicographically in chronological
 * order, so they are compared as strings. Each bound is compared only when it is set: an unset
 * bound compared as a string would read as an empty string, which sorts before every timestamp.
 */
class PublicationWindow implements PublicationWindowInterface
{
    /**
     * @param TimezoneInterface $timezone
     */
    public function __construct(private readonly TimezoneInterface $timezone)
    {
    }

    /**
     * @inheritDoc
     */
    public function judge(?string $activeFrom, ?string $activeTo, int $storeId): ?string
    {
        if ($activeFrom === null && $activeTo === null) {
            return null;
        }

        $now = $this->now($storeId);

        if ($activeFrom !== null && $activeFrom > $now) {
            return self::STARTS_LATER;
        }

        if ($activeTo !== null && $activeTo < $now) {
            return self::ENDED;
        }

        return self::OPEN;
    }

    /**
     * @inheritDoc
     */
    public function now(int $storeId): string
    {
        return $this->timezone->scopeDate($storeId, null, true)->format('Y-m-d H:i:s');
    }
}
