<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\ScheduleConflictDetectorInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Magento\Framework\Exception\LocalizedException;

class PublicationWindowGuard implements PublicationWindowGuardInterface
{
    /**
     * @param TemplateOverrideRepositoryInterface $overrideRepository
     * @param ScheduleConflictDetectorInterface $scheduleConflictDetector
     */
    public function __construct(
        private readonly TemplateOverrideRepositoryInterface $overrideRepository,
        private readonly ScheduleConflictDetectorInterface $scheduleConflictDetector
    ) {
    }

    /**
     * @inheritDoc
     *
     * Occupancy, not liveness: an override that has been switched off still holds the slot, and a second
     * undated row beside it would leave two on one template and store, one of which an administrator
     * could switch back on at any time, with nothing but their ids to say which of them should win.
     */
    public function undatedSlotHolder(TemplateOverrideInterface $override): ?TemplateOverrideInterface
    {
        $holder = $this->overrideRepository->getUndatedPublishedRegardlessOfState(
            $this->templateOf($override),
            $override->getStoreId()
        );

        return $holder !== null && (int)$holder->getEntityId() !== (int)$override->getEntityId() ? $holder : null;
    }

    /**
     * @inheritDoc
     */
    public function refuseOccupiedUndatedSlot(TemplateOverrideInterface $override): void
    {
        $holder = $this->undatedSlotHolder($override);

        if ($holder === null) {
            return;
        }

        throw new LocalizedException(
            __(
                'Another immediate published override already exists for this template and store ("%1"). '
                . 'Delete it first before removing the schedule from this override.',
                $this->nameOf($holder->getDraftName(), (int)$holder->getEntityId())
            )
        );
    }

    /**
     * @inheritDoc
     */
    public function refuseReversedWindow(?string $activeFrom, ?string $activeTo): void
    {
        if ($activeFrom !== null && $activeTo !== null && strtotime($activeFrom) >= strtotime($activeTo)) {
            throw new LocalizedException(__('Active From must be before Active To.'));
        }
    }

    /**
     * @inheritDoc
     */
    public function refuseOverlaps(TemplateOverrideInterface $override, ?string $activeFrom, ?string $activeTo): void
    {
        $conflicts = $this->scheduleConflictDetector->detect(
            $this->templateOf($override),
            $override->getStoreId(),
            $activeFrom,
            $activeTo,
            $override->getEntityId()
        );

        if ($conflicts === []) {
            return;
        }

        $names = array_map(
            fn (array $conflict): string => $this->nameOf($conflict['draft_name'], $conflict['entity_id']),
            $conflicts
        );

        throw new LocalizedException(__('Schedule conflicts detected with: %1', implode(', ', $names)));
    }

    /**
     * How an override is named to an administrator: by its draft name, or by its id when it has none
     *
     * @param string|null $draftName
     * @param int $entityId
     * @return string
     */
    private function nameOf(?string $draftName, int $entityId): string
    {
        return $draftName ?? __('Override #%1', $entityId)->render();
    }

    /**
     * The email template an override changes
     *
     * @param TemplateOverrideInterface $override
     * @return string
     * @throws LocalizedException When the override names none
     */
    private function templateOf(TemplateOverrideInterface $override): string
    {
        $identifier = $override->getTemplateIdentifier();

        if ($identifier === null || $identifier === '') {
            throw new LocalizedException(__('The override names no email template.'));
        }

        return $identifier;
    }
}
