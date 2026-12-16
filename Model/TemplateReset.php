<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateResetInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Storage\ScopeLockingTransactionInterface;

class TemplateReset implements TemplateResetInterface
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
     * The template and store view are locked before their overrides are read, as every write there locks them,
     * so an override written while the reset waited is read and removed with the rest. The overrides are read in
     * every status, as the repository reads them when no status is named.
     */
    public function reset(string $templateIdentifier, int $storeId): void
    {
        $this->scopeTransaction->runOnScope(
            $templateIdentifier,
            $storeId,
            function () use ($templateIdentifier, $storeId): void {
                $overrides = $this->overrideRepository->getOverridesForIdentifiers([$templateIdentifier], [$storeId]);

                foreach ($overrides[$templateIdentifier] ?? [] as $override) {
                    $this->overrideRepository->delete($override);
                }
            }
        );
    }
}
