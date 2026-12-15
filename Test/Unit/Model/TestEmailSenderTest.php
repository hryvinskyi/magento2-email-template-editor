<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model;

use Hryvinskyi\EmailTemplateEditor\Api\EditorContentRendererInterface;
use Hryvinskyi\EmailTemplateEditor\Api\EmailStoreResolverInterface;
use Hryvinskyi\EmailTemplateEditor\Exception\RenderingFailedException;
use Hryvinskyi\EmailTemplateEditor\Model\TestEmailSender;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Framework\Mail\TransportInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A test email is the email the preview shows, sent to one address from the store's own sender
 */
class TestEmailSenderTest extends TestCase
{
    private const STYLES = ['custom_css' => null, 'tailwind_css' => null, 'theme_css' => null];

    private const SAMPLE_DATA = ['provider_code' => 'mock', 'entity_id' => null, 'custom_variables' => null];

    /**
     * Arguments the email was rendered with
     *
     * @var array<int|string, mixed>
     */
    private array $rendered = [];

    /**
     * What rendering the email fails with, when it fails
     *
     * @var RenderingFailedException|null
     */
    private ?RenderingFailedException $renderingFailure = null;

    /**
     * Calls the message was built with, by step
     *
     * @var array<string, array<int|string, mixed>>
     */
    private array $built = [];

    /**
     * Whether the message was sent
     *
     * @var bool
     */
    private bool $sent = false;

    /**
     * Sent for All Store Views, the email goes out as the default store view, from its general contact
     *
     * It is rendered the way the editor previews it, from what the editor sent.
     *
     * @return void
     */
    public function testTheEmailIsMarkedAsATestAndSentFromTheStoresGeneralContact(): void
    {
        $this->sender()->send(
            'qa@example.com',
            'sales_email_order_template',
            0,
            '<p>x</p>',
            '',
            self::SAMPLE_DATA,
            self::STYLES
        );

        self::assertSame(
            ['sales_email_order_template', 0, '<p>x</p>', '', self::SAMPLE_DATA, self::STYLES],
            $this->rendered
        );
        self::assertTrue($this->sent);
        self::assertSame(
            [
                'setTemplateOptions' => [['area' => 'frontend', 'store' => 1]],
                'setTemplateVars' => [['body' => '<p>rendered</p>', 'subject' => '[TEST] Email Template Preview']],
                'setFromByScope' => [['email' => 'owner@example.com', 'name' => 'Owl Store'], 1],
                'addTo' => ['qa@example.com', ''],
            ],
            array_intersect_key(
                $this->built,
                array_flip(['setTemplateOptions', 'setTemplateVars', 'setFromByScope', 'addTo'])
            )
        );
    }

    /**
     * An email that could not be rendered is not sent, and the failure reaches the caller
     *
     * @return void
     */
    public function testAnEmailThatCouldNotBeRenderedIsNotSent(): void
    {
        $this->renderingFailure = new RenderingFailedException(
            __('This email could not be rendered. See the log for details.')
        );
        $sender = $this->sender();

        $this->expectExceptionObject($this->renderingFailure);

        try {
            $sender->send(
                'qa@example.com',
                'sales_email_order_template',
                1,
                '<p>x</p>',
                '',
                self::SAMPLE_DATA,
                self::STYLES
            );
        } finally {
            self::assertFalse($this->sent);
        }
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function refusals(): array
    {
        return [
            'an address that is not one' => ['qa@', '<p>x</p>', 'Please enter a valid email address.'],
            'nothing to send' => ['qa@example.com', '', 'Template content is required.'],
        ];
    }

    /**
     * What cannot be sent is refused before anything is rendered or sent
     *
     * @param string $recipient
     * @param string $content
     * @param string $told
     * @return void
     */
    #[DataProvider('refusals')]
    public function testWhatCannotBeSentIsRefused(string $recipient, string $content, string $told): void
    {
        $sender = $this->sender();

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage($told);

        try {
            $sender->send(
                $recipient,
                'sales_email_order_template',
                1,
                $content,
                '',
                self::SAMPLE_DATA,
                self::STYLES
            );
        } finally {
            self::assertFalse($this->sent);
        }
    }

    /**
     * The sender over doubles recording the render and the message built
     *
     * @return TestEmailSender
     */
    private function sender(): TestEmailSender
    {
        $renderer = $this->createMock(EditorContentRendererInterface::class);
        if ($this->renderingFailure !== null) {
            $renderer->method('render')->willThrowException($this->renderingFailure);
        } else {
            $renderer->method('render')->willReturnCallback(
                /** @return array{body: string, subject: string} */
                function (mixed ...$arguments): array {
                    $this->rendered = $arguments;

                    return ['body' => '<p>rendered</p>', 'subject' => ''];
                }
            );
        }

        $transport = $this->createMock(TransportInterface::class);
        $transport->method('sendMessage')->willReturnCallback(function (): void {
            $this->sent = true;
        });
        $transportBuilder = $this->createMock(TransportBuilder::class);
        $steps = ['setTemplateIdentifier', 'setTemplateOptions', 'setTemplateVars', 'setFromByScope', 'addTo'];
        foreach ($steps as $step) {
            $transportBuilder->method($step)->willReturnCallback(
                function (mixed ...$arguments) use ($step, $transportBuilder): TransportBuilder {
                    $this->built[$step] = $arguments;

                    return $transportBuilder;
                }
            );
        }
        $transportBuilder->method('getTransport')->willReturn($transport);

        $stores = $this->createMock(EmailStoreResolverInterface::class);
        $stores->method('resolve')->willReturnCallback(static fn (int $storeId): int => $storeId === 0 ? 1 : $storeId);

        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            fn (string $path, string $scope, int $storeId): ?string => $scope === ScopeInterface::SCOPE_STORE
                && $storeId === 1
                    ? [
                        'trans_email/ident_general/email' => 'owner@example.com',
                        'trans_email/ident_general/name' => 'Owl Store',
                    ][$path] ?? null
                    : null
        );

        return new TestEmailSender($renderer, $transportBuilder, $stores, $scopeConfig);
    }
}
