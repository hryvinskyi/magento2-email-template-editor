<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\ScheduleConflictDetectorInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Model\PublicationWindowGuard;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;

/**
 * What an administrator is told when a window overlaps the windows of other overrides
 */
class PublicationWindowGuardTest extends TestCase
{
    /**
     * Each overlapping override is named, by its draft name or, when it has none, by its id
     *
     * @return void
     */
    public function testAnOverlapIsRefusedNamingEachOverrideItOverlaps(): void
    {
        $detector = $this->createMock(ScheduleConflictDetectorInterface::class);
        $detector->method('detect')->with('sales_email_order_template', 3, '2026-08-01 00:00:00', null, 9)
            ->willReturn([
                ['entity_id' => 4, 'draft_name' => 'Spring sale', 'active_from' => null, 'active_to' => null],
                ['entity_id' => 12, 'draft_name' => null, 'active_from' => null, 'active_to' => null],
            ]);

        $override = $this->createMock(TemplateOverrideInterface::class);
        $override->method('getEntityId')->willReturn(9);
        $override->method('getTemplateIdentifier')->willReturn('sales_email_order_template');
        $override->method('getStoreId')->willReturn(3);

        $guard = new PublicationWindowGuard($this->createMock(TemplateOverrideRepositoryInterface::class), $detector);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Schedule conflicts detected with: Spring sale, Override #12');

        $guard->refuseOverlaps($override, '2026-08-01 00:00:00', null);
    }
}
