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
use Hryvinskyi\EmailTemplateEditor\Api\TemplatePublisherInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Author\SignedInAdministratorInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Storage\ScopeLockingTransactionInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * Publishes overrides; scheduling and window changes are handed to the scheduler
 */
class TemplatePublisher implements TemplatePublisherInterface, AuthoredPublisherInterface
{
    /**
     * @param TemplateOverrideRepositoryInterface $overrideRepository
     * @param ScopeLockingTransactionInterface $scopeTransaction
     * @param PublicationWindowGuardInterface $windowGuard
     * @param PublishedVersionRecorderInterface $versionRecorder
     * @param SignedInAdministratorInterface $administrator
     * @param LastEditorStampInterface $lastEditorStamp
     * @param PublicationSchedulerInterface $scheduler
     */
    public function __construct(
        private readonly TemplateOverrideRepositoryInterface $overrideRepository,
        private readonly ScopeLockingTransactionInterface $scopeTransaction,
        private readonly PublicationWindowGuardInterface $windowGuard,
        private readonly PublishedVersionRecorderInterface $versionRecorder,
        private readonly SignedInAdministratorInterface $administrator,
        private readonly LastEditorStampInterface $lastEditorStamp,
        private readonly PublicationSchedulerInterface $scheduler
    ) {
    }

    /**
     * @inheritDoc
     *
     * The author is the administrator the request runs as.
     */
    public function publish(int $overrideId, ?string $versionComment = null): int
    {
        return $this->publishAs($overrideId, $versionComment, $this->administrator->current());
    }

    /**
     * @inheritDoc
     *
     * The publication and its version are stored together or not at all, and the template and
     * store are locked before anything is read, so that no two publications there count the
     * same version number.
     */
    public function publishAs(int $overrideId, ?string $versionComment, ?array $author): int
    {
        return $this->scopeTransaction->runOnScopeOf(
            $overrideId,
            fn (): int => $this->publishLocked($overrideId, $versionComment, $author)
        );
    }

    /**
     * @inheritDoc
     */
    public function schedulePublish(
        int $overrideId,
        string $scheduledAt,
        ?string $versionComment = null,
        ?string $activeFrom = null,
        ?string $activeTo = null
    ): void {
        $this->scheduler->schedulePublish($overrideId, $scheduledAt, $versionComment, $activeFrom, $activeTo);
    }

    /**
     * @inheritDoc
     */
    public function updateSchedule(int $overrideId, ?string $activeFrom, ?string $activeTo): void
    {
        $this->scheduler->updateSchedule($overrideId, $activeFrom, $activeTo);
    }

    /**
     * Publish an override whose template and store this transaction has locked
     *
     * An undated publication replaces whatever override holds the undated slot, switched off or not; a
     * dated one is refused when its window is reversed or overlaps another's. A version that cannot be
     * saved fails the publication, so the published content is never stored without the version that
     * records it.
     *
     * @param int $overrideId
     * @param string|null $versionComment
     * @param array{id:int,name:string}|null $author
     * @return int
     * @throws LocalizedException
     */
    private function publishLocked(int $overrideId, ?string $versionComment, ?array $author): int
    {
        $draft = $this->overrideRepository->getById($overrideId);

        $this->refuseUnpublishableStatus($draft);

        $activeFrom = $draft->getActiveFrom();
        $activeTo = $draft->getActiveTo();

        if (empty($activeFrom) && empty($activeTo)) {
            $holder = $this->windowGuard->undatedSlotHolder($draft);

            if ($holder !== null) {
                $this->overrideRepository->delete($holder);
            }
        } else {
            $this->windowGuard->refuseReversedWindow($activeFrom, $activeTo);
            $this->windowGuard->refuseOverlaps($draft, $activeFrom, $activeTo);
        }

        $this->versionRecorder->record($draft, $versionComment, $author);

        $draft->setStatus(TemplateOverrideInterface::STATUS_PUBLISHED);
        $draft->setVersionComment($versionComment);
        $this->lastEditorStamp->stamp($draft, $author);

        $published = $this->overrideRepository->save($draft);

        return (int)$published->getEntityId();
    }

    /**
     * Refuse an override whose status cannot be published
     *
     * Draft and scheduled overrides are promoted to published. An already published
     * override may be re-published as well: this re-saves its current content and
     * creates a new version snapshot, allowing edits made directly on a published
     * template to be published without first forking a draft.
     *
     * @param TemplateOverrideInterface $override
     * @return void
     * @throws LocalizedException
     */
    private function refuseUnpublishableStatus(TemplateOverrideInterface $override): void
    {
        $allowedStatuses = [
            TemplateOverrideInterface::STATUS_DRAFT,
            TemplateOverrideInterface::STATUS_SCHEDULED,
            TemplateOverrideInterface::STATUS_PUBLISHED,
        ];

        if (!in_array($override->getStatus(), $allowedStatuses, true)) {
            throw new LocalizedException(
                __(
                    'Only draft, scheduled, or published overrides can be published. Current status: %1',
                    $override->getStatus()
                )
            );
        }
    }
}
