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
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template\DeleteDraft;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\AnswersFailedWrites;
use PHPUnit\Framework\TestCase;

class DeleteDraftTest extends TestCase
{
    use AnswersFailedWrites;

    /**
     * A draft the database refuses to delete is reported without the database's text
     *
     * @return void
     */
    public function testAFailedDeleteIsReportedWithoutItsDatabaseText(): void
    {
        $repository = $this->createMock(TemplateOverrideRepositoryInterface::class);
        $repository->method('getById')->willReturn($this->createMock(TemplateOverrideInterface::class));
        $repository->method('delete')->willThrowException($this->failedDelete());

        $context = $this->contextWith(['entity_id' => '5']);

        (new DeleteDraft($context, $this->answeringJson(), $repository, $this->wording()))->execute();

        self::assertSame(
            ['success' => false, 'message' => 'The draft could not be deleted. See the log for details.'],
            $this->answer
        );
    }
}
