<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateVersionInterfaceFactory;
use Hryvinskyi\EmailTemplateEditor\Api\ScheduleConflictDetectorInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplatePublisherInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateVersionRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Storage\PublicationScopeLockInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Storage\TransactionInterface;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Stdlib\DateTime\DateTime;

class TemplatePublisher implements TemplatePublisherInterface
{
    /**
     * @param TemplateOverrideRepositoryInterface $overrideRepository
     * @param TemplateVersionRepositoryInterface $versionRepository
     * @param TemplateVersionInterfaceFactory $versionFactory
     * @param ScheduleConflictDetectorInterface $scheduleConflictDetector
     * @param AuthSession $authSession
     * @param DateTime $dateTime
     * @param TransactionInterface $transaction
     * @param PublicationScopeLockInterface $scopeLock
     */
    public function __construct(
        private readonly TemplateOverrideRepositoryInterface $overrideRepository,
        private readonly TemplateVersionRepositoryInterface $versionRepository,
        private readonly TemplateVersionInterfaceFactory $versionFactory,
        private readonly ScheduleConflictDetectorInterface $scheduleConflictDetector,
        private readonly AuthSession $authSession,
        private readonly DateTime $dateTime,
        private readonly TransactionInterface $transaction,
        private readonly PublicationScopeLockInterface $scopeLock
    ) {
    }

    /**
     * @inheritDoc
     *
     * The publication and its version are stored together or not at all, and the template and
     * store are locked before anything is read, so that no two publications there count the
     * same version number.
     */
    public function publish(int $overrideId, ?string $versionComment = null): int
    {
        return $this->transaction->run(function () use ($overrideId, $versionComment): int {
            $this->scopeLock->lockScopeOf($overrideId);

            return $this->publishLocked($overrideId, $versionComment);
        });
    }

    /**
     * Publish an override whose template and store this transaction has locked
     *
     * @param int $overrideId
     * @param string|null $versionComment
     * @return int
     * @throws LocalizedException
     */
    private function publishLocked(int $overrideId, ?string $versionComment): int
    {
        $draft = $this->overrideRepository->getById($overrideId);

        $this->validatePublishableStatus($draft);

        $activeFrom = $draft->getActiveFrom();
        $activeTo = $draft->getActiveTo();
        $isImmediate = empty($activeFrom) && empty($activeTo);

        if ($isImmediate) {
            $this->handleImmediatePublish($draft);
        } else {
            $this->handleScheduledPublish($draft, $activeFrom, $activeTo);
        }

        $this->createVersionRecord($draft, $versionComment);

        $draft->setStatus(TemplateOverrideInterface::STATUS_PUBLISHED);
        $draft->setVersionComment($versionComment);
        $this->setEditorInfo($draft);

        $published = $this->overrideRepository->save($draft);

        return (int)$published->getEntityId();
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
        $override = $this->overrideRepository->getById($overrideId);

        $identifier = $this->templateOf($override);
        $storeId = $override->getStoreId();

        $conflicts = $this->scheduleConflictDetector->detect(
            $identifier,
            $storeId,
            $activeFrom,
            $activeTo,
            $override->getEntityId()
        );

        if (!empty($conflicts)) {
            $conflictNames = array_map(
                static fn(array $c): string => $c['draft_name'] ?? ('Override #' . $c['entity_id']),
                $conflicts
            );

            throw new LocalizedException(
                __('Schedule conflicts detected with: %1', implode(', ', $conflictNames))
            );
        }

        $override->setStatus(TemplateOverrideInterface::STATUS_SCHEDULED);
        $override->setScheduledAt($scheduledAt);
        $override->setVersionComment($versionComment);
        $override->setActiveFrom($activeFrom);
        $override->setActiveTo($activeTo);
        $this->setEditorInfo($override);

        $this->overrideRepository->save($override);
    }

    /**
     * Validate that the override is in a publishable status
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
    private function validatePublishableStatus(TemplateOverrideInterface $override): void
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

    /**
     * Replace whatever published override already occupies the undated slot
     *
     * Occupancy, not liveness: an override that has been switched off still holds the slot, and
     * leaving it behind would put two undated published rows on one template and store — one of
     * which an admin could switch back on at any time, with nothing but their ids to say which of
     * them should win. This method is the only thing standing between the two, so it has to see
     * the switched-off row in order to remove it.
     *
     * @param TemplateOverrideInterface $draft
     * @return void
     * @throws LocalizedException
     */
    private function handleImmediatePublish(TemplateOverrideInterface $draft): void
    {
        $existing = $this->overrideRepository->getUndatedPublishedRegardlessOfState(
            $this->templateOf($draft),
            $draft->getStoreId()
        );

        if ($existing !== null && (int)$existing->getEntityId() !== (int)$draft->getEntityId()) {
            $this->overrideRepository->delete($existing);
        }
    }

    /**
     * Validate date ordering and detect schedule conflicts before publishing
     *
     * @param TemplateOverrideInterface $draft
     * @param string|null $activeFrom
     * @param string|null $activeTo
     * @return void
     * @throws LocalizedException
     */
    private function handleScheduledPublish(
        TemplateOverrideInterface $draft,
        ?string $activeFrom,
        ?string $activeTo
    ): void {
        if ($activeFrom !== null && $activeTo !== null && strtotime($activeFrom) >= strtotime($activeTo)) {
            throw new LocalizedException(__('Active From must be before Active To.'));
        }

        $conflicts = $this->scheduleConflictDetector->detect(
            $this->templateOf($draft),
            $draft->getStoreId(),
            $activeFrom,
            $activeTo,
            (int)$draft->getEntityId()
        );

        if (!empty($conflicts)) {
            $conflictNames = array_map(
                static fn(array $c): string => $c['draft_name'] ?? ('Override #' . $c['entity_id']),
                $conflicts
            );

            throw new LocalizedException(
                __('Schedule conflicts detected with: %1', implode(', ', $conflictNames))
            );
        }
    }

    /**
     * Create a version snapshot record for the published template
     *
     * A version that cannot be saved fails the publication, so the published content is never
     * stored without the version that records it.
     *
     * @param TemplateOverrideInterface $override
     * @param string|null $versionComment
     * @return void
     * @throws \Magento\Framework\Exception\CouldNotSaveException
     */
    private function createVersionRecord(TemplateOverrideInterface $override, ?string $versionComment): void
    {
        $identifier = $this->templateOf($override);
        $storeId = $override->getStoreId();
        $adminUser = $this->authSession->getUser();

        $version = $this->versionFactory->create();
        $version->setTemplateIdentifier($identifier);
        $version->setVersionNumber($this->versionRepository->getNextVersionNumber($identifier, $storeId));
        $version->setTemplateContent($override->getTemplateContent() ?? '');
        $version->setTemplateSubject($override->getTemplateSubject());
        $version->setCustomCss($override->getCustomCss());
        $version->setTailwindCss($override->getTailwindCss());
        $version->setThemeId($override->getThemeId());
        $version->setStoreId($storeId);
        $version->setVersionComment($versionComment);
        $version->setAdminUserId($adminUser ? $this->userId($adminUser) : null);
        $version->setAdminUsername($adminUser ? $adminUser->getUserName() : null);
        $version->setPublishedAt($this->dateTime->gmtDate());

        $this->versionRepository->save($version);
    }

    /**
     * @inheritDoc
     */
    public function updateSchedule(int $overrideId, ?string $activeFrom, ?string $activeTo): void
    {
        $override = $this->overrideRepository->getById($overrideId);

        if ($override->getStatus() !== TemplateOverrideInterface::STATUS_PUBLISHED) {
            throw new LocalizedException(
                __('Only published overrides can have their schedule updated directly.')
            );
        }

        if ($activeFrom !== null && $activeTo !== null && strtotime($activeFrom) >= strtotime($activeTo)) {
            throw new LocalizedException(__('Active From must be before Active To.'));
        }

        $isBecomingImmediate = empty($activeFrom) && empty($activeTo);
        $identifier = $this->templateOf($override);
        $storeId = $override->getStoreId();

        if ($isBecomingImmediate) {
            // Occupancy again, for the same reason handleImmediatePublish() asks for it: a
            // switched-off undated row still holds the slot this override is about to move into.
            $existing = $this->overrideRepository->getUndatedPublishedRegardlessOfState(
                $identifier,
                $storeId
            );

            if ($existing !== null && (int)$existing->getEntityId() !== (int)$override->getEntityId()) {
                throw new LocalizedException(
                    __(
                        'Another immediate published override already exists for this template and store ("%1"). '
                        . 'Delete it first before removing the schedule from this override.',
                        $existing->getDraftName() ?? ('Override #' . $existing->getEntityId())
                    )
                );
            }
        } else {
            $conflicts = $this->scheduleConflictDetector->detect(
                $identifier,
                $storeId,
                $activeFrom,
                $activeTo,
                (int)$override->getEntityId()
            );

            if (!empty($conflicts)) {
                $conflictNames = array_map(
                    static fn(array $c): string => $c['draft_name'] ?? ('Override #' . $c['entity_id']),
                    $conflicts
                );

                throw new LocalizedException(
                    __('Schedule conflicts detected with: %1', implode(', ', $conflictNames))
                );
            }
        }

        $override->setActiveFrom($activeFrom);
        $override->setActiveTo($activeTo);
        $this->setEditorInfo($override);

        $this->overrideRepository->save($override);
    }

    /**
     * Set the current admin user info as the last editor on an override
     *
     * @param TemplateOverrideInterface $override
     * @return void
     */
    private function setEditorInfo(TemplateOverrideInterface $override): void
    {
        $adminUser = $this->authSession->getUser();

        if ($adminUser !== null) {
            $override->setLastEditedByUserId($this->userId($adminUser));
            $override->setLastEditedByUsername($adminUser->getUserName());
        }

        $override->setLastEditedAt($this->dateTime->gmtDate());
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

    /**
     * The id of an administrator's account, 0 when it carries none
     *
     * @param DataObject $user
     * @return int
     */
    private function userId(DataObject $user): int
    {
        $id = $user->getData('user_id');

        return is_numeric($id) ? (int)$id : 0;
    }
}
