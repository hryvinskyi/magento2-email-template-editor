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
use Hryvinskyi\EmailTemplateEditor\Api\TemplatePublisherInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Storage\PublicationScopeLockInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Storage\TransactionInterface;
use Hryvinskyi\EmailTemplateEditor\Model\TemplateEditPublisher;
use PHPUnit\Framework\TestCase;

/**
 * A live edit locks the template and store it publishes in before it writes anything
 *
 * Publishing locks the same template and store again, but by then this edit has already written
 * the row it changes. Locking first is what keeps a publication of another draft there, which
 * locks before it writes, from holding that lock while it waits for this edit's row.
 */
class TemplateEditPublisherTest extends TestCase
{
    public function testTheTemplateAndStoreAreLockedBeforeTheEditIsStored(): void
    {
        $steps = [];

        $transaction = $this->createMock(TransactionInterface::class);
        $transaction->method('run')->willReturnCallback(
            static function (callable $work) use (&$steps): mixed {
                $steps[] = 'begin';

                return $work();
            }
        );
        $scopeLock = $this->createMock(PublicationScopeLockInterface::class);
        $scopeLock->method('lockScope')->willReturnCallback(
            static function (string $identifier, int $storeId) use (&$steps): void {
                $steps[] = 'lock ' . $identifier . ' in ' . $storeId;
            }
        );
        $saver = $this->createMock(TemplateDraftSaverInterface::class);
        $saver->method('save')->willReturnCallback(
            static function () use (&$steps): array {
                $steps[] = 'store';

                return ['entity_id' => 7, 'forked' => false];
            }
        );
        $publisher = $this->createMock(TemplatePublisherInterface::class);
        $publisher->method('publish')->willReturn(7);
        $repository = $this->createMock(TemplateOverrideRepositoryInterface::class);
        $repository->method('getById')->willReturn($this->createMock(TemplateOverrideInterface::class));

        (new TemplateEditPublisher($saver, $publisher, $repository, $transaction, $scopeLock))
            ->publishEdit('sales_email_order_template', 2, '<p>x</p>', [], 7, false, null, null);

        self::assertSame(['begin', 'lock sales_email_order_template in 2', 'store'], $steps);
    }
}
