<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model\SampleData;

use Hryvinskyi\EmailTemplateEditor\Api\EmailStoreResolverInterface;
use Hryvinskyi\EmailTemplateEditor\Model\SampleData\CustomDataProvider;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * The store variables of the custom sample are the store the email is sent as
 */
class CustomDataProviderTest extends TestCase
{
    /**
     * For All Store Views the store, its name and the logo's text are the default store view's
     *
     * @return void
     */
    public function testAllStoreViewsNamesTheStoreTheEmailIsSentAs(): void
    {
        $admin = $this->createMock(Store::class);
        $admin->method('getName')->willReturn('Admin');
        $default = $this->createMock(Store::class);
        $default->method('getName')->willReturn('Owl Store');
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturnCallback(
            static fn (?int $storeId): StoreInterface => $storeId === 4 ? $default : $admin
        );
        $resolver = $this->createMock(EmailStoreResolverInterface::class);
        $resolver->method('resolve')->willReturnCallback(
            static fn (int $storeId): int => $storeId === 0 ? 4 : $storeId
        );

        $variables = (new CustomDataProvider($storeManager, $resolver))
            ->getVariables('design_email_footer_template', 0);

        self::assertSame($default, $variables['store']);
        self::assertSame('Owl Store', $variables['logo_alt']);
    }
}
