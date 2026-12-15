<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterfaceFactory;
use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateVersionInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateVersionRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Model\VersionRestorer;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Fixture\MocksGeneratedFactories;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\TestCase;

/**
 * A version is restored into the template's working draft, never straight into what is sent
 */
class VersionRestorerTest extends TestCase
{
    use MocksGeneratedFactories;

    private const AUTHOR = ['id' => 5, 'name' => 'Olena Admin'];

    private const NOW = '2026-12-15 10:00:00';

    /**
     * The values the draft was given, by setter
     *
     * @var array<string, mixed>
     */
    private array $given = [];

    /**
     * Whether the repository stored the draft
     *
     * @var bool
     */
    private bool $stored = false;

    /**
     * Without a working draft the version becomes a new one, made and last edited by the author
     *
     * @return void
     */
    public function testWithoutAWorkingDraftTheVersionBecomesANewDraft(): void
    {
        $draft = $this->draft(null);

        $restored = $this->restorer($this->version('sales_email_order_template'), null, $draft)
            ->restore(12, self::AUTHOR);

        self::assertSame(
            [
                'setTemplateIdentifier' => 'sales_email_order_template',
                'setStoreId' => 2,
                'setStatus' => TemplateOverrideInterface::STATUS_DRAFT,
                'setTemplateContent' => '<p>v3</p>',
                'setTemplateSubject' => 'Your order',
                'setCustomCss' => 'p{}',
                'setTailwindCss' => '.x{}',
                'setThemeId' => 4,
                'setCreatedByUserId' => 5,
                'setCreatedByUsername' => 'Olena Admin',
                'setLastEditedByUserId' => 5,
                'setLastEditedByUsername' => 'Olena Admin',
                'setLastEditedAt' => self::NOW,
            ],
            $this->given
        );
        self::assertSame(
            ['entity_id' => 41, 'version_number' => 3, 'content' => '<p>v3</p>', 'subject' => 'Your order'],
            $restored
        );
    }

    /**
     * A working draft takes the version's content, and keeps who made it
     *
     * @return void
     */
    public function testAWorkingDraftTakesTheVersionAndKeepsWhoMadeIt(): void
    {
        $draft = $this->draft(30);

        $this->restorer($this->version('sales_email_order_template'), $draft, null)->restore(12, self::AUTHOR);

        self::assertTrue($this->stored);
        self::assertSame(
            [
                'setTemplateContent' => '<p>v3</p>',
                'setTemplateSubject' => 'Your order',
                'setCustomCss' => 'p{}',
                'setTailwindCss' => '.x{}',
                'setThemeId' => 4,
                'setLastEditedByUserId' => 5,
                'setLastEditedByUsername' => 'Olena Admin',
                'setLastEditedAt' => self::NOW,
            ],
            $this->given
        );
    }

    /**
     * A version that names no template is refused, and no draft is made from it
     *
     * @return void
     */
    public function testAVersionThatNamesNoTemplateIsRefusedAndNothingIsCreated(): void
    {
        $restorer = $this->restorer($this->version(null), null, null);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('This version names no email template, so it cannot be restored.');

        try {
            $restorer->restore(12, self::AUTHOR);
        } finally {
            self::assertFalse($this->stored);
        }
    }

    /**
     * The restorer over one version, the working draft found for it and the draft it would make
     *
     * @param TemplateVersionInterface $version
     * @param TemplateOverrideInterface|null $workingDraft
     * @param TemplateOverrideInterface|null $newDraft Null when a draft must not be made
     * @return VersionRestorer
     */
    private function restorer(
        TemplateVersionInterface $version,
        ?TemplateOverrideInterface $workingDraft,
        ?TemplateOverrideInterface $newDraft
    ): VersionRestorer {
        $versions = $this->createMock(TemplateVersionRepositoryInterface::class);
        $versions->method('getById')->with(12)->willReturn($version);

        $overrides = $this->createMock(TemplateOverrideRepositoryInterface::class);
        $overrides->method('getDraft')->with('sales_email_order_template', 2)->willReturn($workingDraft);
        $overrides->method('save')->willReturnCallback(
            function (TemplateOverrideInterface $draft): TemplateOverrideInterface {
                $this->stored = true;

                return $draft;
            }
        );

        $factory = $this->generatedFactory(TemplateOverrideInterfaceFactory::class);
        $factory->expects($newDraft === null ? self::never() : self::once())->method('create')
            ->willReturn($newDraft ?? $this->createMock(TemplateOverrideInterface::class));

        $dateTime = $this->createMock(DateTime::class);
        $dateTime->method('gmtDate')->willReturn(self::NOW);

        return new VersionRestorer($versions, $overrides, $factory, $dateTime);
    }

    /**
     * Version 3 of a template in store view 2
     *
     * @param string|null $identifier
     * @return TemplateVersionInterface
     */
    private function version(?string $identifier): TemplateVersionInterface
    {
        $version = $this->createMock(TemplateVersionInterface::class);
        $version->method('getTemplateIdentifier')->willReturn($identifier);
        $version->method('getStoreId')->willReturn(2);
        $version->method('getVersionNumber')->willReturn(3);
        $version->method('getTemplateContent')->willReturn('<p>v3</p>');
        $version->method('getTemplateSubject')->willReturn('Your order');
        $version->method('getCustomCss')->willReturn('p{}');
        $version->method('getTailwindCss')->willReturn('.x{}');
        $version->method('getThemeId')->willReturn(4);

        return $version;
    }

    /**
     * A draft recording what it is given; one without an id gets 41 when it is stored
     *
     * @param int|null $entityId
     * @return TemplateOverrideInterface
     */
    private function draft(?int $entityId): TemplateOverrideInterface
    {
        $draft = $this->createMock(TemplateOverrideInterface::class);
        $draft->method('getEntityId')->willReturnCallback(
            fn (): ?int => $entityId ?? ($this->stored ? 41 : null)
        );

        foreach ([
            'setTemplateIdentifier', 'setStoreId', 'setStatus', 'setTemplateContent', 'setTemplateSubject',
            'setCustomCss', 'setTailwindCss', 'setThemeId', 'setCreatedByUserId', 'setCreatedByUsername',
            'setLastEditedByUserId', 'setLastEditedByUsername', 'setLastEditedAt',
        ] as $setter) {
            $draft->method($setter)->willReturnCallback(
                function (mixed $value) use ($setter, $draft): TemplateOverrideInterface {
                    $this->given[$setter] = $value;

                    return $draft;
                }
            );
        }

        return $draft;
    }
}
