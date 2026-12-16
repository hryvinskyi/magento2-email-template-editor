<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateVersionInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateVersionInterfaceFactory;
use Hryvinskyi\EmailTemplateEditor\Api\ScheduleConflictDetectorInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateVersionRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Author\SignedInAdministratorInterface;
use Hryvinskyi\EmailTemplateEditor\Model\LastEditorStamp;
use Hryvinskyi\EmailTemplateEditor\Model\PublicationSchedulerInterface;
use Hryvinskyi\EmailTemplateEditor\Model\PublicationWindowGuard;
use Hryvinskyi\EmailTemplateEditor\Model\PublishedVersionRecorder;
use Hryvinskyi\EmailTemplateEditor\Model\TemplatePublisher;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Fixture\MocksGeneratedFactories;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Fixture\RecordsPublicationTable;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Publishing, seen through the one rule it is responsible for: a template and store hold at most
 * one published override that carries no availability window.
 *
 * Nothing else enforces that. The lookups that resolve what an email uses only ever read, so if
 * two undated rows are ever written there is nothing to say which of them the admin meant.
 */
class TemplatePublisherTest extends TestCase
{
    use MocksGeneratedFactories;
    use RecordsPublicationTable;

    /**
     * The override repository the publisher reads and writes
     *
     * @var TemplateOverrideRepositoryInterface&MockObject
     */
    private TemplateOverrideRepositoryInterface&MockObject $overrideRepository;

    /**
     * The version repository the publisher counts and stores versions in
     *
     * @var TemplateVersionRepositoryInterface&MockObject
     */
    private TemplateVersionRepositoryInterface&MockObject $versionRepository;

    /**
     * The service that schedules publications and changes published windows
     *
     * @var PublicationSchedulerInterface&MockObject
     */
    private PublicationSchedulerInterface&MockObject $scheduler;

    /**
     * The administrator the request runs as
     *
     * @var SignedInAdministratorInterface&MockObject
     */
    private SignedInAdministratorInterface&MockObject $administrator;

    /**
     * The author each stored version was recorded under, by admin id and username, in order
     *
     * @var list<array{int|null, string|null}>
     */
    private array $versionAuthors = [];

    /**
     * @var TemplatePublisher
     */
    private TemplatePublisher $publisher;

    protected function setUp(): void
    {
        $this->overrideRepository = $this->overrideTable();

        $this->versionRepository = $this->createMock(TemplateVersionRepositoryInterface::class);
        $this->versionRepository->method('getNextVersionNumber')->willReturnCallback(
            function (): int {
                $this->steps[] = 'count versions';

                return 1;
            }
        );

        $versionFactory = $this->generatedFactory(TemplateVersionInterfaceFactory::class);
        $versionFactory->method('create')->willReturnCallback(
            function (): TemplateVersionInterface {
                $version = $this->createMock(TemplateVersionInterface::class);
                $index = count($this->versionAuthors);
                $this->versionAuthors[$index] = [null, null];
                $version->method('setAdminUserId')->willReturnCallback(
                    function (?int $id) use ($version, $index): TemplateVersionInterface {
                        $this->versionAuthors[$index][0] = $id;

                        return $version;
                    }
                );
                $version->method('setAdminUsername')->willReturnCallback(
                    function (?string $name) use ($version, $index): TemplateVersionInterface {
                        $this->versionAuthors[$index][1] = $name;

                        return $version;
                    }
                );

                return $version;
            }
        );

        $this->administrator = $this->createMock(SignedInAdministratorInterface::class);

        $dateTime = $this->createMock(DateTime::class);
        $dateTime->method('gmtDate')->willReturn('2026-07-28 12:00:00');

        $this->scheduler = $this->createMock(PublicationSchedulerInterface::class);

        $this->publisher = new TemplatePublisher(
            $this->overrideRepository,
            $this->recordingScopeTransaction(),
            new PublicationWindowGuard(
                $this->overrideRepository,
                $this->createMock(ScheduleConflictDetectorInterface::class)
            ),
            new PublishedVersionRecorder($this->versionRepository, $versionFactory, $dateTime),
            $this->administrator,
            new LastEditorStamp($dateTime),
            $this->scheduler
        );
    }

    /**
     * Publishing over an override that was switched off leaves one row, not two
     *
     * The switched-off row is the whole point: it does not apply, so a lookup for what applies
     * cannot see it, and a uniqueness check reading that lookup would walk straight past it and
     * leave it in the table. Two undated rows would then sit on one template and store, and
     * switching the older one back on would put it in front of the one just published.
     *
     * @return void
     */
    public function testPublishingOverASwitchedOffUndatedOverrideLeavesExactlyOneRow(): void
    {
        $this->givenRow(7, TemplateOverrideInterface::STATUS_PUBLISHED, false);
        $this->givenRow(5, TemplateOverrideInterface::STATUS_DRAFT);

        $this->overrideRepository->expects(self::never())->method('getImmediatePublished');

        self::assertSame(5, $this->publisher->publish(5));
        self::assertSame([5], array_keys($this->undatedPublishedRows()));
    }

    /**
     * A publication through the published contract is versioned and stamped under the administrator signed in
     *
     * @return void
     */
    public function testAPublicationIsRecordedUnderTheAdministratorSignedIn(): void
    {
        $this->administrator->method('current')->willReturn(['id' => 7, 'name' => 'olena']);
        $this->givenRow(5, TemplateOverrideInterface::STATUS_DRAFT);

        $this->publisher->publish(5);

        self::assertSame([[7, 'olena']], $this->versionAuthors);
        self::assertSame(
            [7, 'olena'],
            [
                $this->rows[5][TemplateOverrideInterface::LAST_EDITED_BY_USER_ID] ?? null,
                $this->rows[5][TemplateOverrideInterface::LAST_EDITED_BY_USERNAME] ?? null,
            ]
        );
    }

    public function testPublishingOverALiveUndatedOverrideStillReplacesIt(): void
    {
        $this->givenRow(7, TemplateOverrideInterface::STATUS_PUBLISHED);
        $this->givenRow(5, TemplateOverrideInterface::STATUS_DRAFT);

        $this->publisher->publish(5);

        self::assertSame([5], array_keys($this->undatedPublishedRows()));
    }

    public function testPublishingIntoAFreeSlotRemovesNothing(): void
    {
        $this->givenRow(5, TemplateOverrideInterface::STATUS_DRAFT);

        $this->overrideRepository->expects(self::never())->method('delete');

        $this->publisher->publish(5);

        self::assertSame([5], array_keys($this->undatedPublishedRows()));
    }

    public function testAnotherTemplatesSlotHolderIsLeftAlone(): void
    {
        $this->givenRow(7, TemplateOverrideInterface::STATUS_PUBLISHED, false, 'sales_email_invoice_template');
        $this->givenRow(5, TemplateOverrideInterface::STATUS_DRAFT);

        $this->publisher->publish(5);

        self::assertSame([7, 5], array_keys($this->rows), 'The slot is per template and store.');
    }

    /**
     * A publication locks its template and store, inside its own transaction, before it reads
     *
     * Version numbers are counted per template and store. Taking the lock that every publication
     * of the same template and store takes before the override is read and the versions are
     * counted is what keeps two publications from counting the same number.
     *
     * @return void
     */
    public function testAPublicationLocksItsTemplateAndStoreBeforeReadingAnything(): void
    {
        $this->givenRow(5, TemplateOverrideInterface::STATUS_DRAFT);

        $this->publisher->publish(5);

        self::assertSame(['begin', 'lock scope of 5', 'read 5'], array_slice($this->steps, 0, 3));
        self::assertSame(['count versions', 'commit'], array_values(array_intersect(
            $this->steps,
            ['count versions', 'commit']
        )));
    }

    /**
     * A version that cannot be saved fails the publication instead of being skipped
     *
     * @return void
     */
    public function testAVersionThatCannotBeSavedFailsThePublication(): void
    {
        $this->givenRow(5, TemplateOverrideInterface::STATUS_DRAFT);
        $this->versionRepository->method('save')->willThrowException(
            new CouldNotSaveException(__('The email template version could not be saved. See the log for details.'))
        );
        $this->overrideRepository->expects(self::never())->method('save');

        $this->expectException(CouldNotSaveException::class);

        $this->publisher->publish(5);
    }

    /**
     * A schedule asked of the publisher reaches the scheduler with every value it was asked with
     *
     * The publisher's published signatures stay as they are while the scheduling lives in a
     * service of its own; the hand-over is the only thing that can lose or swap a value on the way.
     *
     * @return void
     */
    public function testASchedulingRequestReachesTheSchedulerWithEveryValue(): void
    {
        $this->scheduler->expects(self::once())->method('schedulePublish')->with(
            9,
            '2026-08-01 00:00:00',
            'Autumn copy',
            '2026-08-01 00:00:00',
            '2026-09-01 00:00:00'
        );

        $this->publisher->schedulePublish(
            9,
            '2026-08-01 00:00:00',
            'Autumn copy',
            '2026-08-01 00:00:00',
            '2026-09-01 00:00:00'
        );
    }

    /**
     * A window change asked of the publisher reaches the scheduler with both of its bounds, in order
     *
     * @return void
     */
    public function testAWindowChangeReachesTheSchedulerWithBothBoundsInOrder(): void
    {
        $this->scheduler->expects(self::once())->method('updateSchedule')->with(
            9,
            '2026-08-01 00:00:00',
            '2026-09-01 00:00:00'
        );

        $this->publisher->updateSchedule(9, '2026-08-01 00:00:00', '2026-09-01 00:00:00');
    }
}
