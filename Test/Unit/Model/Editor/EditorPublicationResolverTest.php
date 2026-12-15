<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model\Editor;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\LivePublicationResolverInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Editor\EditorPublicationResolver;
use Hryvinskyi\EmailTemplateEditor\Model\Schedule\PublicationWindow;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The publication the editor shows for a template and store view
 *
 * Only rows of the opened identifier count. The row live now comes first; when none is, the newest
 * switched-off row of the store view and then of All Store Views, so the administrator can switch
 * it back on. A row starting in the future is neither.
 */
class EditorPublicationResolverTest extends TestCase
{
    private const IDENTIFIER = 'sales_email_order_template';
    private const STORE_ID = 2;
    private const NOW = '2026-06-01 12:00:00';
    private const TOMORROW = '2026-06-02 00:00:00';
    private const YESTERDAY = '2026-05-31 00:00:00';

    /**
     * Between the default scope's time and the store view's, which is NOW
     */
    private const THIS_MORNING = '2026-06-01 10:00:00';
    private const DEFAULT_SCOPE_NOW = '2026-06-01 08:00:00';

    /**
     * Each case: the row live now, the publications stored per scope, and the row shown
     *
     * Rows are named by entity id. "on" and "off" say whether the row is switched on; "off later"
     * is a switched-off row whose window starts tomorrow, "off ended" one whose window closed
     * yesterday, "off this morning" one that began after the default scope's time and before the
     * store view's.
     *
     * @return array<string, array{0: int|null, 1: array<int, array<int, string>>, 2: int|null}>
     */
    public static function cases(): array
    {
        return [
            'a live row' => [7, [self::STORE_ID => [7 => 'on']], 7],
            'a switched-on row starting in the future only' => [null, [self::STORE_ID => [8 => 'on']], null],
            'switched-off rows only: the newest' => [null, [self::STORE_ID => [4 => 'off', 9 => 'off']], 9],
            'a switched-off row and a live row' => [7, [self::STORE_ID => [7 => 'on', 9 => 'off']], 7],
            'a switched-off row of All Store Views' => [null, [0 => [5 => 'off']], 5],
            'the store view before All Store Views' => [null, [self::STORE_ID => [4 => 'off'], 0 => [9 => 'off']], 4],
            'a switched-off row starting in the future only' => [null, [self::STORE_ID => [6 => 'off later']], null],
            'a switched-off row whose window has ended only' => [null, [self::STORE_ID => [6 => 'off ended']], null],
            'a switched-off row begun on the store view\'s clock and not the default scope\'s'
                => [null, [self::STORE_ID => [6 => 'off this morning']], 6],
        ];
    }

    /**
     * @param int|null $live
     * @param array<int, array<int, string>> $stored
     * @param int|null $shown
     * @return void
     */
    #[DataProvider('cases')]
    public function testTheRowShownAsPublished(?int $live, array $stored, ?int $shown): void
    {
        $rows = [];
        foreach ($stored as $storeId => $publications) {
            foreach ($publications as $entityId => $state) {
                $rows[$storeId][$entityId] = $this->row(
                    $entityId,
                    $state === 'on',
                    match ($state) {
                        'off later' => self::TOMORROW,
                        'off this morning' => self::THIS_MORNING,
                        default => null,
                    },
                    $state === 'off ended' ? self::YESTERDAY : null
                );
            }
        }

        $liveResolver = $this->createMock(LivePublicationResolverInterface::class);
        $liveResolver->method('resolve')
            ->with(self::IDENTIFIER, self::STORE_ID, null)
            ->willReturn($live === null ? null : $rows[self::STORE_ID][$live]);
        $repository = $this->createMock(TemplateOverrideRepositoryInterface::class);
        $repository->method('getPublishedList')->willReturnCallback(
            static fn (string $identifier, int $storeId): array => array_values($rows[$storeId] ?? [])
        );
        $window = new PublicationWindow($this->clock());
        $resolved = (new EditorPublicationResolver($liveResolver, $repository, $window))
            ->resolve(self::IDENTIFIER, self::STORE_ID);

        self::assertSame($shown, $resolved?->getEntityId());
    }

    /**
     * A clock reading NOW for the store view and an earlier time for the default scope
     *
     * @return TimezoneInterface
     */
    private function clock(): TimezoneInterface
    {
        $timezone = $this->createMock(TimezoneInterface::class);
        $timezone->method('scopeDate')->willReturnCallback(
            static fn (mixed $scope = null, mixed $date = null, bool $includeTime = false): \DateTime =>
                new \DateTime($scope === self::STORE_ID && $includeTime ? self::NOW : self::DEFAULT_SCOPE_NOW)
        );

        return $timezone;
    }

    /**
     * @param int $entityId
     * @param bool $isActive
     * @param string|null $activeFrom
     * @param string|null $activeTo
     * @return TemplateOverrideInterface
     */
    private function row(
        int $entityId,
        bool $isActive,
        ?string $activeFrom,
        ?string $activeTo
    ): TemplateOverrideInterface {
        $row = $this->createMock(TemplateOverrideInterface::class);
        $row->method('getEntityId')->willReturn($entityId);
        $row->method('getIsActive')->willReturn($isActive);
        $row->method('getActiveFrom')->willReturn($activeFrom);
        $row->method('getActiveTo')->willReturn($activeTo);

        return $row;
    }
}
