<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model\Template;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The template list and override rows the loader tests run against
 */
abstract class TemplateListTestCase extends TestCase
{
    protected const TEMPLATE_ID = 'sales_email_order_template';
    protected const OTHER_TEMPLATE_ID = 'customer_password_reset_password_template';

    /**
     * The two-entry template list every test runs against
     *
     * @return array<int, array{value: string, label: string, group: string}>
     */
    protected function availableTemplates(): array
    {
        return [
            ['value' => self::TEMPLATE_ID, 'label' => 'New Order', 'group' => 'Sales'],
            ['value' => self::OTHER_TEMPLATE_ID, 'label' => 'Reset Password', 'group' => 'Customer'],
        ];
    }

    /**
     * Build an override row carrying only what the sidebar order depends on
     *
     * @param int $entityId
     * @param int $storeId
     * @param string $status
     * @param string|null $scheduledAt
     * @return TemplateOverrideInterface&MockObject
     */
    protected function override(
        int $entityId,
        int $storeId,
        string $status,
        ?string $scheduledAt = null
    ): TemplateOverrideInterface&MockObject {
        $override = $this->createMock(TemplateOverrideInterface::class);
        $override->method('getEntityId')->willReturn($entityId);
        $override->method('getStoreId')->willReturn($storeId);
        $override->method('getStatus')->willReturn($status);
        $override->method('getScheduledAt')->willReturn($scheduledAt);

        return $override;
    }
}
