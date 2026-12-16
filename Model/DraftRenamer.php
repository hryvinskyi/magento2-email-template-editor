<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Hryvinskyi\EmailTemplateEditor\Api\DraftRenamerInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Storage\ScopeLockingTransactionInterface;
use Magento\Framework\Exception\LocalizedException;

class DraftRenamer implements DraftRenamerInterface
{
    /**
     * @param TemplateOverrideRepositoryInterface $overrideRepository
     * @param ScopeLockingTransactionInterface $scopeTransaction
     * @param LastEditorStampInterface $lastEditorStamp
     */
    public function __construct(
        private readonly TemplateOverrideRepositoryInterface $overrideRepository,
        private readonly ScopeLockingTransactionInterface $scopeTransaction,
        private readonly LastEditorStampInterface $lastEditorStamp
    ) {
    }

    /**
     * @inheritDoc
     *
     * The template and store of the override are locked before the row is read, as every write of the
     * row locks them, so the rename reads the row as an edit that committed while it waited left it.
     */
    public function rename(int $overrideId, string $draftName, ?array $author): void
    {
        if ($draftName === '') {
            throw new LocalizedException(__('Draft name is required.'));
        }

        $this->scopeTransaction->runOnScopeOf(
            $overrideId,
            function () use ($overrideId, $draftName, $author): void {
                $override = $this->overrideRepository->getById($overrideId);
                $override->setDraftName($draftName);
                $this->lastEditorStamp->stamp($override, $author);
                $this->overrideRepository->save($override);
            }
        );
    }
}
