<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Version;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterfaceFactory;
use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateVersionInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateVersionRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Version\Restore;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\AnswersFailedWrites;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\TestCase;

class RestoreTest extends TestCase
{
    use AnswersFailedWrites;

    /**
     * A restored draft the database refuses to store is reported without the database's text
     *
     * @return void
     */
    public function testAFailedRestoreIsReportedWithoutItsDatabaseText(): void
    {
        $versions = $this->createMock(TemplateVersionRepositoryInterface::class);
        $versions->method('getById')->willReturn($this->createMock(TemplateVersionInterface::class));
        $repository = $this->createMock(TemplateOverrideRepositoryInterface::class);
        $repository->method('getDraft')->willReturn($this->createMock(TemplateOverrideInterface::class));
        $repository->method('save')->willThrowException($this->failedSave());
        $session = $this->getMockBuilder(Session::class)->disableOriginalConstructor()
            ->addMethods(['getUser'])->getMock();

        (new Restore(
            $this->contextWith(['version_id' => '3']),
            $this->answeringJson(),
            $versions,
            $repository,
            $this->generatedFactory(TemplateOverrideInterfaceFactory::class),
            $session,
            $this->wording(),
            $this->createMock(DateTime::class)
        ))->execute();

        self::assertSame(
            ['success' => false, 'message' => 'The version could not be restored. See the log for details.'],
            $this->answer
        );
    }
}
