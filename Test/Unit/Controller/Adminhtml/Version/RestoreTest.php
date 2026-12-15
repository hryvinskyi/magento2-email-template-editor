<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Version;

use Hryvinskyi\EmailTemplateEditor\Api\VersionRestorerInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Version\Restore;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\AnswersFailedWrites;
use Magento\Backend\Model\Auth\Session;
use PHPUnit\Framework\TestCase;

class RestoreTest extends TestCase
{
    use AnswersFailedWrites;

    /**
     * The version asked for is restored, and the editor is given the draft it became
     *
     * @return void
     */
    public function testTheVersionAskedForIsRestoredAndTheDraftAnswered(): void
    {
        $restorer = $this->createMock(VersionRestorerInterface::class);
        $restorer->expects(self::once())->method('restore')->with(3, null)->willReturn(
            ['entity_id' => 41, 'version_number' => 7, 'content' => '<p>v7</p>', 'subject' => 'Your order']
        );

        $this->restore($restorer);

        self::assertSame(
            [
                'success' => true,
                'entity_id' => 41,
                'content' => '<p>v7</p>',
                'subject' => 'Your order',
                'message' => 'Draft created from version v7. Publish to make it live.',
            ],
            $this->answer
        );
    }

    /**
     * A restored draft the database refuses to store is reported without the database's text
     *
     * @return void
     */
    public function testAFailedRestoreIsReportedWithoutItsDatabaseText(): void
    {
        $restorer = $this->createMock(VersionRestorerInterface::class);
        $restorer->method('restore')->willThrowException($this->failedSave());

        $this->restore($restorer);

        self::assertSame(
            ['success' => false, 'message' => 'The version could not be restored. See the log for details.'],
            $this->answer
        );
    }

    /**
     * Ask the controller to restore version 3, signed in as nobody it can name
     *
     * @param VersionRestorerInterface $restorer
     * @return void
     */
    private function restore(VersionRestorerInterface $restorer): void
    {
        $session = $this->getMockBuilder(Session::class)->disableOriginalConstructor()
            ->addMethods(['getUser'])->getMock();

        (new Restore(
            $this->contextWith(['version_id' => '3']),
            $this->answeringJson(),
            $restorer,
            $session,
            $this->wording()
        ))->execute();
    }
}
