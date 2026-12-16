<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;

/**
 * Schedules the publication of an override, and changes the availability window of a published one
 *
 * Each write locks the override's template and store, inside its own transaction, before it reads the row.
 */
interface PublicationSchedulerInterface
{
    /**
     * Schedule a template override for future publication
     *
     * @param int $overrideId
     * @param string $scheduledAt DateTime string for when the override should be published
     * @param string|null $versionComment
     * @param string|null $activeFrom Schedule start datetime
     * @param string|null $activeTo Schedule end datetime
     * @return void
     * @throws NoSuchEntityException
     * @throws CouldNotSaveException
     * @throws LocalizedException When the window overlaps another override's
     */
    public function schedulePublish(
        int $overrideId,
        string $scheduledAt,
        ?string $versionComment = null,
        ?string $activeFrom = null,
        ?string $activeTo = null
    ): void;

    /**
     * Change the availability window of a published override in place
     *
     * @param int $overrideId
     * @param string|null $activeFrom
     * @param string|null $activeTo
     * @return void
     * @throws NoSuchEntityException
     * @throws CouldNotSaveException
     * @throws LocalizedException When the override is not published, or the window is refused
     */
    public function updateSchedule(int $overrideId, ?string $activeFrom, ?string $activeTo): void;
}
