<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Theme;

use Hryvinskyi\EmailTemplateEditor\Api\ThemeWriterInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Theme\ChangeScope;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\AnswersFailedWrites;
use PHPUnit\Framework\TestCase;

class ChangeScopeTest extends TestCase
{
    use AnswersFailedWrites;

    /**
     * A move the database refuses to store is reported without the database's text
     *
     * @return void
     */
    public function testAFailedMoveIsReportedWithoutItsDatabaseText(): void
    {
        $writer = $this->createMock(ThemeWriterInterface::class);
        $writer->method('changeScope')->willThrowException($this->failedSave());
        $context = $this->contextWith(['theme_id' => '4', 'target_store_id' => '1']);

        (new ChangeScope($context, $this->answeringJson(), $writer, $this->wording()))->execute();

        self::assertSame(
            ['success' => false, 'message' => 'The theme scope could not be changed. See the log for details.'],
            $this->answer
        );
    }
}
