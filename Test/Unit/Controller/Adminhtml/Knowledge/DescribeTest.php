<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Knowledge;

use Hryvinskyi\EmailTemplateEditor\Api\Knowledge\ReferenceBatchDescriberInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\FailureWording;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Knowledge\Describe;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\AnswersFailedWrites;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The endpoint that describes a document's directives: what it reads, and how a failure is told
 */
class DescribeTest extends TestCase
{
    use AnswersFailedWrites;

    private const BATCH = [
        'truncated' => false,
        'entries' => [],
        'modifiers' => [],
    ];

    /**
     * The references, template and store view asked about are described, and the answer is the batch
     *
     * @return void
     */
    public function testTheBatchAskedForIsDescribedAndAnswered(): void
    {
        $describer = $this->createMock(ReferenceBatchDescriberInterface::class);
        $describer->expects(self::once())->method('describe')
            ->with(['var:order.increment_id'], 'order_new', 3)
            ->willReturn(self::BATCH);

        $this->describe($describer, ['references' => ['var:order.increment_id']]);

        self::assertSame(['success' => true] + self::BATCH, $this->answer);
    }

    /**
     * Anything in the list that is not a string is not a reference and is not passed on as one
     *
     * @return void
     */
    public function testAReferenceListThatIsNotAListOfStringsIsIgnoredRatherThanCoerced(): void
    {
        $describer = $this->createMock(ReferenceBatchDescriberInterface::class);
        $describer->expects(self::once())->method('describe')
            ->with(['var:order.increment_id'], 'order_new', 3)
            ->willReturn(self::BATCH);

        $this->describe($describer, ['references' => ['var:order.increment_id', ['nested'], 17]]);
    }

    /**
     * @return void
     */
    public function testAnUnexpectedFailureIsLoggedAndAnsweredWithoutRepeatingWhatItSaid(): void
    {
        $failure = new RuntimeException('Table hryvinskyi_email_template_override does not exist.');
        $describer = $this->createMock(ReferenceBatchDescriberInterface::class);
        $describer->method('describe')->willThrowException($failure);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('error')
            ->with(self::stringContains('Table hryvinskyi_email_template_override'), ['exception' => $failure]);

        $this->describe($describer, ['references' => ['var:order.increment_id']], $logger);

        self::assertSame(
            ['success' => false, 'message' => 'The directives in this template could not be described.'],
            $this->answer
        );
    }

    /**
     * @return void
     */
    public function testARefusalThatWordsItselfIsPassedOnUnchangedAndNotLogged(): void
    {
        $describer = $this->createMock(ReferenceBatchDescriberInterface::class);
        $describer->method('describe')->willThrowException(
            new LocalizedException(new Phrase('This store view no longer exists.'))
        );
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('error');

        $this->describe($describer, ['references' => ['var:order.increment_id']], $logger);

        self::assertSame(['success' => false, 'message' => 'This store view no longer exists.'], $this->answer);
    }

    /**
     * Run the endpoint for template order_new in store view 3
     *
     * @param ReferenceBatchDescriberInterface $describer
     * @param array<string, mixed> $params
     * @param LoggerInterface|null $logger
     * @return void
     */
    private function describe(
        ReferenceBatchDescriberInterface $describer,
        array $params,
        ?LoggerInterface $logger = null
    ): void {
        (new Describe(
            $this->contextWith($params + ['template_id' => 'order_new', 'store_id' => '3']),
            $this->answeringJson(),
            $describer,
            new FailureWording($logger ?? $this->createMock(LoggerInterface::class))
        ))->execute();
    }
}
