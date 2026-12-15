<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Api\EditorContentRendererInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\FailureWording;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template\Preview;
use Hryvinskyi\EmailTemplateEditor\Exception\RenderingFailedException;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Escaper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The preview renders what the editor sent, and the preview opened in a tab of its own is a page
 * nothing in a template can act from.
 */
class PreviewTest extends TestCase
{
    /**
     * Headers the raw result was given
     *
     * @var array<string, string>
     */
    private array $headers = [];

    /**
     * Request parameters
     *
     * @var array<string, mixed>
     */
    private array $params = ['raw' => '1', 'template_content' => '<p>x</p>', 'store_id' => '1'];

    /**
     * What rendering the email fails with, when it fails
     *
     * @var \Exception|null
     */
    private ?\Exception $renderingFailure = null;

    /**
     * Arguments the email was rendered with
     *
     * @var array<int|string, mixed>
     */
    private array $rendered = [];

    /**
     * The page the raw result was given
     *
     * @var string|null
     */
    private ?string $contents = null;

    /**
     * What the JSON result was given
     *
     * @var mixed
     */
    private mixed $answer = null;

    /**
     * The editor's content, sample data and stylesheets are rendered, and the email is the answer
     *
     * @return void
     */
    public function testTheContentTheEditorSentIsRendered(): void
    {
        $this->params = [
            'template_content' => '<p>{{var customer_name}}</p>',
            'template_identifier' => 'sales_email_order_template',
            'store_id' => '3',
            'provider_code' => 'order',
            'entity_id' => '000000012',
            'custom_variables' => '{"customer_name":"Ann"}',
            'custom_css' => 'p { margin: 0; }',
            'tailwind_css' => '.p-4 { padding: 1rem; }',
            'theme_css' => '@theme { --color-primary: #131ccf; }',
        ];

        $this->controller()->execute();

        self::assertSame(
            [
                'sales_email_order_template',
                3,
                '<p>{{var customer_name}}</p>',
                '',
                [
                    'provider_code' => 'order',
                    'entity_id' => '000000012',
                    'custom_variables' => '{"customer_name":"Ann"}',
                ],
                [
                    'custom_css' => 'p { margin: 0; }',
                    'tailwind_css' => '.p-4 { padding: 1rem; }',
                    'theme_css' => '@theme { --color-primary: #131ccf; }',
                ],
            ],
            $this->rendered
        );
        self::assertSame(['success' => true, 'html' => '<p>Ann</p>'], $this->answer);
    }

    /**
     * The rendered email is served sandboxed, with its type stated and not sniffed
     *
     * @return void
     */
    public function testTheTabPreviewIsSandboxed(): void
    {
        $this->controller()->execute();

        self::assertSame('sandbox', $this->headers['Content-Security-Policy'] ?? null);
        self::assertSame('nosniff', $this->headers['X-Content-Type-Options'] ?? null);
        self::assertSame('text/html; charset=UTF-8', $this->headers['Content-Type'] ?? null);
    }

    /**
     * So is the page saying there was nothing to render
     *
     * @return void
     */
    public function testTheEmptyContentPageIsSandboxedToo(): void
    {
        $this->params['template_content'] = '';

        $this->controller()->execute();

        self::assertSame('sandbox', $this->headers['Content-Security-Policy'] ?? null);
    }

    /**
     * @return array<string, array{0: \Exception, 1: string}>
     */
    public static function failures(): array
    {
        return [
            'a failure around the render, whose text is the server\'s' => [
                new \RuntimeException('SQLSTATE[42S02]: Base table or view not found'),
                'The preview could not be rendered. See the log for details.',
            ],
            'an email that could not be rendered' => [
                new RenderingFailedException(__('This email could not be rendered. See the log for details.')),
                'This email could not be rendered. See the log for details.',
            ],
        ];
    }

    /**
     * A failure is reported in a general sentence, on the page and in the editor, never as the email
     *
     * The template's own errors never arrive here: Magento's template filter writes them inside the
     * rendered email. What does is a failure around the render, and its text is not for the
     * administrator.
     *
     * @param \Exception $failure
     * @param string $told
     * @return void
     */
    #[DataProvider('failures')]
    public function testAFailureIsReportedInAGeneralSentence(\Exception $failure, string $told): void
    {
        $this->renderingFailure = $failure;

        $this->controller()->execute();
        self::assertSame(
            '<p style="color:#eb5202;padding:20px;">Error: ' . $told . '</p>',
            $this->contents,
            'the preview opened in a tab of its own'
        );

        $this->params['raw'] = '';
        $this->controller()->execute();
        self::assertSame(['success' => false, 'message' => $told], $this->answer, 'the preview inside the editor');
    }

    /**
     * Build the controller over doubles recording the raw result's headers
     *
     * @return Preview
     */
    private function controller(): Preview
    {
        $request = $this->createMock(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            fn (string $key, mixed $default = null): mixed => $this->params[$key] ?? $default
        );

        $context = $this->createMock(Context::class);
        $context->method('getRequest')->willReturn($request);

        $raw = $this->createMock(Raw::class);
        $raw->method('setHeader')->willReturnCallback(
            function (string $name, string $value) use ($raw): Raw {
                $this->headers[$name] = $value;

                return $raw;
            }
        );
        $raw->method('setContents')->willReturnCallback(
            function (string $contents) use ($raw): Raw {
                $this->contents = $contents;

                return $raw;
            }
        );

        $rawFactory = $this->createMock(RawFactory::class);
        $rawFactory->method('create')->willReturn($raw);

        $renderer = $this->createMock(EditorContentRendererInterface::class);
        if ($this->renderingFailure !== null) {
            $renderer->method('render')->willThrowException($this->renderingFailure);
        } else {
            $renderer->method('render')->willReturnCallback(
                /** @return array{body: string, subject: string} */
                function (mixed ...$arguments): array {
                    $this->rendered = $arguments;

                    return ['body' => '<p>Ann</p>', 'subject' => ''];
                }
            );
        }

        $json = $this->createMock(Json::class);
        $json->method('setData')->willReturnCallback(
            function (mixed $data) use ($json): Json {
                $this->answer = $data;

                return $json;
            }
        );
        $jsonFactory = $this->createMock(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($json);

        return new Preview(
            $context,
            $jsonFactory,
            $rawFactory,
            $renderer,
            new Escaper(),
            new FailureWording($this->createMock(LoggerInterface::class))
        );
    }
}
