<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Hryvinskyi\EmailTemplateEditor\Api\TemplateDraftSaverInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateEditPublisherInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplatePublisherInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Storage\PublicationScopeLockInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Storage\TransactionInterface;

class TemplateEditPublisher implements TemplateEditPublisherInterface
{
    /**
     * @param TemplateDraftSaverInterface $draftSaver
     * @param TemplatePublisherInterface $publisher
     * @param TemplateOverrideRepositoryInterface $overrideRepository
     * @param TransactionInterface $transaction
     * @param PublicationScopeLockInterface $scopeLock
     */
    public function __construct(
        private readonly TemplateDraftSaverInterface $draftSaver,
        private readonly TemplatePublisherInterface $publisher,
        private readonly TemplateOverrideRepositoryInterface $overrideRepository,
        private readonly TransactionInterface $transaction,
        private readonly PublicationScopeLockInterface $scopeLock
    ) {
    }

    /**
     * @inheritDoc
     */
    public function publishEdit(
        string $templateIdentifier,
        int $storeId,
        string $templateContent,
        array $fields,
        ?int $entityId,
        bool $forceNew,
        ?string $versionComment,
        ?array $author
    ): array {
        return $this->transaction->run(function () use (
            $templateIdentifier,
            $storeId,
            $templateContent,
            $fields,
            $entityId,
            $forceNew,
            $versionComment,
            $author
        ): array {
            // Before the edit is stored: the publication below locks the same template and store,
            // and a publication of another draft there locks first and then writes.
            $this->scopeLock->lockScope($templateIdentifier, $storeId);
            $saved = $this->draftSaver->save(
                $templateIdentifier,
                $storeId,
                $templateContent,
                $fields,
                $entityId,
                $forceNew,
                true,
                $author
            );
            $publishedId = $this->publisher->publish($saved['entity_id'], $versionComment);

            return [
                'entity_id' => $publishedId,
                'forked' => $saved['forked'],
                'is_active' => $this->overrideRepository->getById($publishedId)->getIsActive(),
            ];
        });
    }
}
