<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Hryvinskyi\EmailTemplateEditor\Api\OverrideSwitchInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Storage\ScopeLockingTransactionInterface;

class OverrideSwitch implements OverrideSwitchInterface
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
     * row locks them, so the switch reads the row as an edit that committed while it waited left it.
     */
    public function switchTo(int $overrideId, ?bool $active, ?array $author): bool
    {
        return $this->scopeTransaction->runOnScopeOf(
            $overrideId,
            function () use ($overrideId, $active, $author): bool {
                $override = $this->overrideRepository->getById($overrideId);
                $state = $active ?? !$override->getIsActive();
                $override->setIsActive($state);
                $this->lastEditorStamp->stamp($override, $author);
                $this->overrideRepository->save($override);

                return $state;
            }
        );
    }
}
