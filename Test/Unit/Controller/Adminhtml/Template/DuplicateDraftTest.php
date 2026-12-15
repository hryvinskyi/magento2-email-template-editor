<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterfaceFactory;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template\DuplicateDraft;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\AnswersFailedWrites;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\TestCase;

class DuplicateDraftTest extends TestCase
{
    use AnswersFailedWrites;

    /**
     * A copy the database refuses to store is reported without the database's text
     *
     * @return void
     */
    public function testAFailedCopyIsReportedWithoutItsDatabaseText(): void
    {
        $source = $this->createMock(TemplateOverrideInterface::class);
        $source->method('getTemplateIdentifier')->willReturn('sales_email_order_template');
        $repository = $this->createMock(TemplateOverrideRepositoryInterface::class);
        $repository->method('getById')->willReturn($source);
        $repository->method('save')->willThrowException($this->failedSave());
        $factory = $this->generatedFactory(TemplateOverrideInterfaceFactory::class);
        $factory->method('create')->willReturn($this->createMock(TemplateOverrideInterface::class));
        $session = $this->getMockBuilder(Session::class)->disableOriginalConstructor()
            ->addMethods(['getUser'])->getMock();

        (new DuplicateDraft(
            $this->contextWith(['entity_id' => '5']),
            $this->answeringJson(),
            $repository,
            $factory,
            $session,
            $this->wording(),
            $this->createMock(DateTime::class)
        ))->execute();

        self::assertSame(
            ['success' => false, 'message' => 'The draft could not be duplicated. See the log for details.'],
            $this->answer
        );
    }
}
