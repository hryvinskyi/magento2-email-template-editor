<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * Which availability windows the published overrides of one template and store may hold together
 *
 * A template and store hold at most one published override with no window: the undated slot. Dated
 * windows of published and scheduled overrides may not overlap. Switched-off overrides count, since
 * they keep their place and can be switched back on.
 */
interface PublicationWindowGuardInterface
{
    /**
     * The other override holding the undated slot of this override's template and store, switched on or not
     *
     * @param TemplateOverrideInterface $override
     * @return TemplateOverrideInterface|null Null when the slot is free or this override holds it
     * @throws LocalizedException When the override names no email template
     */
    public function undatedSlotHolder(TemplateOverrideInterface $override): ?TemplateOverrideInterface;

    /**
     * Refuse to move the override into the undated slot while another override holds it
     *
     * @param TemplateOverrideInterface $override
     * @return void
     * @throws LocalizedException Naming the override that holds the slot
     */
    public function refuseOccupiedUndatedSlot(TemplateOverrideInterface $override): void;

    /**
     * Refuse a window that ends before it begins, or at the moment it begins
     *
     * @param string|null $activeFrom
     * @param string|null $activeTo
     * @return void
     * @throws LocalizedException
     */
    public function refuseReversedWindow(?string $activeFrom, ?string $activeTo): void;

    /**
     * Refuse a window for the override that overlaps the window of another override of its template and store
     *
     * @param TemplateOverrideInterface $override
     * @param string|null $activeFrom
     * @param string|null $activeTo
     * @return void
     * @throws LocalizedException Naming every override the window overlaps
     */
    public function refuseOverlaps(TemplateOverrideInterface $override, ?string $activeFrom, ?string $activeTo): void;
}
