<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Hryvinskyi\EmailTemplateEditor\Api\OverrideDeleterInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Storage\ScopeLockingTransactionInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;

class OverrideDeleter implements OverrideDeleterInterface
{
    /**
     * @param TemplateOverrideRepositoryInterface $overrideRepository
     * @param ScopeLockingTransactionInterface $scopeTransaction
     */
    public function __construct(
        private readonly TemplateOverrideRepositoryInterface $overrideRepository,
        private readonly ScopeLockingTransactionInterface $scopeTransaction
    ) {
    }

    /**
     * @inheritDoc
     *
     * The template and store view of the override are locked before it is read, as every write there locks them,
     * so an override published while the delete waited is read as published and refused.
     */
    public function delete(int $overrideId, string $expectedStatus): void
    {
        $this->scopeTransaction->runOnScopeOf(
            $overrideId,
            function () use ($overrideId, $expectedStatus): void {
                try {
                    $override = $this->overrideRepository->getById($overrideId);
                } catch (NoSuchEntityException $gone) {
                    throw new LocalizedException($this->changedSince($overrideId), $gone);
                }

                if ($override->getStatus() !== $expectedStatus) {
                    throw new LocalizedException($this->changedSince($overrideId));
                }

                $this->overrideRepository->delete($override);
            }
        );
    }

    /**
     * @inheritDoc
     *
     * The template and store view are locked before their working draft is looked up, as every write there locks
     * them, so a draft published while the delete waits is no longer found as the working draft.
     */
    public function deleteWorkingDraft(string $templateIdentifier, int $storeId): void
    {
        $this->scopeTransaction->runOnScope(
            $templateIdentifier,
            $storeId,
            function () use ($templateIdentifier, $storeId): void {
                $draft = $this->overrideRepository->getDraft($templateIdentifier, $storeId);

                if ($draft === null) {
                    throw new NoSuchEntityException(__('No draft found.'));
                }

                $this->overrideRepository->delete($draft);
            }
        );
    }

    /**
     * The refusal of an override that is no longer what the caller saw
     *
     * @param int $overrideId
     * @return Phrase
     */
    private function changedSince(int $overrideId): Phrase
    {
        return __(
            'Override %1 has changed since the template was loaded, so it was not deleted. Reload the template and try again.',
            $overrideId
        );
    }
}
