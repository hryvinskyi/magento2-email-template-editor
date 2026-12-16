<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Author\SignedInAdministratorInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Storage\ScopeLockingTransactionInterface;
use Magento\Framework\Exception\LocalizedException;

class PublicationScheduler implements PublicationSchedulerInterface
{
    /**
     * @param TemplateOverrideRepositoryInterface $overrideRepository
     * @param ScopeLockingTransactionInterface $scopeTransaction
     * @param PublicationWindowGuardInterface $windowGuard
     * @param SignedInAdministratorInterface $administrator The author of a schedule or a window change
     * @param LastEditorStampInterface $lastEditorStamp
     */
    public function __construct(
        private readonly TemplateOverrideRepositoryInterface $overrideRepository,
        private readonly ScopeLockingTransactionInterface $scopeTransaction,
        private readonly PublicationWindowGuardInterface $windowGuard,
        private readonly SignedInAdministratorInterface $administrator,
        private readonly LastEditorStampInterface $lastEditorStamp
    ) {
    }

    /**
     * @inheritDoc
     *
     * The template and store of the override are locked, inside one transaction, before the row is read,
     * as every write of the row locks them, so the status and window checks read the row as committed by
     * any write that finished while the schedule waited.
     */
    public function schedulePublish(
        int $overrideId,
        string $scheduledAt,
        ?string $versionComment = null,
        ?string $activeFrom = null,
        ?string $activeTo = null
    ): void {
        $this->scopeTransaction->runOnScopeOf($overrideId, function () use (
            $overrideId,
            $scheduledAt,
            $versionComment,
            $activeFrom,
            $activeTo
        ): void {
            $override = $this->overrideRepository->getById($overrideId);

            $this->windowGuard->refuseOverlaps($override, $activeFrom, $activeTo);

            $override->setStatus(TemplateOverrideInterface::STATUS_SCHEDULED);
            $override->setScheduledAt($scheduledAt);
            $override->setVersionComment($versionComment);
            $override->setActiveFrom($activeFrom);
            $override->setActiveTo($activeTo);
            $this->lastEditorStamp->stamp($override, $this->administrator->current());

            $this->overrideRepository->save($override);
        });
    }

    /**
     * @inheritDoc
     *
     * The template and store of the override are locked, inside one transaction, before the row is read,
     * as every write of the row locks them, so the status and window checks read the row as committed by
     * any write that finished while the change waited.
     */
    public function updateSchedule(int $overrideId, ?string $activeFrom, ?string $activeTo): void
    {
        $this->scopeTransaction->runOnScopeOf(
            $overrideId,
            function () use ($overrideId, $activeFrom, $activeTo): void {
                $override = $this->overrideRepository->getById($overrideId);

                $this->refuseWindowChange($override, $activeFrom, $activeTo);

                $override->setActiveFrom($activeFrom);
                $override->setActiveTo($activeTo);
                $this->lastEditorStamp->stamp($override, $this->administrator->current());

                $this->overrideRepository->save($override);
            }
        );
    }

    /**
     * Refuse a window change the override's status or the other windows of its template and store forbid
     *
     * Only a published override has its window changed here. A window removed altogether moves the
     * override into the undated slot, which must be free; any other window must not overlap another's.
     *
     * @param TemplateOverrideInterface $override
     * @param string|null $activeFrom
     * @param string|null $activeTo
     * @return void
     * @throws LocalizedException
     */
    private function refuseWindowChange(
        TemplateOverrideInterface $override,
        ?string $activeFrom,
        ?string $activeTo
    ): void {
        if ($override->getStatus() !== TemplateOverrideInterface::STATUS_PUBLISHED) {
            throw new LocalizedException(
                __('Only published overrides can have their schedule updated directly.')
            );
        }

        $this->windowGuard->refuseReversedWindow($activeFrom, $activeTo);

        if (empty($activeFrom) && empty($activeTo)) {
            $this->windowGuard->refuseOccupiedUndatedSlot($override);

            return;
        }

        $this->windowGuard->refuseOverlaps($override, $activeFrom, $activeTo);
    }
}
