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
use Hryvinskyi\EmailTemplateEditor\Model\Author\SignedInAdministratorInterface;
use Hryvinskyi\EmailTemplateEditor\Model\LastEditorStamp;
use Hryvinskyi\EmailTemplateEditor\Model\PublicationScheduler;
use Hryvinskyi\EmailTemplateEditor\Model\PublicationWindowGuard;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Fixture\RecordsPublicationTable;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Scheduling a publication and changing a published window, under the rule publishing keeps: a template
 * and store hold at most one published override that carries no availability window
 */
class PublicationSchedulerTest extends TestCase
{
    use RecordsPublicationTable;

    /**
     * The administrator the request runs as
     *
     * @var SignedInAdministratorInterface&MockObject
     */
    private SignedInAdministratorInterface&MockObject $administrator;

    /**
     * @var PublicationScheduler
     */
    private PublicationScheduler $scheduler;

    protected function setUp(): void
    {
        $overrideRepository = $this->overrideTable();

        $this->administrator = $this->createMock(SignedInAdministratorInterface::class);

        $dateTime = $this->createMock(DateTime::class);
        $dateTime->method('gmtDate')->willReturn('2026-07-28 12:00:00');

        $this->scheduler = new PublicationScheduler(
            $overrideRepository,
            $this->recordingScopeTransaction(),
            new PublicationWindowGuard(
                $overrideRepository,
                $this->createMock(ScheduleConflictDetectorInterface::class)
            ),
            $this->administrator,
            new LastEditorStamp($dateTime)
        );
    }

    /**
     * The two ways of changing a stored override's schedule
     *
     * @return array<string, array{0: callable(PublicationScheduler): void}>
     */
    public static function scheduleChangeProvider(): array
    {
        return [
            'scheduling a publication' => [
                static fn (PublicationScheduler $scheduler) => $scheduler->schedulePublish(
                    9,
                    '2026-08-01 00:00:00'
                ),
            ],
            'changing the window of a published override' => [
                static fn (PublicationScheduler $scheduler) => $scheduler->updateSchedule(
                    9,
                    '2026-08-01 00:00:00',
                    '2026-09-01 00:00:00'
                ),
            ],
        ];
    }

    /**
     * A schedule change locks the template and store, inside its own transaction, before it reads the row
     *
     * The lock comes first so the status and window checks read the row as committed by any write that
     * finished while the change waited, never the row as it stood before the wait.
     *
     * @param callable(PublicationScheduler): void $change
     * @return void
     */
    #[DataProvider('scheduleChangeProvider')]
    public function testAScheduleChangeLocksTheTemplateAndStoreBeforeReadingTheRow(callable $change): void
    {
        $this->givenRow(9, TemplateOverrideInterface::STATUS_PUBLISHED, true, self::IDENTIFIER, '2026-06-01 00:00:00');

        $change($this->scheduler);

        self::assertSame(['begin', 'lock scope of 9', 'read 9', 'save 9', 'commit'], $this->steps);
    }

    /**
     * A schedule change is stamped as last edited by the administrator signed in
     *
     * @param callable(PublicationScheduler): void $change
     * @return void
     */
    #[DataProvider('scheduleChangeProvider')]
    public function testAScheduleChangeIsStampedUnderTheAdministratorSignedIn(callable $change): void
    {
        $this->administrator->method('current')->willReturn(['id' => 7, 'name' => 'olena']);
        $this->givenRow(9, TemplateOverrideInterface::STATUS_PUBLISHED, true, self::IDENTIFIER, '2026-06-01 00:00:00');

        $change($this->scheduler);

        self::assertSame(
            [7, 'olena'],
            [
                $this->rows[9][TemplateOverrideInterface::LAST_EDITED_BY_USER_ID] ?? null,
                $this->rows[9][TemplateOverrideInterface::LAST_EDITED_BY_USERNAME] ?? null,
            ]
        );
    }

    /**
     * Removing a schedule is refused while a switched-off override holds the undated slot
     *
     * The mirror of the publish path: this is the other way a second undated row could appear.
     *
     * @return void
     */
    public function testUnschedulingIsRefusedWhileASwitchedOffOverrideHoldsTheSlot(): void
    {
        $this->givenRow(7, TemplateOverrideInterface::STATUS_PUBLISHED, false);
        $this->givenRow(9, TemplateOverrideInterface::STATUS_PUBLISHED, true, self::IDENTIFIER, '2026-06-01 00:00:00');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Another immediate published override already exists');

        $this->scheduler->updateSchedule(9, null, null);
    }

    public function testUnschedulingIsAllowedIntoAFreeSlot(): void
    {
        $this->givenRow(9, TemplateOverrideInterface::STATUS_PUBLISHED, true, self::IDENTIFIER, '2026-06-01 00:00:00');

        $this->scheduler->updateSchedule(9, null, null);

        self::assertSame([9], array_keys($this->undatedPublishedRows()));
    }
}
