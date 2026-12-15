<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model\Schedule;

use Hryvinskyi\EmailTemplateEditor\Model\Schedule\PublicationWindow;
use Hryvinskyi\EmailTemplateEditor\Model\Schedule\PublicationWindowInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Where a publication's dates stand against the store view's clock
 *
 * The store view's clock is the one its emails are sent on, and it can be in another day than the
 * default timezone's: here it reads 01:30 on 2 June while the default reads 23:30 on 1 June.
 */
class PublicationWindowTest extends TestCase
{
    private const STORE_ID = 5;
    private const STORE_NOW = '2026-06-02 01:30:00';
    private const DEFAULT_NOW = '2026-06-01 23:30:00';

    /**
     * @return array<string, array{0: string|null, 1: string|null, 2: string|null}>
     */
    public static function windows(): array
    {
        return [
            'no dates' => [null, null, null],
            'a start still to come' => ['2026-06-03 00:00:00', null, PublicationWindowInterface::STARTS_LATER],
            'an end already passed' => [null, '2026-06-01 00:00:00', PublicationWindowInterface::ENDED],
            'dates around now' => ['2026-05-01 00:00:00', '2026-07-01 00:00:00', PublicationWindowInterface::OPEN],
            'a start equal to now' => [self::STORE_NOW, null, PublicationWindowInterface::OPEN],
            'an end equal to now' => [null, self::STORE_NOW, PublicationWindowInterface::OPEN],
            'a start passed on the store view\'s clock and not on the default\'s'
                => ['2026-06-02 00:00:00', null, PublicationWindowInterface::OPEN],
        ];
    }

    /**
     * @param string|null $activeFrom
     * @param string|null $activeTo
     * @param string|null $verdict
     * @return void
     */
    #[DataProvider('windows')]
    public function testTheVerdictForADateRange(?string $activeFrom, ?string $activeTo, ?string $verdict): void
    {
        self::assertSame(
            $verdict,
            (new PublicationWindow($this->clock()))->judge($activeFrom, $activeTo, self::STORE_ID)
        );
    }

    /**
     * The time the verdict is judged at is the store view's, to the second
     *
     * The editor measures a countdown from it, so a countdown never disagrees with the verdict.
     *
     * @return void
     */
    public function testTheTimeAVerdictIsJudgedAtIsTheStoreViewsTime(): void
    {
        self::assertSame(self::STORE_NOW, (new PublicationWindow($this->clock()))->now(self::STORE_ID));
    }

    /**
     * A clock that reads one time for the store view and another for the default scope
     *
     * @return TimezoneInterface
     */
    private function clock(): TimezoneInterface
    {
        $timezone = $this->createMock(TimezoneInterface::class);
        $timezone->method('date')->willReturn(new \DateTime(self::DEFAULT_NOW));
        $timezone->method('scopeDate')->willReturnCallback(
            static fn (mixed $scope = null, mixed $date = null, bool $includeTime = false): \DateTime =>
                new \DateTime($scope === self::STORE_ID && $includeTime ? self::STORE_NOW : self::DEFAULT_NOW)
        );

        return $timezone;
    }
}
