<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model\SampleData\MockVariableBuilder;

use Hryvinskyi\EmailTemplateEditor\Api\EmailStoreResolverInterface;
use Hryvinskyi\EmailTemplateEditor\Model\SampleData\MockVariableBuilder\AdminMockBuilder;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * The invented sample of an admin or header/footer email names the store it is sent as
 */
class AdminMockBuilderTest extends TestCase
{
    /**
     * For All Store Views the sample's store is the default store view, not the admin store
     *
     * @return void
     */
    public function testAllStoreViewsNamesTheStoreTheEmailIsSentAs(): void
    {
        $stores = [0 => $this->createMock(StoreInterface::class), 4 => $this->createMock(StoreInterface::class)];
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturnCallback(
            static fn (int $storeId): StoreInterface => $stores[$storeId]
        );
        $resolver = $this->createMock(EmailStoreResolverInterface::class);
        $resolver->method('resolve')->willReturnCallback(
            static fn (int $storeId): int => $storeId === 0 ? 4 : $storeId
        );

        $variables = (new AdminMockBuilder($storeManager, $resolver))->build('design_email_footer_template', 0);

        self::assertSame($stores[4], $variables['store'] ?? null);
    }
}
