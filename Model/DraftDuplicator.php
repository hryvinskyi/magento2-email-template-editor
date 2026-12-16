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
use Hryvinskyi\EmailTemplateEditor\Api\DraftDuplicatorInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Storage\ScopeLockingTransactionInterface;
use Magento\Framework\Exception\NoSuchEntityException;

class DraftDuplicator implements DraftDuplicatorInterface
{
    /**
     * @param TemplateOverrideRepositoryInterface $overrideRepository
     * @param TemplateOverrideInterfaceFactory $overrideFactory
     * @param ScopeLockingTransactionInterface $scopeTransaction
     * @param LastEditorStampInterface $lastEditorStamp
     */
    public function __construct(
        private readonly TemplateOverrideRepositoryInterface $overrideRepository,
        private readonly TemplateOverrideInterfaceFactory $overrideFactory,
        private readonly ScopeLockingTransactionInterface $scopeTransaction,
        private readonly LastEditorStampInterface $lastEditorStamp
    ) {
    }

    /**
     * @inheritDoc
     *
     * The template and store view of the override are locked before the override is read, as every write
     * there locks them, so an edit that commits while the copy waits is part of what is copied.
     */
    public function duplicate(int $overrideId, ?array $author): int
    {
        return $this->scopeTransaction->runOnScopeOf(
            $overrideId,
            function () use ($overrideId, $author): int {
                $source = $this->overrideRepository->getById($overrideId);
                $copy = $this->copyOf($source, $overrideId);
                $this->lastEditorStamp->stampNew($copy, $author);

                return (int)$this->overrideRepository->save($copy)->getEntityId();
            }
        );
    }

    /**
     * A draft not stored yet, holding what the source holds and named as its copy
     *
     * @param TemplateOverrideInterface $source
     * @param int $overrideId
     * @return TemplateOverrideInterface
     * @throws NoSuchEntityException When the source names no template, which a stored override always does
     */
    private function copyOf(TemplateOverrideInterface $source, int $overrideId): TemplateOverrideInterface
    {
        $identifier = $source->getTemplateIdentifier();

        if ($identifier === null) {
            throw new NoSuchEntityException(__('Template override with ID "%1" does not exist.', $overrideId));
        }

        $sourceName = $source->getDraftName();

        $copy = $this->overrideFactory->create();
        $copy->setTemplateIdentifier($identifier);
        $copy->setStoreId($source->getStoreId());
        $copy->setStatus(TemplateOverrideInterface::STATUS_DRAFT);
        $copy->setTemplateContent($source->getTemplateContent() ?? '');
        $copy->setTemplateSubject($source->getTemplateSubject());
        $copy->setCustomCss($source->getCustomCss());
        $copy->setTailwindCss($source->getTailwindCss());
        $copy->setThemeId($source->getThemeId());
        $copy->setDraftName(
            $sourceName === null ? __('Draft (copy)')->render() : __('%1 (copy)', $sourceName)->render()
        );

        return $copy;
    }
}
