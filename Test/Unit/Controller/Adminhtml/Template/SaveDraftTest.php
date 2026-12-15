<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Api\TemplateDraftSaverInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateEditPublisherInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\FailureWording;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template\SaveDraft;
use Hryvinskyi\EmailTemplateEditor\Model\Schedule\PublicationWindowInterface;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\CouldNotSaveException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The save request is passed on as it was sent: what it leaves out stays out.
 */
class SaveDraftTest extends TestCase
{
    /**
     * Request parameters
     *
     * @var array<string, mixed>
     */
    private array $params = [
        'template_identifier' => 'design_email_footer_template',
        'store_id' => '4',
        'template_content' => '<p>x</p>',
    ];

    /**
     * Arguments the saver was called with
     *
     * @var array<int|string, mixed>
     */
    private array $saved = [];

    /**
     * Arguments the edit publisher was called with
     *
     * @var array<int|string, mixed>
     */
    private array $published = [];

    /**
     * What the saver and the edit publisher fail with, when they fail
     *
     * @var \Exception|null
     */
    private ?\Exception $failure = null;

    /**
     * Answer sent back to the editor
     *
     * @var mixed
     */
    private mixed $payload = null;

    /**
     * Only the fields the request carries reach the saver; an empty one is passed on as empty
     *
     * @return void
     */
    public function testOnlyTheFieldsTheRequestCarriesArePassedOn(): void
    {
        $this->params += ['custom_css' => '', 'provider_code' => 'mock', 'entity_id' => '7'];

        $this->execute();

        self::assertSame(['custom_css' => '', 'sample_provider_code' => 'mock'], $this->saved[3]);
        self::assertSame(7, $this->saved[4]);
        self::assertFalse($this->saved[6], 'A save is not a publish unless it says so.');
    }

    /**
     * An edit sent to publish is stored and published by one call, with its version comment
     *
     * The editor is told which row went live, whether the edit was moved to a draft first, and
     * whether the published row is switched on, so it can show the switch for what is now live.
     *
     * @return void
     */
    public function testAnEditSentToPublishIsPublishedWithItsCommentAndTheLiveStateReported(): void
    {
        $this->params += ['publish_now' => '1', 'version_comment' => 'Spring copy', 'entity_id' => '7'];

        $this->execute();

        self::assertSame([], $this->saved, 'A publication does not also go through a plain draft save.');
        self::assertSame('<p>x</p>', $this->published[2]);
        self::assertSame(7, $this->published[4]);
        self::assertSame('Spring copy', $this->published[6]);
        self::assertIsArray($this->payload);
        self::assertSame(
            ['success' => true, 'entity_id' => 12, 'forked' => false, 'published' => true, 'is_active' => true],
            array_slice($this->payload, 0, 5)
        );
    }

    /**
     * A publication is answered with the verdict for its dates and the time of the store view's clock
     *
     * The editor always sends both dates; an empty one is no date.
     *
     * @return void
     */
    public function testAPublicationIsAnsweredWithTheWindowVerdictOfItsDates(): void
    {
        $this->params += ['publish_now' => '1', 'active_from' => '2026-05-01 00:00:00', 'active_to' => ''];

        $this->execute();

        self::assertIsArray($this->payload);
        self::assertSame(
            [PublicationWindowInterface::OPEN, '2026-06-02 01:30:00'],
            [$this->payload['window'] ?? null, $this->payload['window_now'] ?? null]
        );
    }

    /**
     * A save that says intent=publish without publish_now only stores the edit
     *
     * The client that sends it publishes the row by id in a second request. Publishing here as
     * well would record every one of its publications twice.
     *
     * @return void
     */
    public function testAnEditMarkedForPublishingWithoutPublishNowIsOnlyStored(): void
    {
        $this->params += ['intent' => 'publish', 'version_comment' => 'Spring copy', 'entity_id' => '7'];

        $this->execute();

        self::assertSame([], $this->published, 'The page publishes the row itself.');
        self::assertTrue($this->saved[6], 'The edit may still be written onto the published row.');
        self::assertIsArray($this->payload);
        self::assertSame(['success' => true, 'entity_id' => 9, 'forked' => true], array_slice($this->payload, 0, 3));
    }

    /**
     * A failed save is reported with the wording of what was asked for, not the failure's text
     *
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function failedRequests(): array
    {
        return [
            'a publication' => [
                ['publish_now' => '1'],
                'The template could not be published. See the log for details.',
            ],
            'a draft save' => [[], 'The draft could not be saved. See the log for details.'],
        ];
    }

    /**
     * @param array<string, string> $params
     * @param string $told
     * @return void
     */
    #[DataProvider('failedRequests')]
    public function testAFailedSaveIsReportedWithoutItsDatabaseText(array $params, string $told): void
    {
        $this->params += $params;
        $this->failure = new CouldNotSaveException(__('Could not save template override: SQLSTATE[HY000]'));

        $this->execute();

        self::assertSame(['success' => false, 'message' => $told], $this->payload);
    }

    /**
     * Run the controller over a saver that records its arguments
     *
     * @return void
     */
    private function execute(): void
    {
        $request = $this->createMock(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            fn (string $key, mixed $default = null): mixed => $this->params[$key] ?? $default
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

        $saver = $this->createMock(TemplateDraftSaverInterface::class);
        $saver->method('save')->willReturnCallback(
            function (mixed ...$arguments): array {
                $this->saved = $arguments;

                if ($this->failure !== null) {
                    throw $this->failure;
                }

                return ['entity_id' => 9, 'forked' => true];
            }
        );

        $editPublisher = $this->createMock(TemplateEditPublisherInterface::class);
        $editPublisher->method('publishEdit')->willReturnCallback(
            function (mixed ...$arguments): array {
                $this->published = $arguments;

                if ($this->failure !== null) {
                    throw $this->failure;
                }

                return ['entity_id' => 12, 'forked' => false, 'is_active' => true];
            }
        );

        // Nobody is signed in: the session's user is served by its magic accessor.
        $session = $this->getMockBuilder(Session::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['__call'])
            ->getMock();
        $session->method('__call')->willReturn(null);

        $wording = new FailureWording($this->createMock(LoggerInterface::class));

        $window = $this->createMock(PublicationWindowInterface::class);
        $window->method('judge')->willReturnCallback(
            static fn (?string $from, ?string $to, int $storeId): ?string =>
                $from === '2026-05-01 00:00:00' && $to === null && $storeId === 4
                    ? PublicationWindowInterface::OPEN
                    : null
        );
        $window->method('now')->willReturnMap([[4, '2026-06-02 01:30:00']]);

        (new SaveDraft($context, $jsonFactory, $saver, $editPublisher, $session, $wording, $window))->execute();
    }
}
