<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface as Override;
use Hryvinskyi\EmailTemplateEditor\Model\TemplateReset;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Fixture\RecordsLockedOverrideWrites;
use PHPUnit\Framework\TestCase;

/**
 * A reset leaves no override of the template and store view, once nobody else can write them
 */
class TemplateResetTest extends TestCase
{
    use RecordsLockedOverrideWrites;

    /**
     * The template and store view are locked before their overrides are read, and all go in one transaction
     *
     * An override written while the reset waits is then read with the rest and removed with them.
     *
     * @return void
     */
    public function testTheScopeIsLockedBeforeItsOverridesAreReadAndDeleted(): void
    {
        $this->storedOverride(31, [Override::STATUS => Override::STATUS_DRAFT]);

        $this->reset()->reset('design_email_footer_template', 4);

        self::assertSame(
            [
                'begin',
                'lock design_email_footer_template in 4',
                'read every override of design_email_footer_template in 4',
                'delete 31',
                'commit',
            ],
            $this->steps
        );
    }

    /**
     * Every override of the template and store view goes, whatever its status and state
     *
     * The overrides of another store view are kept.
     *
     * @return void
     */
    public function testEveryOverrideOfTheTemplateAndStoreViewIsRemovedAndNoneOfAnotherStoreView(): void
    {
        $this->storedOverride(30, [Override::STATUS => Override::STATUS_PUBLISHED]);
        $this->storedOverride(31, [
            Override::STATUS => Override::STATUS_PUBLISHED,
            Override::ACTIVE_FROM => '2026-12-01 00:00:00',
        ]);
        $this->storedOverride(32, [Override::STATUS => Override::STATUS_PUBLISHED, Override::IS_ACTIVE => 0]);
        $this->storedOverride(33, [Override::STATUS => Override::STATUS_SCHEDULED]);
        $this->storedOverride(34, [Override::STATUS => Override::STATUS_DRAFT]);
        $this->storedOverride(35, [Override::STATUS => Override::STATUS_PUBLISHED, Override::STORE_ID => 0]);

        $this->reset()->reset('design_email_footer_template', 4);

        self::assertSame([35], array_keys($this->rows));
    }

    /**
     * The reset over the stored overrides
     *
     * @return TemplateReset
     */
    private function reset(): TemplateReset
    {
        return new TemplateReset($this->overrideRows(), $this->recordingScopeTransaction());
    }
}
