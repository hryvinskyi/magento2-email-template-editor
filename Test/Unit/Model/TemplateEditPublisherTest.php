<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateDraftSaverInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Model\AuthoredPublisherInterface;
use Hryvinskyi\EmailTemplateEditor\Model\TemplateEditPublisher;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Fixture\RecordsLockedOverrideWrites;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A live edit locks what the save of the edit locks, in the same order, before it stores anything
 *
 * The save and the publication inside it lock again, but by then the edit's transaction already holds its locks.
 * Locked first and alone, the scope published into would be taken before the scope of the override the edit
 * starts from, while a save of that override locks the two by store view, then by template: a live edit from
 * All Store Views into a store view and an autosave of the same override would each hold one and wait for the
 * other. Nothing is read before these locks, so the edit sees everything committed while it waited.
 */
class TemplateEditPublisherTest extends TestCase
{
    use RecordsLockedOverrideWrites;

    /**
     * An edit of an existing override, and one forced into a new draft
     *
     * @return array<string, array{0: bool, 1: list<string>}>
     */
    public static function edits(): array
    {
        return [
            'an edit of an existing override locks the scope published into with that override\'s scope' => [
                false,
                ['begin', 'lock sales_email_order_template in 2 and the scope of 7', 'store', 'commit'],
            ],
            'an edit forced into a new draft locks the scope published into alone' => [
                true,
                ['begin', 'lock sales_email_order_template in 2', 'store', 'commit'],
            ],
        ];
    }

    /**
     * @param bool $forceNew
     * @param list<string> $steps
     * @return void
     */
    #[DataProvider('edits')]
    public function testTheScopesTheSaveLocksAreLockedBeforeTheEditIsStored(bool $forceNew, array $steps): void
    {
        $this->publisher()->publishEdit('sales_email_order_template', 2, '<p>x</p>', [], 7, $forceNew, null, null);

        self::assertSame($steps, $this->steps);
    }

    /**
     * The live-edit publisher over a recording scope transaction and a saver that records the store
     *
     * @return TemplateEditPublisher
     */
    private function publisher(): TemplateEditPublisher
    {
        $saver = $this->createMock(TemplateDraftSaverInterface::class);
        $saver->method('save')->willReturnCallback(
            function (): array {
                $this->steps[] = 'store';

                return ['entity_id' => 7, 'forked' => false];
            }
        );
        $publisher = $this->createMock(AuthoredPublisherInterface::class);
        $publisher->method('publishAs')->willReturn(7);
        $repository = $this->createMock(TemplateOverrideRepositoryInterface::class);
        $repository->method('getById')->willReturn($this->createMock(TemplateOverrideInterface::class));

        return new TemplateEditPublisher($saver, $publisher, $repository, $this->recordingScopeTransaction());
    }
}
