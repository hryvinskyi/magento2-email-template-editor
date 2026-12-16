<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model;

use Hryvinskyi\EmailTemplateEditor\Model\ResourceModel\TemplateVersion as TemplateVersionResource;
use Hryvinskyi\EmailTemplateEditor\Model\ResourceModel\TemplateVersion\CollectionFactory;
use Hryvinskyi\EmailTemplateEditor\Model\TemplateVersion;
use Hryvinskyi\EmailTemplateEditor\Model\TemplateVersionFactory;
use Hryvinskyi\EmailTemplateEditor\Model\TemplateVersionRepository;
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Fixture\MocksGeneratedFactories;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class TemplateVersionRepositoryTest extends TestCase
{
    use MocksGeneratedFactories;

    /**
     * @var TemplateVersionResource&MockObject
     */
    private TemplateVersionResource&MockObject $resource;

    /**
     * @var LoggerInterface&MockObject
     */
    private LoggerInterface&MockObject $logger;

    /**
     * @var TemplateVersionRepository
     */
    private TemplateVersionRepository $repository;

    protected function setUp(): void
    {
        $this->resource = $this->createMock(TemplateVersionResource::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        $this->repository = new TemplateVersionRepository(
            $this->generatedFactory(TemplateVersionFactory::class),
            $this->resource,
            $this->generatedFactory(CollectionFactory::class),
            $this->logger
        );
    }

    /**
     * @return array<string, array{0: string, 1: class-string<\Throwable>, 2: string}>
     */
    public static function storageOperationProvider(): array
    {
        return [
            'save' => [
                'save',
                CouldNotSaveException::class,
                'The email template version could not be saved. See the log for details.',
            ],
            'delete' => [
                'delete',
                CouldNotDeleteException::class,
                'The email template version could not be deleted. See the log for details.',
            ],
        ];
    }

    /**
     * A storage failure is written to the log with the original exception, and the message a person
     * reads names the failed operation without any text of that exception (the driver's text carries
     * the SQL, table names and values)
     *
     * @dataProvider storageOperationProvider
     * @param string $operation
     * @param class-string<\Throwable> $thrownClass
     * @param string $expectedMessage
     * @return void
     */
    public function testAStorageFailureIsLoggedAndItsDriverTextNeverReachesThePerson(
        string $operation,
        string $thrownClass,
        string $expectedMessage
    ): void {
        $driverFailure = new \RuntimeException(
            'SQLSTATE[23000]: Integrity constraint violation: query was: UPDATE `hryvinskyi_email_template_version`'
            . " SET `name` = 'secret value' WHERE version_id = 17"
        );
        $this->resource->method($operation)->willThrowException($driverFailure);
        $entity = $this->createMock(TemplateVersion::class);
        $entity->method('getVersionId')->willReturn(17);

        $this->logger->expects(self::once())->method('error')->with(
            self::isType('string'),
            self::callback(
                static fn (array $context): bool => ($context['exception'] ?? null) === $driverFailure
                    && ($context['version_id'] ?? null) === 17
            )
        );

        try {
            $this->repository->{$operation}($entity);
            self::fail('The storage failure was swallowed.');
        } catch (\Throwable $thrown) {
            self::assertInstanceOf($thrownClass, $thrown);
            self::assertSame($expectedMessage, $thrown->getMessage());
            self::assertSame($driverFailure, $thrown->getPrevious());
        }
    }
}
