<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml;

use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\FailureWording;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Fixture\MocksGeneratedFactories;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\DB\Adapter\LockWaitException;
use Psr\Log\LoggerInterface;

/**
 * Runs an endpoint whose save or delete fails in the database, and reads its JSON answer
 *
 * The failure is the driver's own, as it reaches an endpoint from a lock or a transaction: a repository
 * logs its failures and words them without the driver's text, but the lock and the commit around a
 * write raise the driver's exception as it is, query and all.
 */
trait AnswersFailedWrites
{
    use MocksGeneratedFactories;

    /**
     * What the endpoint last handed to its JSON result
     *
     * @var mixed
     */
    private mixed $answer = null;

    /**
     * A context whose request carries the given parameters and uploaded files
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $files
     * @return Context
     */
    private function contextWith(array $params, array $files = []): Context
    {
        $request = $this->createMock(Http::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default
        );
        $request->method('getFiles')->willReturnCallback(
            static fn (?string $key = null): mixed => $key === null ? $files : ($files[$key] ?? null)
        );
        $context = $this->createMock(Context::class);
        $context->method('getRequest')->willReturn($request);

        return $context;
    }

    /**
     * A JSON factory whose result records the answer
     *
     * @return JsonFactory
     */
    private function answeringJson(): JsonFactory
    {
        $json = $this->createMock(Json::class);
        $json->method('setData')->willReturnCallback(
            function (mixed $data) use ($json): Json {
                $this->answer = $data;

                return $json;
            }
        );
        $factory = $this->createMock(JsonFactory::class);
        $factory->method('create')->willReturn($json);

        return $factory;
    }

    /**
     * @return FailureWording
     */
    private function wording(): FailureWording
    {
        return new FailureWording($this->createMock(LoggerInterface::class));
    }

    /**
     * A save the database refused, carrying its own text
     *
     * @return LockWaitException
     */
    private function failedSave(): LockWaitException
    {
        return new LockWaitException(
            'SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded; try restarting transaction, '
            . 'query was: UPDATE `hryvinskyi_email_template_override` SET `status` = ?'
        );
    }

    /**
     * A delete the database refused, carrying its own text
     *
     * @return LockWaitException
     */
    private function failedDelete(): LockWaitException
    {
        return new LockWaitException(
            'SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded; try restarting transaction, '
            . 'query was: DELETE FROM `hryvinskyi_email_template_override` WHERE (entity_id = ?)'
        );
    }
}
