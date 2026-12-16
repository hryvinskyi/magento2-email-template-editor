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
use Hryvinskyi\EmailTemplateEditor\Api\TemplateVersionRepositoryInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Stdlib\DateTime\DateTime;

class PublishedVersionRecorder implements PublishedVersionRecorderInterface
{
    /**
     * @param TemplateVersionRepositoryInterface $versionRepository
     * @param TemplateVersionInterfaceFactory $versionFactory
     * @param DateTime $dateTime
     */
    public function __construct(
        private readonly TemplateVersionRepositoryInterface $versionRepository,
        private readonly TemplateVersionInterfaceFactory $versionFactory,
        private readonly DateTime $dateTime
    ) {
    }

    /**
     * @inheritDoc
     */
    public function record(TemplateOverrideInterface $override, ?string $versionComment, ?array $author): void
    {
        $identifier = $override->getTemplateIdentifier();

        if ($identifier === null || $identifier === '') {
            throw new LocalizedException(__('The override names no email template.'));
        }

        $storeId = $override->getStoreId();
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
        $version->setAdminUserId($author === null ? null : $author['id']);
        $version->setAdminUsername($author === null ? null : $author['name']);
        $version->setPublishedAt($this->dateTime->gmtDate());

        $this->versionRepository->save($version);
    }
}
