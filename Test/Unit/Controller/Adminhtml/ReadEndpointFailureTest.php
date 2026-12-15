<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml;

use Hryvinskyi\EmailTemplateEditor\Api\SampleDataProviderPoolInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateLoaderInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateProviderMappingInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateRendererInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateVersionRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\ThemeRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\VariableChooserProviderInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\SampleData\GetVariables;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\SampleData\LoadList as SampleDataLoadList;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\SampleData\SearchEntities;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template\LoadDrafts;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template\LoadList as TemplateLoadList;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Theme\Export;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Theme\Load as ThemeLoad;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Theme\LoadList as ThemeLoadList;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Variable\LoadGroups;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Version\Diff;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Version\LoadList as VersionLoadList;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Version\Preview as VersionPreview;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An endpoint that only reads answers an unexpected failure without the failure's own text
 *
 * That text can carry table names, SQL and file paths, none of which is for an administrator; the
 * failure goes to the log and the answer names what did not happen. Each row is one endpoint, so a
 * row turns red when that endpoint answers with the failure's text again.
 */
class ReadEndpointFailureTest extends TestCase
{
    use AnswersFailedWrites;

    /**
     * What an unexpected failure says about the system underneath
     */
    private const FAILURE_TEXT = 'SQLSTATE[42S02]: Base table or view not found: hryvinskyi_email_template_version';

    /**
     * @return array<string, array{0: \Closure(self): ActionInterface, 1: string}>
     */
    public static function endpoints(): array
    {
        return [
            'the template list' => [
                static fn (self $test): ActionInterface => new TemplateLoadList(
                    $test->contextWith([]),
                    $test->answeringJson(),
                    $test->failing(TemplateLoaderInterface::class, 'loadTemplateList'),
                    $test->wording()
                ),
                'The email templates could not be loaded. See the log for details.',
            ],
            'the drafts of a template' => [
                static fn (self $test): ActionInterface => new LoadDrafts(
                    $test->contextWith(['template_identifier' => 'sales_email_order_template']),
                    $test->answeringJson(),
                    $test->failing(TemplateOverrideRepositoryInterface::class, 'getDrafts'),
                    $test->wording()
                ),
                'The drafts could not be loaded. See the log for details.',
            ],
            'a theme' => [
                static fn (self $test): ActionInterface => new ThemeLoad(
                    $test->contextWith(['theme_id' => '4']),
                    $test->answeringJson(),
                    $test->failing(ThemeRepositoryInterface::class, 'getById'),
                    $test->wording()
                ),
                'The theme could not be loaded. See the log for details.',
            ],
            'the theme list' => [
                static fn (self $test): ActionInterface => new ThemeLoadList(
                    $test->contextWith([]),
                    $test->answeringJson(),
                    $test->failing(ThemeRepositoryInterface::class, 'getList'),
                    $test->searchCriteriaBuilder(),
                    $test->wording()
                ),
                'The themes could not be loaded. See the log for details.',
            ],
            'the version history' => [
                static fn (self $test): ActionInterface => new VersionLoadList(
                    $test->contextWith(['template_identifier' => 'sales_email_order_template']),
                    $test->answeringJson(),
                    $test->failing(TemplateVersionRepositoryInterface::class, 'getVersionList'),
                    $test->wording()
                ),
                'The version history could not be loaded. See the log for details.',
            ],
            'the comparison of two versions' => [
                static fn (self $test): ActionInterface => new Diff(
                    $test->contextWith(['version_id_a' => '3', 'version_id_b' => '4']),
                    $test->answeringJson(),
                    $test->failing(TemplateVersionRepositoryInterface::class, 'getById'),
                    $test->wording()
                ),
                'The versions could not be compared. See the log for details.',
            ],
            'the preview of a version' => [
                static fn (self $test): ActionInterface => new VersionPreview(
                    $test->contextWith(['version_id' => '3']),
                    $test->answeringJson(),
                    $test->createMock(TemplateRendererInterface::class),
                    $test->failing(TemplateVersionRepositoryInterface::class, 'getById'),
                    $test->createMock(ThemeRepositoryInterface::class),
                    $test->wording()
                ),
                'The version preview could not be rendered. See the log for details.',
            ],
            'the sample variables' => [
                static fn (self $test): ActionInterface => new GetVariables(
                    $test->contextWith([]),
                    $test->answeringJson(),
                    $test->failing(SampleDataProviderPoolInterface::class, 'getProvider'),
                    $test->wording()
                ),
                'The sample data could not be loaded. See the log for details.',
            ],
            'the sample data sources' => [
                static fn (self $test): ActionInterface => new SampleDataLoadList(
                    $test->contextWith([]),
                    $test->answeringJson(),
                    $test->failing(SampleDataProviderPoolInterface::class, 'getAllProviders'),
                    $test->createMock(TemplateProviderMappingInterface::class),
                    $test->wording()
                ),
                'The sample data sources could not be loaded. See the log for details.',
            ],
            'the search for sample records' => [
                static fn (self $test): ActionInterface => new SearchEntities(
                    $test->contextWith(['provider_code' => 'specific_order', 'query' => '1000']),
                    $test->answeringJson(),
                    $test->failing(SampleDataProviderPoolInterface::class, 'getProvider'),
                    $test->wording()
                ),
                'The sample records could not be searched. See the log for details.',
            ],
            'the variable groups' => [
                static fn (self $test): ActionInterface => new LoadGroups(
                    $test->contextWith([]),
                    $test->answeringJson(),
                    $test->failing(VariableChooserProviderInterface::class, 'getVariableGroups'),
                    $test->wording()
                ),
                'The variables could not be loaded. See the log for details.',
            ],
        ];
    }

    /**
     * @param \Closure(self): ActionInterface $endpoint
     * @param string $told
     * @return void
     */
    #[DataProvider('endpoints')]
    public function testAnUnexpectedFailureIsAnsweredWithWhatDidNotHappen(\Closure $endpoint, string $told): void
    {
        $endpoint($this)->execute();

        self::assertIsArray($this->answer);
        self::assertSame([false, $told], [$this->answer['success'] ?? null, $this->answer['message'] ?? null]);
    }

    /**
     * The export answers with the page's text, not JSON, and says the same kind of thing there
     *
     * @return void
     */
    public function testAFailedThemeExportSaysSoWithoutTheFailuresText(): void
    {
        $contents = null;
        $raw = $this->createMock(Raw::class);
        $raw->method('setHttpResponseCode')->willReturnSelf();
        $raw->method('setContents')->willReturnCallback(
            static function (string $text) use (&$contents, $raw): Raw {
                $contents = $text;

                return $raw;
            }
        );
        $rawFactory = $this->createMock(RawFactory::class);
        $rawFactory->method('create')->willReturn($raw);

        (new Export(
            $this->contextWith(['theme_id' => '4']),
            $rawFactory,
            $this->failing(ThemeRepositoryInterface::class, 'getById'),
            $this->wording()
        ))->execute();

        self::assertSame('The theme could not be exported. See the log for details.', $contents);
    }

    /**
     * A search criteria builder that builds criteria
     *
     * @return SearchCriteriaBuilder
     */
    private function searchCriteriaBuilder(): SearchCriteriaBuilder
    {
        $builder = $this->createMock(SearchCriteriaBuilder::class);
        $builder->method('create')->willReturn($this->createMock(SearchCriteriaInterface::class));

        return $builder;
    }

    /**
     * A double of the given type whose given method fails the way a broken database does
     *
     * @template T of object
     * @param class-string<T> $type
     * @param string $method
     * @return T
     */
    private function failing(string $type, string $method): object
    {
        $double = $this->createMock($type);
        $double->method($method)->willThrowException(new \RuntimeException(self::FAILURE_TEXT));

        return $double;
    }
}
