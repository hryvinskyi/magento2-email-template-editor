<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Api\TemplateLoaderInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\FailureWording;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template\Load;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A template that cannot be loaded is reported without the failure's own text
 */
class LoadTest extends TestCase
{
    public function testAFailedLoadIsReportedWithoutItsDatabaseText(): void
    {
        $payload = null;
        $params = ['template_identifier' => 'sales_email_order_template', 'store_id' => '1'];

        $request = $this->createMock(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default
        );
        $context = $this->createMock(Context::class);
        $context->method('getRequest')->willReturn($request);
        $json = $this->createMock(Json::class);
        $json->method('setData')->willReturnCallback(
            static function (mixed $data) use ($json, &$payload): Json {
                $payload = $data;

                return $json;
            }
        );
        $jsonFactory = $this->createMock(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($json);
        $loader = $this->createMock(TemplateLoaderInterface::class);
        $loader->method('loadTemplate')->willThrowException(new \RuntimeException('SQLSTATE[HY000] gone away'));
        $wording = new FailureWording($this->createMock(LoggerInterface::class));

        (new Load($context, $jsonFactory, $loader, $wording))->execute();

        self::assertSame(
            ['success' => false, 'message' => 'The template could not be loaded. See the log for details.'],
            $payload
        );
    }
}
