<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Api\TestEmailSenderInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template\SendTestEmail;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\AnswersFailedWrites;
use PHPUnit\Framework\TestCase;

/**
 * The test email endpoint hands the editor's buffers to the sender and reports how it went
 */
class SendTestEmailTest extends TestCase
{
    use AnswersFailedWrites;

    /**
     * Everything the editor sends reaches the sender, and the administrator is told where it went
     *
     * @return void
     */
    public function testTheEditorsBuffersAreSentToTheAddressGiven(): void
    {
        $sender = $this->createMock(TestEmailSenderInterface::class);
        $sender->expects(self::once())->method('send')->with(
            'qa@example.com',
            'design_email_footer_template',
            4,
            '<p>x</p>',
            'Hi {{var name}}',
            ['provider_code' => 'specific_order', 'entity_id' => '100', 'custom_variables' => '{"a":1}'],
            ['custom_css' => 'p{}', 'tailwind_css' => '.x{}', 'theme_css' => '@theme {}']
        );

        $this->send($sender, [
            'recipient_email' => ' qa@example.com ',
            'template_identifier' => 'design_email_footer_template',
            'store_id' => '4',
            'template_content' => '<p>x</p>',
            'template_subject' => 'Hi {{var name}}',
            'provider_code' => 'specific_order',
            'entity_id' => '100',
            'custom_variables' => '{"a":1}',
            'custom_css' => 'p{}',
            'tailwind_css' => '.x{}',
            'theme_css' => '@theme {}',
        ]);

        self::assertSame(['success' => true, 'message' => 'Test email sent to qa@example.com'], $this->answer);
    }

    /**
     * An unexpected failure is answered with what did not happen, not with its own text
     *
     * @return void
     */
    public function testAnUnexpectedFailureIsAnsweredWithoutItsOwnText(): void
    {
        $sender = $this->createMock(TestEmailSenderInterface::class);
        $sender->method('send')->willThrowException(
            new \RuntimeException('SQLSTATE[42S02]: Base table or view not found: sales_order')
        );

        $this->send($sender, ['recipient_email' => 'qa@example.com', 'template_content' => '<p>x</p>']);

        self::assertSame(
            ['success' => false, 'message' => 'The test email could not be sent. See the log for details.'],
            $this->answer
        );
    }

    /**
     * Run the endpoint over the given request
     *
     * @param TestEmailSenderInterface $sender
     * @param array<string, mixed> $params
     * @return void
     */
    private function send(TestEmailSenderInterface $sender, array $params): void
    {
        (new SendTestEmail(
            $this->contextWith($params),
            $this->answeringJson(),
            $sender,
            $this->wording()
        ))->execute();
    }
}
