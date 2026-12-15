<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model;

use Hryvinskyi\EmailTemplateEditor\Model\EmailStoreResolver;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * An email for one store view is that store's; one for All Store Views is the default store view's
 */
class EmailStoreResolverTest extends TestCase
{
    /**
     * A store view that was chosen is kept
     *
     * @return void
     */
    public function testAChosenStoreViewIsKept(): void
    {
        self::assertSame(3, $this->resolver(4)->resolve(3));
    }

    /**
     * All Store Views is the default store view, whichever store comes first in the list
     *
     * @return void
     */
    public function testAllStoreViewsIsTheDefaultStoreView(): void
    {
        self::assertSame(4, $this->resolver(4)->resolve(0));
    }

    /**
     * Without a default store view there is no store to render and send as, and that is said
     *
     * @return void
     */
    public function testAllStoreViewsWithoutADefaultStoreViewIsRefused(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('There is no default store view to render and send this email as.');

        $this->resolver(null)->resolve(0);
    }

    /**
     * The resolver over a shop whose default store view has the given id, or that has none
     *
     * @param int|null $defaultStoreViewId
     * @return EmailStoreResolver
     */
    private function resolver(?int $defaultStoreViewId): EmailStoreResolver
    {
        $first = $this->createMock(StoreInterface::class);
        $first->method('getId')->willReturn(1);
        $default = null;
        if ($defaultStoreViewId !== null) {
            $default = $this->createMock(StoreInterface::class);
            $default->method('getId')->willReturn($defaultStoreViewId);
        }

        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn([1 => $first]);
        $storeManager->method('getDefaultStoreView')->willReturn($default);

        return new EmailStoreResolver($storeManager);
    }
}
