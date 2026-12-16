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
use Hryvinskyi\EmailTemplateEditor\Model\Storage\ScopeLockingTransactionInterface;

class TemplateEditPublisher implements TemplateEditPublisherInterface
{
    /**
     * @param TemplateDraftSaverInterface $draftSaver
     * @param AuthoredPublisherInterface $publisher
     * @param TemplateOverrideRepositoryInterface $overrideRepository
     * @param ScopeLockingTransactionInterface $scopeTransaction
     */
    public function __construct(
        private readonly TemplateDraftSaverInterface $draftSaver,
        private readonly AuthoredPublisherInterface $publisher,
        private readonly TemplateOverrideRepositoryInterface $overrideRepository,
        private readonly ScopeLockingTransactionInterface $scopeTransaction
    ) {
    }

    /**
     * @inheritDoc
     *
     * The edit's transaction locks what the save of the edit locks, in the scope lock's one order, before
     * anything is read or stored: the template and store published into, together with those of the override
     * the edit starts from unless the edit is forced into a new draft. The save and the publication lock again
     * inside, already holding their locks. Locked alone first, the scope published into would be taken before
     * the scope of an All Store Views override the edit starts from, while an autosave of that override takes
     * them the other way round: each would hold one and wait for the other.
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
        $work = function () use (
            $templateIdentifier,
            $storeId,
            $templateContent,
            $fields,
            $entityId,
            $forceNew,
            $versionComment,
            $author
        ): array {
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
            $publishedId = $this->publisher->publishAs($saved['entity_id'], $versionComment, $author);

            return [
                'entity_id' => $publishedId,
                'forked' => $saved['forked'],
                'is_active' => $this->overrideRepository->getById($publishedId)->getIsActive(),
            ];
        };

        return $entityId !== null && !$forceNew
            ? $this->scopeTransaction->runOnScopeAndScopeOf($templateIdentifier, $storeId, $entityId, $work)
            : $this->scopeTransaction->runOnScope($templateIdentifier, $storeId, $work);
    }
}
