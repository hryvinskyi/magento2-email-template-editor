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
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateVersionRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\VersionRestorerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Stdlib\DateTime\DateTime;

class VersionRestorer implements VersionRestorerInterface
{
    /**
     * @param TemplateVersionRepositoryInterface $versionRepository
     * @param TemplateOverrideRepositoryInterface $overrideRepository
     * @param TemplateOverrideInterfaceFactory $overrideFactory
     * @param DateTime $dateTime
     */
    public function __construct(
        private readonly TemplateVersionRepositoryInterface $versionRepository,
        private readonly TemplateOverrideRepositoryInterface $overrideRepository,
        private readonly TemplateOverrideInterfaceFactory $overrideFactory,
        private readonly DateTime $dateTime
    ) {
    }

    /**
     * @inheritDoc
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
        $draft = $this->overrideRepository->getDraft($templateIdentifier, $storeId)
            ?? $this->newDraft($templateIdentifier, $storeId);
        $isNew = $draft->getEntityId() === null;

        $draft->setTemplateContent((string)$version->getTemplateContent());
        $draft->setTemplateSubject($version->getTemplateSubject());
        $draft->setCustomCss($version->getCustomCss());
        $draft->setTailwindCss($version->getTailwindCss());
        $draft->setThemeId($version->getThemeId());

        if ($isNew && $author !== null) {
            $draft->setCreatedByUserId($author['id']);
            $draft->setCreatedByUsername($author['name']);
        }

        if ($author !== null) {
            $draft->setLastEditedByUserId($author['id']);
            $draft->setLastEditedByUsername($author['name']);
        }

        $draft->setLastEditedAt($this->dateTime->gmtDate());
        $this->overrideRepository->save($draft);

        return [
            'entity_id' => (int)$draft->getEntityId(),
            'version_number' => $version->getVersionNumber(),
            'content' => (string)$version->getTemplateContent(),
            'subject' => $version->getTemplateSubject(),
        ];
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
