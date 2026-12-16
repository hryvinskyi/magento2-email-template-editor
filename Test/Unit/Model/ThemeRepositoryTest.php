<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\ThemeSearchResultsInterfaceFactory;
use Hryvinskyi\EmailTemplateEditor\Model\ResourceModel\Theme as ThemeResource;
use Hryvinskyi\EmailTemplateEditor\Model\ResourceModel\Theme\CollectionFactory;
use Hryvinskyi\EmailTemplateEditor\Model\Theme;
use Hryvinskyi\EmailTemplateEditor\Model\ThemeFactory;
use Hryvinskyi\EmailTemplateEditor\Model\ThemeRepository;
use Magento\Framework\Api\SearchCriteria\CollectionProcessorInterface;
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Fixture\MocksGeneratedFactories;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ThemeRepositoryTest extends TestCase
{
    use MocksGeneratedFactories;

    /**
     * @var ThemeResource&MockObject
     */
    private ThemeResource&MockObject $resource;

    /**
     * @var LoggerInterface&MockObject
     */
    private LoggerInterface&MockObject $logger;

    /**
     * @var ThemeRepository
     */
    private ThemeRepository $repository;

    protected function setUp(): void
    {
        $this->resource = $this->createMock(ThemeResource::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        $this->repository = new ThemeRepository(
            $this->generatedFactory(ThemeFactory::class),
            $this->resource,
            $this->generatedFactory(CollectionFactory::class),
            $this->generatedFactory(ThemeSearchResultsInterfaceFactory::class),
            $this->createMock(CollectionProcessorInterface::class),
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
                'The theme could not be saved. See the log for details.',
            ],
            'delete' => [
                'delete',
                CouldNotDeleteException::class,
                'The theme could not be deleted. See the log for details.',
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
            'SQLSTATE[23000]: Integrity constraint violation: query was: UPDATE `hryvinskyi_email_template_theme`'
            . " SET `name` = 'secret value' WHERE theme_id = 17"
        );
        $this->resource->method($operation)->willThrowException($driverFailure);
        $entity = $this->createMock(Theme::class);
        $entity->method('getThemeId')->willReturn(17);

        $this->logger->expects(self::once())->method('error')->with(
            self::isType('string'),
            self::callback(
                static fn (array $context): bool => ($context['exception'] ?? null) === $driverFailure
                    && ($context['theme_id'] ?? null) === 17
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
