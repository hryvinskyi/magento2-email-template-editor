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
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template\RenameDraft;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\AnswersFailedWrites;
use PHPUnit\Framework\TestCase;

class RenameDraftTest extends TestCase
{
    use AnswersFailedWrites;

    /**
     * A rename the database refuses is reported without the database's text
     *
     * @return void
     */
    public function testAFailedRenameIsReportedWithoutItsDatabaseText(): void
    {
        $repository = $this->createMock(TemplateOverrideRepositoryInterface::class);
        $repository->method('getById')->willReturn($this->createMock(TemplateOverrideInterface::class));
        $repository->method('save')->willThrowException($this->failedSave());
        $context = $this->contextWith(['entity_id' => '5', 'draft_name' => 'Spring']);

        (new RenameDraft($context, $this->answeringJson(), $repository, $this->wording()))->execute();

        self::assertSame(
            ['success' => false, 'message' => 'The draft could not be renamed. See the log for details.'],
            $this->answer
        );
    }
}
