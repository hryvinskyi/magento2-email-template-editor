<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\FailureWording;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template\ToggleActive;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\CouldNotSaveException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Switching an override on or off puts it in the state the administrator asked for
 *
 * The switch the editor shows can be out of date with the row it acts on - a publication replaces
 * the row behind it - so the request names the state it wants. Turning the stored state around
 * instead would switch a row off when the administrator asked for it to be on.
 */
class ToggleActiveTest extends TestCase
{
    /**
     * Answer sent back to the editor
     *
     * @var mixed
     */
    private mixed $payload = null;

    /**
     * What saving the override fails with, when it fails
     *
     * @var \Exception|null
     */
    private ?\Exception $failure = null;

    /**
     * States the override was saved with
     *
     * @var bool[]
     */
    private array $saved = [];

    /**
     * @return array<string, array{0: bool, 1: string}>
     */
    public static function requestedStates(): array
    {
        return [
            'an override already off is asked to be off' => [false, '0'],
            'an override already on is asked to be on' => [true, '1'],
        ];
    }

    #[DataProvider('requestedStates')]
    public function testTheOverrideEndsInTheRequestedStateWhateverItWasBefore(bool $stored, string $requested): void
    {
        $this->execute(['entity_id' => '22', 'is_active' => $requested], $stored);

        self::assertSame([$requested === '1'], $this->saved);
        self::assertIsArray($this->payload);
        self::assertSame(['success' => true, 'is_active' => $requested === '1'], array_slice($this->payload, 0, 2));
    }

    /**
     * A request that names no state turns the stored one around
     *
     * The client that sends it shows no refusal from its switch, so refusing it would leave the
     * switch dead without a word.
     *
     * @return void
     */
    public function testARequestThatDoesNotNameTheStateTurnsTheStoredOneAround(): void
    {
        $this->execute(['entity_id' => '22'], true);

        self::assertSame([false], $this->saved);
    }

    public function testARequestNamingAStateThatIsNeitherOnNorOffChangesNothing(): void
    {
        $this->execute(['entity_id' => '22', 'is_active' => 'yes'], true);

        self::assertSame([], $this->saved);
        self::assertIsArray($this->payload);
        self::assertFalse($this->payload['success']);
    }

    public function testAFailedSaveIsReportedWithoutItsDatabaseText(): void
    {
        $this->failure = new CouldNotSaveException(__('Could not save template override: SQLSTATE[HY000]'));

        $this->execute(['entity_id' => '22', 'is_active' => '1'], false);

        self::assertSame([
            'success' => false,
            'message' => 'The override could not be switched on or off. See the log for details.',
        ], $this->payload);
    }

    /**
     * Run the controller over one stored override
     *
     * @param array<string, string> $params
     * @param bool $stored
     * @return void
     */
    private function execute(array $params, bool $stored): void
    {
        $request = $this->createMock(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default
        );

        $context = $this->createMock(Context::class);
        $context->method('getRequest')->willReturn($request);

        $json = $this->createMock(Json::class);
        $json->method('setData')->willReturnCallback(
            function (mixed $data) use ($json): Json {
                $this->payload = $data;

                return $json;
            }
        );
        $jsonFactory = $this->createMock(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($json);

        $state = $stored;
        $override = $this->createMock(TemplateOverrideInterface::class);
        $override->method('getIsActive')->willReturnCallback(static function () use (&$state): bool {
            return $state;
        });
        $override->method('setIsActive')->willReturnCallback(
            static function (bool $active) use (&$state, $override): TemplateOverrideInterface {
                $state = $active;

                return $override;
            }
        );

        $repository = $this->createMock(TemplateOverrideRepositoryInterface::class);
        $repository->method('getById')->with(22)->willReturn($override);
        $repository->method('save')->willReturnCallback(
            function (TemplateOverrideInterface $saved) use (&$state): TemplateOverrideInterface {
                if ($this->failure !== null) {
                    throw $this->failure;
                }

                $this->saved[] = $state;

                return $saved;
            }
        );

        $wording = new FailureWording($this->createMock(LoggerInterface::class));

        (new ToggleActive($context, $jsonFactory, $repository, $wording))->execute();
    }
}
