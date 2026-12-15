<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model\Template;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\LegacyTemplateRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateAreaResolverInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Editor\EditorPublicationResolverInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Schedule\PublicationWindowInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Template\DefaultTemplateReaderInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Template\EditorPayloadBuilder;
use Hryvinskyi\EmailTemplateEditor\Model\Template\EditorTemplateLoader;
use Hryvinskyi\EmailTemplateEditor\Model\Template\TemplateCatalogueInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

class EditorTemplateLoaderTest extends TemplateListTestCase
{
    /**
     * @var MockObject
     * @phpstan-var TemplateOverrideRepositoryInterface&MockObject
     */
    private MockObject $overrideRepository;
    /**
     * @var MockObject
     * @phpstan-var EditorPublicationResolverInterface&MockObject
     */
    private MockObject $editorPublication;
    /**
     * @var EditorTemplateLoader
     */
    private EditorTemplateLoader $loader;

    protected function setUp(): void
    {
        $this->overrideRepository = $this->createMock(TemplateOverrideRepositoryInterface::class);
        $this->editorPublication = $this->createMock(EditorPublicationResolverInterface::class);
        $catalogue = $this->createMock(TemplateCatalogueInterface::class);
        $catalogue->method('getLabel')->willReturnArgument(0);
        $catalogue->method('getModuleName')->willReturn('Magento_Sales');
        $defaultTemplate = $this->createMock(DefaultTemplateReaderInterface::class);
        $defaultTemplate->method('read')
            ->willReturn(['content' => '', 'subject' => '', 'styles' => '', 'variables' => '', 'type' => 2]);
        $areaResolver = $this->createMock(TemplateAreaResolverInterface::class);
        $areaResolver->method('resolve')->willReturn('frontend');

        $this->loader = new EditorTemplateLoader(
            new EditorPayloadBuilder($catalogue, $this->createMock(PublicationWindowInterface::class)),
            $defaultTemplate,
            $this->overrideRepository,
            $areaResolver,
            $this->createMock(LegacyTemplateRepositoryInterface::class),
            $this->editorPublication,
            $this->createMock(LoggerInterface::class)
        );
    }

    public function testIdentifierOnlyLoadPrefersTheLocalWorkingDraft(): void
    {
        $olderLocal = $this->override(3, 5, TemplateOverrideInterface::STATUS_DRAFT);
        $local = $this->override(4, 5, TemplateOverrideInterface::STATUS_DRAFT);
        $global = $this->override(12, 0, TemplateOverrideInterface::STATUS_DRAFT);
        $this->overrideRepository->method('getDrafts')->willReturnMap([
            [self::TEMPLATE_ID, 5, [$olderLocal, $local]],
            [self::TEMPLATE_ID, 0, [$global]],
        ]);
        $this->overrideRepository->method('getDraft')->willReturnMap([
            [self::TEMPLATE_ID, 5, $local],
            [self::TEMPLATE_ID, 0, $global],
        ]);

        self::assertSame(4, $this->loader->loadTemplate(self::TEMPLATE_ID, 5)['entity_id']);
    }

    public function testIdentifierOnlyLoadFallsBackToTheGlobalWorkingDraftWhenLocalDraftsAreInactive(): void
    {
        $inactive = $this->override(12, 5, TemplateOverrideInterface::STATUS_DRAFT);
        $global = $this->override(4, 0, TemplateOverrideInterface::STATUS_DRAFT);
        $this->overrideRepository->method('getDrafts')->willReturnMap([
            [self::TEMPLATE_ID, 5, [$inactive]],
            [self::TEMPLATE_ID, 0, [$global]],
        ]);
        $this->overrideRepository->method('getDraft')->willReturnMap([
            [self::TEMPLATE_ID, 5, null],
            [self::TEMPLATE_ID, 0, $global],
        ]);

        self::assertSame(4, $this->loader->loadTemplate(self::TEMPLATE_ID, 5)['entity_id']);
    }

    public function testAnInactiveDraftStaysInTheListWithoutBeingOfferedAsTheWorkingDraft(): void
    {
        $inactive = $this->override(12, 5, TemplateOverrideInterface::STATUS_DRAFT);
        $inactive->method('getIsActive')->willReturn(false);
        $published = $this->override(15, 5, TemplateOverrideInterface::STATUS_PUBLISHED);
        $published->method('getTemplateIdentifier')->willReturn(self::TEMPLATE_ID);
        $this->overrideRepository->method('getDrafts')->willReturnMap([[self::TEMPLATE_ID, 5, [$inactive]]]);
        $this->editorPublication->method('resolve')->willReturnMap([[self::TEMPLATE_ID, 5, $published]]);

        $template = $this->loader->loadTemplate(self::TEMPLATE_ID, 5);

        self::assertSame(15, $template['entity_id']);
        self::assertIsArray($template['drafts']);
        self::assertSame([12], array_column($template['drafts'], 'entity_id'));
        self::assertFalse($template['has_draft']);
    }

    /**
     * A draft opened by its id is the draft on screen even when it is not the working draft
     *
     * The editor offers Close draft and Discard for the row it shows, and reads that row from the
     * answer's status and id. Whether a working draft exists is a separate question the answer
     * still answers no to.
     *
     * @return void
     */
    public function testAnInactiveDraftOpenedByItsIdIsAnsweredAsTheDraftOnScreen(): void
    {
        $inactive = $this->own(12, 5, TemplateOverrideInterface::STATUS_DRAFT);
        $inactive->method('getIsActive')->willReturn(false);
        $this->overrideRepository->method('getById')->with(12)->willReturn($inactive);
        $this->overrideRepository->method('getDrafts')->willReturnMap([[self::TEMPLATE_ID, 5, [$inactive]]]);

        $template = $this->loader->loadTemplate(self::TEMPLATE_ID, 5, 12);

        self::assertSame(
            [12, TemplateOverrideInterface::STATUS_DRAFT, false],
            [$template['entity_id'], $template['status'], $template['has_draft']]
        );
    }

    /**
     * The publication answered with a template is the one the editor's rule picks for the store
     *
     * It drives the switch in the toolbar and the notice over a draft, so a switched-off
     * publication is answered too: the administrator switches it back on from there.
     *
     * @return void
     */
    public function testThePublicationAnsweredIsTheOneTheEditorsRulePicks(): void
    {
        $switchedOff = $this->override(7, 0, TemplateOverrideInterface::STATUS_PUBLISHED);
        $switchedOff->method('getIsActive')->willReturn(false);
        $this->editorPublication->method('resolve')->with(self::TEMPLATE_ID, 5)->willReturn($switchedOff);

        $template = $this->loader->loadTemplate(self::TEMPLATE_ID, 5);

        self::assertIsArray($template['published']);
        self::assertSame([true, 7, false], [
            $template['has_published'],
            $template['published']['entity_id'],
            $template['published']['is_active'],
        ]);
    }

    /**
     * A row opened by its id that belongs to another template is refused, as a missing row is
     *
     * The editor then opens the working draft, as it does when the id names no row at all.
     *
     * @return void
     */
    public function testARowOfAnotherTemplateOpenedByItsIdIsRefusedLikeAMissingOne(): void
    {
        $themed = $this->own(40, 5, TemplateOverrideInterface::STATUS_DRAFT, self::TEMPLATE_ID . '/Magento/blank');
        $draft = $this->own(4, 5, TemplateOverrideInterface::STATUS_DRAFT);
        $this->overrideRepository->method('getById')->with(40)->willReturn($themed);
        $this->overrideRepository->method('getDraft')->willReturnMap([[self::TEMPLATE_ID, 5, $draft]]);

        self::assertSame(4, $this->loader->loadTemplate(self::TEMPLATE_ID, 5, 40)['entity_id']);
    }

    /**
     * A published row on screen is the publication the switch acts on
     *
     * @param int|null $opened Id the editor opened, if it opened one
     * @param array<int, bool> $rows Published rows of the template by id, each switched on or off
     * @param int|null $answered Id the editor's rule answers as the publication
     * @param int|null $shown Id expected on screen and as the publication
     * @return void
     */
    #[DataProvider('publishedOnScreen')]
    public function testThePublishedRowOnScreenIsTheOneTheSwitchActsOn(
        ?int $opened,
        array $rows,
        ?int $answered,
        ?int $shown
    ): void {
        $published = [];
        foreach ($rows as $entityId => $active) {
            $published[$entityId] = $this->own($entityId, 0, TemplateOverrideInterface::STATUS_PUBLISHED);
            $published[$entityId]->method('getIsActive')->willReturn($active);
        }

        $this->overrideRepository->method('getById')->willReturnCallback(
            static fn (int $id): TemplateOverrideInterface => $published[$id]
        );
        $this->editorPublication->method('resolve')->willReturn($answered === null ? null : $published[$answered]);

        $template = $this->loader->loadTemplate(self::TEMPLATE_ID, 5, $opened);
        $switch = $template['published'];

        self::assertSame(
            [$shown, $shown],
            [$template['entity_id'], is_array($switch) ? $switch['entity_id'] : null]
        );
    }

    /**
     * @return array<string, array{0: int|null, 1: array<int, bool>, 2: int|null, 3: int|null}>
     */
    public static function publishedOnScreen(): array
    {
        return [
            'the live row' => [null, [7 => true], 7, 7],
            'no publication' => [null, [], null, null],
            'an older publication opened by its id' => [12, [7 => true, 12 => true], 7, 12],
        ];
    }

    /**
     * An override row of the given template, the opened one unless another is named
     *
     * @param int $entityId
     * @param int $storeId
     * @param string $status
     * @param string $identifier
     * @return TemplateOverrideInterface&MockObject
     */
    private function own(
        int $entityId,
        int $storeId,
        string $status,
        string $identifier = self::TEMPLATE_ID
    ): TemplateOverrideInterface&MockObject {
        $row = $this->override($entityId, $storeId, $status);
        $row->method('getTemplateIdentifier')->willReturn($identifier);

        return $row;
    }
}
