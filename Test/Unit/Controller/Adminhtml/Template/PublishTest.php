<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Api\TemplatePublisherInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\FailureWording;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template\Publish;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\DB\Adapter\LockWaitException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Publishing a draft by its id answers success, the published row's id and a message
 */
class PublishTest extends TestCase
{
    public function testTheAnswerNamesThePublishedRow(): void
    {
        $publisher = $this->createMock(TemplatePublisherInterface::class);
        $publisher->method('publish')->with(15, 'ship')->willReturn(22);

        self::assertSame(
            ['success' => true, 'entity_id' => 22, 'message' => 'Template published successfully.'],
            $this->publish($publisher)
        );
    }

    /**
     * A publication that fails to store is reported without the database's text
     *
     * @return void
     */
    public function testAFailedPublicationIsReportedWithoutItsDatabaseText(): void
    {
        $publisher = $this->createMock(TemplatePublisherInterface::class);
        $publisher->method('publish')->willThrowException(
            new LockWaitException(
                'SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded; try restarting transaction'
            )
        );

        self::assertSame(
            ['success' => false, 'message' => 'The template could not be published. See the log for details.'],
            $this->publish($publisher)
        );
    }

    /**
     * Run the controller for draft 15 with the comment "ship" and return its answer
     *
     * @param TemplatePublisherInterface $publisher
     * @return mixed
     */
    private function publish(TemplatePublisherInterface $publisher): mixed
    {
        $payload = null;
        $params = ['entity_id' => '15', 'version_comment' => 'ship'];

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

        $wording = new FailureWording($this->createMock(LoggerInterface::class));

        (new Publish($context, $jsonFactory, $publisher, $wording))->execute();

        return $payload;
    }
}
