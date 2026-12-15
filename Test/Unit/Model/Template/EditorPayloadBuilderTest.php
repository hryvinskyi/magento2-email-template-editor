<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model\Template;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Schedule\PublicationWindowInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Template\EditorPayloadBuilder;
use Hryvinskyi\EmailTemplateEditor\Model\Template\TemplateCatalogueInterface;
use PHPUnit\Framework\TestCase;

class EditorPayloadBuilderTest extends TestCase
{
    /**
     * The answer judges the dates it carries, on the selected store view's clock, and says its time
     *
     * Over a draft those are the published version's dates, so the editor's badges and notice speak
     * of the version that is published.
     *
     * @return void
     */
    public function testTheWindowVerdictIsForTheDatesTheAnswerCarries(): void
    {
        $draft = $this->createMock(TemplateOverrideInterface::class);
        $draft->method('getStatus')->willReturn(TemplateOverrideInterface::STATUS_DRAFT);
        $published = $this->createMock(TemplateOverrideInterface::class);
        $published->method('getStatus')->willReturn(TemplateOverrideInterface::STATUS_PUBLISHED);
        $published->method('getActiveFrom')->willReturn('2026-07-01 00:00:00');
        $window = $this->createMock(PublicationWindowInterface::class);
        $window->method('judge')->willReturnMap([
            ['2026-07-01 00:00:00', null, 5, PublicationWindowInterface::STARTS_LATER],
        ]);
        $window->method('now')->willReturnMap([[5, '2026-06-02 01:30:00']]);

        $answer = (new EditorPayloadBuilder($this->createMock(TemplateCatalogueInterface::class), $window))
            ->forOverride(
                'sales_email_order_template',
                'frontend',
                5,
                ['content' => '', 'subject' => '', 'styles' => '', 'variables' => '', 'type' => 2],
                $draft,
                $published,
                true,
                []
            );

        self::assertSame(
            ['2026-07-01 00:00:00', PublicationWindowInterface::STARTS_LATER, '2026-06-02 01:30:00'],
            [$answer['active_from'], $answer['window'], $answer['window_now']]
        );
    }
}
