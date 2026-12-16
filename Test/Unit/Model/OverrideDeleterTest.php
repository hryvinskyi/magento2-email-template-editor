<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface as Override;
use Hryvinskyi\EmailTemplateEditor\Model\OverrideDeleter;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Fixture\RecordsLockedOverrideWrites;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;

/**
 * An override is deleted only while it is still what the person deleting it saw, read once nobody else can write it
 *
 * A publication turns a draft into the published override in place, so a draft discarded after it was published
 * would otherwise take the live content with it.
 */
class OverrideDeleterTest extends TestCase
{
    use RecordsLockedOverrideWrites;

    private const CHANGED = 'Override 22 has changed since the template was loaded, so it was not deleted. '
        . 'Reload the template and try again.';

    /**
     * The scope of the override is locked before the override is read and deleted
     *
     * @return void
     */
    public function testTheScopeIsLockedBeforeTheOverrideIsReadAndDeleted(): void
    {
        $this->storedOverride(22, [Override::STATUS => Override::STATUS_PUBLISHED]);

        $this->deleter()->delete(22, Override::STATUS_PUBLISHED);

        self::assertSame(['begin', 'lock scope of 22', 'read 22', 'delete 22', 'commit'], $this->steps);
        self::assertArrayNotHasKey(22, $this->rows);
    }

    /**
     * A draft published since it was shown is refused, and stays
     *
     * @return void
     */
    public function testAnOverrideWhoseStatusChangedIsRefusedAndKept(): void
    {
        $this->storedOverride(22, [Override::STATUS => Override::STATUS_PUBLISHED]);

        $this->assertRefused(fn () => $this->deleter()->delete(22, Override::STATUS_DRAFT), self::CHANGED);

        self::assertArrayHasKey(22, $this->rows);
        self::assertSame(['begin', 'lock scope of 22', 'read 22'], $this->steps);
    }

    /**
     * An override deleted since it was shown is refused with the same sentence
     *
     * @return void
     */
    public function testAnOverrideThatIsGoneIsRefused(): void
    {
        $this->assertRefused(fn () => $this->deleter()->delete(22, Override::STATUS_DRAFT), self::CHANGED);
    }

    /**
     * The working draft of a template and store view is read only after they are locked
     *
     * @return void
     */
    public function testTheWorkingDraftIsReadAndDeletedOnlyAfterItsScopeIsLocked(): void
    {
        $this->storedOverride(30, [Override::STATUS => Override::STATUS_PUBLISHED]);
        $this->storedOverride(31, [Override::STATUS => Override::STATUS_DRAFT]);

        $this->deleter()->deleteWorkingDraft('design_email_footer_template', 4);

        self::assertSame(
            [
                'begin',
                'lock design_email_footer_template in 4',
                'read the working draft of design_email_footer_template in 4',
                'delete 31',
                'commit',
            ],
            $this->steps
        );
        self::assertSame([30], array_keys($this->rows));
    }

    /**
     * A template and store view without a working draft is refused, and nothing is deleted
     *
     * @return void
     */
    public function testATemplateWithoutAWorkingDraftIsRefused(): void
    {
        $this->storedOverride(30, [Override::STATUS => Override::STATUS_PUBLISHED]);

        $this->assertRefused(
            fn () => $this->deleter()->deleteWorkingDraft('design_email_footer_template', 4),
            'No draft found.'
        );

        self::assertSame([30], array_keys($this->rows));
    }

    /**
     * Run a delete that must be refused with the given sentence
     *
     * @param callable(): void $delete
     * @param string $sentence
     * @return void
     */
    private function assertRefused(callable $delete, string $sentence): void
    {
        try {
            $delete();
            self::fail('The delete was not refused.');
        } catch (LocalizedException $refusal) {
            self::assertSame($sentence, $refusal->getMessage());
        }
    }

    /**
     * The deleter over the stored overrides
     *
     * @return OverrideDeleter
     */
    private function deleter(): OverrideDeleter
    {
        return new OverrideDeleter($this->overrideRows(), $this->recordingScopeTransaction());
    }
}
