<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterfaceFactory;
use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateVersionInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateVersionRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\VersionRestorerInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Storage\ScopeLockingTransactionInterface;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\LocalizedException;

class VersionRestorer implements VersionRestorerInterface
{
    /**
     * @param TemplateVersionRepositoryInterface $versionRepository
     * @param TemplateOverrideRepositoryInterface $overrideRepository
     * @param TemplateOverrideInterfaceFactory $overrideFactory
     * @param LastEditorStampInterface $lastEditorStamp
     * @param ScopeLockingTransactionInterface $scopeTransaction
     */
    public function __construct(
        private readonly TemplateVersionRepositoryInterface $versionRepository,
        private readonly TemplateOverrideRepositoryInterface $overrideRepository,
        private readonly TemplateOverrideInterfaceFactory $overrideFactory,
        private readonly LastEditorStampInterface $lastEditorStamp,
        private readonly ScopeLockingTransactionInterface $scopeTransaction
    ) {
    }

    /**
     * @inheritDoc
     *
     * The template and store view of the version are locked before their working draft is looked up,
     * as every write of a draft there locks them. A save or a publication that commits while the restore
     * waits is then seen: the restore writes into the draft as it stands, or makes one when the draft
     * it would have written was published meanwhile.
     */
    public function restore(int $versionId, ?array $author): array
    {
        $version = $this->versionRepository->getById($versionId);
        $templateIdentifier = (string)$version->getTemplateIdentifier();

        // A draft without an identifier would belong to no template and never be found again.
        if ($templateIdentifier === '') {
            throw new LocalizedException(__('This version names no email template, so it cannot be restored.'));
        }

        $storeId = $version->getStoreId();
        $entityId = $this->scopeTransaction->runOnScope(
            $templateIdentifier,
            $storeId,
            fn (): int => $this->writeInto($this->workingDraft($templateIdentifier, $storeId), $version, $author)
        );

        return [
            'entity_id' => $entityId,
            'version_number' => $version->getVersionNumber(),
            'content' => (string)$version->getTemplateContent(),
            'subject' => $version->getTemplateSubject(),
        ];
    }

    /**
     * Copy the version into the draft and store it, recording the author
     *
     * @param TemplateOverrideInterface $draft
     * @param TemplateVersionInterface $version
     * @param array{id:int,name:string}|null $author
     * @return int The id of the stored draft
     * @throws CouldNotSaveException
     */
    private function writeInto(
        TemplateOverrideInterface $draft,
        TemplateVersionInterface $version,
        ?array $author
    ): int {
        $isNew = $draft->getEntityId() === null;

        $draft->setTemplateContent((string)$version->getTemplateContent());
        $draft->setTemplateSubject($version->getTemplateSubject());
        $draft->setCustomCss($version->getCustomCss());
        $draft->setTailwindCss($version->getTailwindCss());
        $draft->setThemeId($version->getThemeId());

        if ($isNew) {
            $this->lastEditorStamp->stampNew($draft, $author);
        } else {
            $this->lastEditorStamp->stamp($draft, $author);
        }

        $this->overrideRepository->save($draft);

        return (int)$draft->getEntityId();
    }

    /**
     * The working draft of the template and store view, or a new one when there is none
     *
     * @param string $templateIdentifier
     * @param int $storeId
     * @return TemplateOverrideInterface
     */
    private function workingDraft(string $templateIdentifier, int $storeId): TemplateOverrideInterface
    {
        return $this->overrideRepository->getDraft($templateIdentifier, $storeId)
            ?? $this->newDraft($templateIdentifier, $storeId);
    }

    /**
     * A draft of the template and store view that has not been stored yet
     *
     * @param string $templateIdentifier
     * @param int $storeId
     * @return TemplateOverrideInterface
     */
    private function newDraft(string $templateIdentifier, int $storeId): TemplateOverrideInterface
    {
        $draft = $this->overrideFactory->create();
        $draft->setTemplateIdentifier($templateIdentifier);
        $draft->setStoreId($storeId);
        $draft->setStatus(TemplateOverrideInterface::STATUS_DRAFT);

        return $draft;
    }
}
