<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Api\TemplateResetInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template\Reset;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\AnswersFailedWrites;
use PHPUnit\Framework\TestCase;

/**
 * The reset the editor sends reaches the template and store view it names, and its outcome is answered
 */
class ResetTest extends TestCase
{
    use AnswersFailedWrites;

    public function testTheTemplateAndStoreViewTheRequestNamesAreReset(): void
    {
        $reset = $this->createMock(TemplateResetInterface::class);
        $reset->expects(self::once())->method('reset')->with('sales_email_order_template', 1);

        $this->reset(['template_identifier' => 'sales_email_order_template', 'store_id' => '1'], $reset);

        self::assertSame(
            ['success' => true, 'message' => 'Template reset to default successfully.'],
            $this->answer
        );
    }

    /**
     * A reset the database refuses is reported without the database's text
     *
     * @return void
     */
    public function testAFailedResetIsReportedWithoutItsDatabaseText(): void
    {
        $reset = $this->createMock(TemplateResetInterface::class);
        $reset->method('reset')->willThrowException($this->failedDelete());

        $this->reset(['template_identifier' => 'sales_email_order_template', 'store_id' => '1'], $reset);

        self::assertSame(
            ['success' => false, 'message' => 'The template could not be reset. See the log for details.'],
            $this->answer
        );
    }

    /**
     * Run the controller
     *
     * @param array<string, string> $params
     * @param TemplateResetInterface $reset
     * @return void
     */
    private function reset(array $params, TemplateResetInterface $reset): void
    {
        (new Reset($this->contextWith($params), $this->answeringJson(), $reset, $this->wording()))->execute();
    }
}
