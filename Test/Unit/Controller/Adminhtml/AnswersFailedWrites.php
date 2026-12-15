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
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Psr\Log\LoggerInterface;

/**
 * Runs an endpoint whose save or delete fails in the database, and reads its JSON answer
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
     * @return CouldNotSaveException
     */
    private function failedSave(): CouldNotSaveException
    {
        return new CouldNotSaveException(__('Could not save: SQLSTATE[HY000]: General error'));
    }

    /**
     * A delete the database refused, carrying its own text
     *
     * @return CouldNotDeleteException
     */
    private function failedDelete(): CouldNotDeleteException
    {
        return new CouldNotDeleteException(__('Could not delete: SQLSTATE[HY000]: General error'));
    }
}
