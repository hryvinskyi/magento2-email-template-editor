<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Schedule;

/**
 * Where a publication's dates stand against a store view's clock
 *
 * The sending path, the editor's choice of publication and the editor's badges all ask this one
 * question, so they never disagree about whether a version is in use today.
 */
interface PublicationWindowInterface
{
    /**
     * Today falls within the dates, both bounds included
     */
    public const OPEN = 'open';

    /**
     * The start date is still to come
     */
    public const STARTS_LATER = 'starts_later';

    /**
     * The end date has passed
     */
    public const ENDED = 'ended';

    /**
     * The verdict for a pair of dates on the store view's clock, or null when there are no dates
     *
     * A start still to come is answered before an end already passed, so a range whose start
     * follows its end is never open.
     *
     * @param string|null $activeFrom Y-m-d H:i:s, or null for no start date
     * @param string|null $activeTo Y-m-d H:i:s, or null for no end date
     * @param int $storeId Store view whose clock decides
     * @return string|null One of OPEN, STARTS_LATER, ENDED, or null
     */
    public function judge(?string $activeFrom, ?string $activeTo, int $storeId): ?string;

    /**
     * The time on the store view's clock that a verdict is judged at
     *
     * @param int $storeId Store view whose clock is read
     * @return string Y-m-d H:i:s
     */
    public function now(int $storeId): string;
}
