<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template\Reset;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\AnswersFailedWrites;
use PHPUnit\Framework\TestCase;

class ResetTest extends TestCase
{
    use AnswersFailedWrites;

    /**
     * A reset the database refuses is reported without the database's text
     *
     * @return void
     */
    public function testAFailedResetIsReportedWithoutItsDatabaseText(): void
    {
        $repository = $this->createMock(TemplateOverrideRepositoryInterface::class);
        $repository->method('getPublished')->willReturn($this->createMock(TemplateOverrideInterface::class));
        $repository->method('delete')->willThrowException($this->failedDelete());
        $context = $this->contextWith(['template_identifier' => 'sales_email_order_template', 'store_id' => '1']);

        (new Reset($context, $this->answeringJson(), $repository, $this->wording()))->execute();

        self::assertSame(
            ['success' => false, 'message' => 'The template could not be reset. See the log for details.'],
            $this->answer
        );
    }
}
