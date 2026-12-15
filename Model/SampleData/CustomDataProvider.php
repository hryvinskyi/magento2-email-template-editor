<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\SampleData;

use Hryvinskyi\EmailTemplateEditor\Api\EmailStoreResolverInterface;
use Hryvinskyi\EmailTemplateEditor\Api\SampleDataProviderInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

class CustomDataProvider implements SampleDataProviderInterface
{
    /**
     * @param StoreManagerInterface $storeManager
     * @param EmailStoreResolverInterface $emailStoreResolver
     */
    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly EmailStoreResolverInterface $emailStoreResolver
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getLabel(): string
    {
        return 'Custom JSON';
    }

    /**
     * @inheritDoc
     */
    public function getCode(): string
    {
        return 'custom';
    }

    /**
     * @inheritDoc
     */
    public function supportsEntitySearch(): bool
    {
        return false;
    }

    /**
     * @inheritDoc
     */
    public function searchEntities(string $query, int $storeId, int $limit = 10): array
    {
        return [];
    }

    /**
     * @inheritDoc
     */
    public function getVariables(string $templateIdentifier, int $storeId, ?string $entityId = null): array
    {
        // The sample names the store the email is rendered and sent as; for All Store Views that is
        // the default store view, never the admin store.
        $store = $this->storeManager->getStore($this->emailStoreResolver->resolve($storeId));

        // logo_url is intentionally omitted so Magento\Email\Model\AbstractTemplate::addEmailVariables()
        // resolves the configured email logo (design/email/logo) or the default one. Passing an empty
        // string here would satisfy isset() and suppress that resolution, rendering src="".
        return [
            'store' => $store,
            'store_name' => $store->getName(),
            'store_url' => $store instanceof Store ? $store->getBaseUrl() : '',
            'store_email' => 'support@example.com',
            'store_phone' => '+1 (555) 123-4567',
            'logo_alt' => $store->getName(),
        ];
    }
}
