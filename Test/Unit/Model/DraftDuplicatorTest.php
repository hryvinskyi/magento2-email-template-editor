<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface as Override;
use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterfaceFactory;
use Hryvinskyi\EmailTemplateEditor\Model\DraftDuplicator;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Fixture\MocksGeneratedFactories;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Fixture\RecordsLockedOverrideWrites;
use PHPUnit\Framework\TestCase;

/**
 * A copy of an override is a new draft of the same template and store, holding what the override held once nobody
 * else could write it, made by the one who asked for it
 */
class DraftDuplicatorTest extends TestCase
{
    use MocksGeneratedFactories;
    use RecordsLockedOverrideWrites;

    private const AUTHOR = ['id' => 5, 'name' => 'olena'];

    private const NOW = '2026-12-16 09:30:00';

    /**
     * The scope of the source is locked before the source is read
     *
     * An edit written into the source while the copy waits is then part of what is copied.
     *
     * @return void
     */
    public function testTheScopeOfTheSourceIsLockedBeforeTheSourceIsRead(): void
    {
        $this->storedOverride(22, [Override::DRAFT_NAME => 'Spring sale']);

        $copyId = $this->duplicator()->duplicate(22, self::AUTHOR);

        self::assertSame(['begin', 'lock scope of 22', 'read 22', 'save 23', 'commit'], $this->steps);
        self::assertSame(23, $copyId);
    }

    /**
     * The copy is a draft holding the source's content, named after it and made by the author
     *
     * @return void
     */
    public function testTheCopyIsADraftWithTheSourcesContentNamedAfterItAndMadeByTheAuthor(): void
    {
        $this->storedOverride(22, [
            Override::STATUS => Override::STATUS_PUBLISHED,
            Override::TEMPLATE_CONTENT => '<p>Hello</p>',
            Override::TEMPLATE_SUBJECT => 'Your order',
            Override::CUSTOM_CSS => 'p{}',
            Override::TAILWIND_CSS => '.x{}',
            Override::THEME_ID => 3,
            Override::DRAFT_NAME => 'Spring sale',
            Override::CREATED_BY_USER_ID => 9,
            Override::CREATED_BY_USERNAME => 'taras',
        ]);

        $this->duplicator()->duplicate(22, self::AUTHOR);

        $copy = $this->rows[23];
        self::assertSame(
            [
                'design_email_footer_template', 4, Override::STATUS_DRAFT,
                '<p>Hello</p>', 'Your order', 'p{}', '.x{}', 3, 'Spring sale (copy)',
                5, 'olena', 5, 'olena', self::NOW,
            ],
            [
                $copy->getTemplateIdentifier(), $copy->getStoreId(), $copy->getStatus(),
                $copy->getTemplateContent(), $copy->getTemplateSubject(), $copy->getCustomCss(),
                $copy->getTailwindCss(), $copy->getThemeId(), $copy->getDraftName(),
                $copy->getCreatedByUserId(), $copy->getCreatedByUsername(),
                $copy->getLastEditedByUserId(), $copy->getLastEditedByUsername(), $copy->getLastEditedAt(),
            ]
        );
    }

    /**
     * A source without a name gives a copy named as a copy of a draft
     *
     * @return void
     */
    public function testACopyOfAnUnnamedOverrideIsNamedAsACopyOfADraft(): void
    {
        $this->storedOverride(22, []);

        $this->duplicator()->duplicate(22, self::AUTHOR);

        self::assertSame('Draft (copy)', $this->rows[23]->getDraftName());
    }

    /**
     * The duplicator over the stored overrides
     *
     * @return DraftDuplicator
     */
    private function duplicator(): DraftDuplicator
    {
        $factory = $this->generatedFactory(TemplateOverrideInterfaceFactory::class);
        $factory->method('create')->willReturnCallback(fn (): Override => $this->newOverride());

        return new DraftDuplicator(
            $this->overrideRows(),
            $factory,
            $this->recordingScopeTransaction(),
            $this->lastEditorStampAt(self::NOW)
        );
    }
}
