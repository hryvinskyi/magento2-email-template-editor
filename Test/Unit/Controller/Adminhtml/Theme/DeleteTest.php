<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Theme;

use Hryvinskyi\EmailTemplateEditor\Api\Data\ThemeInterface;
use Hryvinskyi\EmailTemplateEditor\Api\ThemeRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Theme\Delete;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\AnswersFailedWrites;
use PHPUnit\Framework\TestCase;

class DeleteTest extends TestCase
{
    use AnswersFailedWrites;

    /**
     * A theme the database refuses to delete is reported without the database's text
     *
     * @return void
     */
    public function testAFailedDeleteIsReportedWithoutItsDatabaseText(): void
    {
        $themes = $this->createMock(ThemeRepositoryInterface::class);
        $themes->method('getById')->willReturn($this->createMock(ThemeInterface::class));
        $themes->method('delete')->willThrowException($this->failedDelete());

        (new Delete($this->contextWith(['theme_id' => '4']), $this->answeringJson(), $themes, $this->wording()))
            ->execute();

        self::assertSame(
            ['success' => false, 'message' => 'The theme could not be deleted. See the log for details.'],
            $this->answer
        );
    }
}
