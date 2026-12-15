<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Hryvinskyi\EmailTemplateEditor\Api\EmailStoreResolverInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;

class EmailStoreResolver implements EmailStoreResolverInterface
{
    /**
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @inheritDoc
     *
     * Magento refuses to disable the default store view, so it is always one that can be sent as.
     */
    public function resolve(int $storeId): int
    {
        if ($storeId !== 0) {
            return $storeId;
        }

        $defaultStoreView = $this->storeManager->getDefaultStoreView();
        if ($defaultStoreView === null) {
            throw new LocalizedException(
                __('There is no default store view to render and send this email as.')
            );
        }

        return (int)$defaultStoreView->getId();
    }
}
