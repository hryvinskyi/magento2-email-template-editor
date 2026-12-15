<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Api\TemplatePublisherInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template\UpdateSchedule;
use Hryvinskyi\EmailTemplateEditor\Model\Schedule\PublicationWindowInterface;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\AnswersFailedWrites;
use PHPUnit\Framework\TestCase;

class UpdateScheduleTest extends TestCase
{
    use AnswersFailedWrites;

    /**
     * A schedule the database refuses to store is reported without the database's text
     *
     * @return void
     */
    public function testAFailedScheduleChangeIsReportedWithoutItsDatabaseText(): void
    {
        $publisher = $this->createMock(TemplatePublisherInterface::class);
        $publisher->method('updateSchedule')->willThrowException($this->failedSave());
        $context = $this->contextWith(['entity_id' => '5', 'active_from' => '2026-07-01 00:00:00']);

        (new UpdateSchedule(
            $context,
            $this->answeringJson(),
            $publisher,
            $this->wording(),
            $this->createMock(PublicationWindowInterface::class)
        ))->execute();

        self::assertSame(
            ['success' => false, 'message' => 'The schedule could not be changed. See the log for details.'],
            $this->answer
        );
    }

    /**
     * A stored schedule is answered with its verdict and the time of the selected store view's clock
     *
     * @return void
     */
    public function testAStoredScheduleIsAnsweredWithItsWindowVerdict(): void
    {
        $window = $this->createMock(PublicationWindowInterface::class);
        $window->method('judge')->willReturnMap([
            ['2026-07-01 00:00:00', null, 4, PublicationWindowInterface::STARTS_LATER],
        ]);
        $window->method('now')->willReturnMap([[4, '2026-06-02 01:30:00']]);
        $context = $this->contextWith(
            ['entity_id' => '5', 'active_from' => '2026-07-01 00:00:00', 'store_id' => '4']
        );
        $publisher = $this->createMock(TemplatePublisherInterface::class);

        (new UpdateSchedule($context, $this->answeringJson(), $publisher, $this->wording(), $window))->execute();

        self::assertIsArray($this->answer);
        self::assertSame(
            [PublicationWindowInterface::STARTS_LATER, '2026-06-02 01:30:00'],
            [$this->answer['window'] ?? null, $this->answer['window_now'] ?? null]
        );
    }
}
