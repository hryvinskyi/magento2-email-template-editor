<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface as Override;
use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterfaceFactory;
use Hryvinskyi\EmailTemplateEditor\Api\DraftInPlaceWriterInterface;
use Hryvinskyi\EmailTemplateEditor\Api\DraftLastEditorInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateDraftSaverInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Exception\DraftNotWritableException;
use Hryvinskyi\EmailTemplateEditor\Model\Storage\ScopeLockingTransactionInterface;
use Magento\Framework\Exception\NoSuchEntityException;

class TemplateDraftSaver implements TemplateDraftSaverInterface, DraftInPlaceWriterInterface
{
    /**
     * Fields a draft takes over from the override it is forked from
     */
    private const FORKED_FIELDS = [
        Override::TEMPLATE_SUBJECT,
        Override::CUSTOM_CSS,
        Override::TAILWIND_CSS,
        Override::THEME_ID,
        Override::ACTIVE_FROM,
        Override::ACTIVE_TO,
        Override::SAMPLE_PROVIDER_CODE,
        Override::CUSTOM_VARIABLES,
    ];

    /**
     * @param TemplateOverrideRepositoryInterface $overrideRepository
     * @param TemplateOverrideInterfaceFactory $overrideFactory
     * @param LastEditorStampInterface $lastEditorStamp
     * @param ScopeLockingTransactionInterface $scopeTransaction
     * @param DraftLastEditorInterface $lastEditor
     */
    public function __construct(
        private readonly TemplateOverrideRepositoryInterface $overrideRepository,
        private readonly TemplateOverrideInterfaceFactory $overrideFactory,
        private readonly LastEditorStampInterface $lastEditorStamp,
        private readonly ScopeLockingTransactionInterface $scopeTransaction,
        private readonly DraftLastEditorInterface $lastEditor
    ) {
    }

    /**
     * @inheritDoc
     *
     * The template and store saved into, and those of the override the save starts from, are
     * locked before any row is read, as a publication locks them. A publication that commits
     * while the save waits is then read as published, so the save never writes back the status
     * the row had before. The two are taken in the scope lock's one order, whichever is saved
     * into, so two saves between the same two store views in opposite directions cannot each
     * hold the scope the other waits for.
     */
    public function save(
        string $templateIdentifier,
        int $storeId,
        string $templateContent,
        array $fields,
        ?int $entityId,
        bool $forceNew,
        bool $publishIntent,
        ?array $author
    ): array {
        $work = fn (): array => $this->saveLocked(
            $templateIdentifier,
            $storeId,
            $templateContent,
            $fields,
            $entityId,
            $forceNew,
            $publishIntent,
            $author
        );

        return $entityId !== null && !$forceNew
            ? $this->scopeTransaction->runOnScopeAndScopeOf($templateIdentifier, $storeId, $entityId, $work)
            : $this->scopeTransaction->runOnScope($templateIdentifier, $storeId, $work);
    }

    /**
     * @inheritDoc
     *
     * The template and store written into and the scope of the row are locked in the scope lock's one
     * order, as a save of an open override locks them, and only then is the row read. A publication
     * that commits while the write waits is then read as published, and the write is refused instead
     * of reaching live content. An edit of the draft that commits while the write waits is read the same
     * way, so a write that requires the author as last editor never overwrites it.
     */
    public function writeInto(
        string $templateIdentifier,
        int $storeId,
        int $draftId,
        string $templateContent,
        array $fields,
        ?array $author,
        bool $onlyIfLastEditedByAuthor = false
    ): int {
        $work = function () use (
            $templateIdentifier,
            $storeId,
            $draftId,
            $templateContent,
            $fields,
            $author,
            $onlyIfLastEditedByAuthor
        ): int {
            $draft = $this->namedDraft($templateIdentifier, $storeId, $draftId);

            if ($onlyIfLastEditedByAuthor && !$this->lastEditor->isLastEditedBy($draft, $author)) {
                throw new DraftNotWritableException(__(
                    'Draft %1 was edited by someone else since it was read. Read the template again.',
                    $draftId
                ));
            }

            $draft->setTemplateContent($templateContent);
            $this->applyFields($draft, $fields);
            $this->stampAuthor($draft, $author, false);

            return (int)$this->overrideRepository->save($draft)->getEntityId();
        };

        return $this->scopeTransaction->runOnScopeAndScopeOf($templateIdentifier, $storeId, $draftId, $work);
    }

    /**
     * The row, when it is still a draft of the template in exactly that store view
     *
     * A draft of All Store Views is refused for a store view: a write into a named draft is a write
     * into that row, and inheriting it would change what every other store view shows.
     *
     * @param string $templateIdentifier
     * @param int $storeId
     * @param int $draftId
     * @return Override
     * @throws DraftNotWritableException When the row is missing, or is no draft of that template and store view
     */
    private function namedDraft(string $templateIdentifier, int $storeId, int $draftId): Override
    {
        try {
            $row = $this->overrideRepository->getById($draftId);
        } catch (NoSuchEntityException) {
            $row = null;
        }

        if ($row === null
            || $row->getTemplateIdentifier() !== $templateIdentifier
            || $row->getStoreId() !== $storeId
            || $row->getStatus() !== Override::STATUS_DRAFT
        ) {
            throw new DraftNotWritableException(__(
                'Draft %1 is no longer a draft of this template in this store view. Read the template again.',
                $draftId
            ));
        }

        return $row;
    }

    /**
     * Save into a template and store this transaction has locked
     *
     * @param string $templateIdentifier
     * @param int $storeId
     * @param string $templateContent
     * @param array<string,string> $fields
     * @param int|null $entityId
     * @param bool $forceNew
     * @param bool $publishIntent
     * @param array{id:int|null,name:string}|null $author
     * @return array{entity_id:int,forked:bool}
     * @throws NoSuchEntityException
     */
    private function saveLocked(
        string $templateIdentifier,
        int $storeId,
        string $templateContent,
        array $fields,
        ?int $entityId,
        bool $forceNew,
        bool $publishIntent,
        ?array $author
    ): array {
        $forked = false;

        if ($forceNew) {
            $draft = $this->newDraft($templateIdentifier, $storeId);
        } elseif ($entityId !== null) {
            $draft = $this->overrideRepository->getById($entityId);
            $sourceStoreId = $draft->getStoreId();
            $inherited = $sourceStoreId !== $storeId;

            if ($draft->getTemplateIdentifier() !== $templateIdentifier || ($inherited && $sourceStoreId !== 0)) {
                throw new NoSuchEntityException(__('Template override with ID "%1" does not exist.', $entityId));
            }

            $status = $draft->getStatus();
            $canSaveInPlace = $status === Override::STATUS_DRAFT
                || ($status === Override::STATUS_PUBLISHED && $publishIntent);

            if ($inherited || !$canSaveInPlace) {
                $source = $draft;
                $draft = $this->workingDraft($templateIdentifier, $storeId);
                $forked = true;

                if ($draft->getEntityId() === null) {
                    $fields += $this->snapshot($source);
                }
            }
        } else {
            $draft = $this->workingDraft($templateIdentifier, $storeId);
        }

        $isNew = $draft->getEntityId() === null;

        $draft->setTemplateContent($templateContent);
        $this->applyFields($draft, $fields);
        $this->stampAuthor($draft, $author, $isNew);

        $saved = $this->overrideRepository->save($draft);

        return ['entity_id' => (int)$saved->getEntityId(), 'forked' => $forked];
    }

    /**
     * The template's working draft, or a new one when it has none
     *
     * @param string $templateIdentifier
     * @param int $storeId
     * @return Override
     */
    private function workingDraft(string $templateIdentifier, int $storeId): Override
    {
        return $this->overrideRepository->getDraft($templateIdentifier, $storeId)
            ?? $this->newDraft($templateIdentifier, $storeId);
    }

    /**
     * A new, unsaved draft of a template
     *
     * @param string $templateIdentifier
     * @param int $storeId
     * @return Override
     */
    private function newDraft(string $templateIdentifier, int $storeId): Override
    {
        $draft = $this->overrideFactory->create();
        $draft->setTemplateIdentifier($templateIdentifier);
        $draft->setStoreId($storeId);
        $draft->setStatus(Override::STATUS_DRAFT);

        return $draft;
    }

    /**
     * The fields a new draft inherits from its source override
     *
     * @param Override $source
     * @return array<string,string>
     */
    private function snapshot(Override $source): array
    {
        $values = [
            Override::TEMPLATE_SUBJECT => $source->getTemplateSubject(),
            Override::CUSTOM_CSS => $source->getCustomCss(),
            Override::TAILWIND_CSS => $source->getTailwindCss(),
            Override::THEME_ID => $source->getThemeId(),
            Override::ACTIVE_FROM => $source->getActiveFrom(),
            Override::ACTIVE_TO => $source->getActiveTo(),
            Override::SAMPLE_PROVIDER_CODE => $source->getSampleProviderCode(),
            Override::CUSTOM_VARIABLES => $source->getCustomVariables(),
        ];

        $snapshot = [];

        foreach (self::FORKED_FIELDS as $field) {
            $snapshot[$field] = (string)$values[$field];
        }

        return $snapshot;
    }

    /**
     * Write every field the request carried; leave the others as they are
     *
     * @param Override $draft
     * @param array<string,string> $fields
     * @return void
     */
    private function applyFields(Override $draft, array $fields): void
    {
        $writers = [
            Override::TEMPLATE_SUBJECT => static fn (?string $v) => $draft->setTemplateSubject($v),
            Override::CUSTOM_CSS => static fn (?string $v) => $draft->setCustomCss($v),
            Override::TAILWIND_CSS => static fn (?string $v) => $draft->setTailwindCss($v),
            Override::THEME_ID => static fn (?string $v) => $draft->setThemeId($v === null ? null : (int)$v),
            Override::ACTIVE_FROM => static fn (?string $v) => $draft->setActiveFrom($v),
            Override::ACTIVE_TO => static fn (?string $v) => $draft->setActiveTo($v),
            Override::SAMPLE_PROVIDER_CODE => static fn (?string $v) => $draft->setSampleProviderCode($v),
            Override::CUSTOM_VARIABLES => static fn (?string $v) => $draft->setCustomVariables($v),
        ];

        foreach ($writers as $field => $write) {
            if (array_key_exists($field, $fields)) {
                $write($fields[$field] !== '' ? $fields[$field] : null);
            }
        }

        // A name is only ever given, never taken away by a save that did not mention it: autosave
        // and publish send none, and an empty one would leave a named draft shown as "Untitled".
        if (($fields[Override::DRAFT_NAME] ?? '') !== '') {
            $draft->setDraftName($fields[Override::DRAFT_NAME]);
        }

        // Custom sample data only means something to the custom provider, so choosing another
        // provider drops it rather than leaving stale JSON behind.
        if (array_key_exists(Override::SAMPLE_PROVIDER_CODE, $fields)
            && $fields[Override::SAMPLE_PROVIDER_CODE] !== 'custom'
        ) {
            $draft->setCustomVariables(null);
        }
    }

    /**
     * Record who last edited the draft, and when; for a draft not stored yet, also who created it
     *
     * @param Override $draft
     * @param array{id:int|null,name:string}|null $author
     * @param bool $isNew
     * @return void
     */
    private function stampAuthor(Override $draft, ?array $author, bool $isNew): void
    {
        if ($isNew) {
            $this->lastEditorStamp->stampNew($draft, $author);

            return;
        }

        $this->lastEditorStamp->stamp($draft, $author);
    }
}
