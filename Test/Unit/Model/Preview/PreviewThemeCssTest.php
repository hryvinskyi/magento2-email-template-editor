<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model\Preview;

use Hryvinskyi\EmailTemplateEditor\Api\Data\ThemeInterface;
use Hryvinskyi\EmailTemplateEditor\Api\ThemeRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\UtilityCssGeneratorInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Preview\PreviewThemeCss;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class PreviewThemeCssTest extends TestCase
{
    /**
     * The theme the editor shows supplies the tokens; without one, the store's default theme does
     *
     * @param string|null $shown The theme JSON the editor sends, if any
     * @param string|null $storeDefault The theme JSON of the store's default theme, null when it has none
     * @param string $css
     * @return void
     */
    #[DataProvider('themes')]
    public function testTheThemeShownWinsOverTheStoresDefault(?string $shown, ?string $storeDefault, string $css): void
    {
        $theme = $this->createMock(ThemeInterface::class);
        $theme->method('getThemeCss')->willReturn($storeDefault);
        $repository = $this->createMock(ThemeRepositoryInterface::class);
        $repository->method('getDefaultTheme')->with(3)->willReturn($theme);

        $this->assertSame($css, $this->themeCss($repository)->forStore(3, $shown));
    }

    /**
     * @return array<string, array{string|null, string|null, string}>
     */
    public static function themes(): array
    {
        return [
            'a theme shown' => ['{"shown":1}', '{"store":1}', 'generated:{"shown":1}'],
            'no theme shown' => [null, '{"store":1}', 'generated:{"store":1}'],
            'a blank theme shown' => ['  ', '{"store":1}', 'generated:{"store":1}'],
            'no theme anywhere' => [null, null, ''],
        ];
    }

    /**
     * A store with no default theme renders without theme tokens
     *
     * @return void
     */
    public function testAStoreWithoutADefaultThemeHasNoThemeCss(): void
    {
        $repository = $this->createMock(ThemeRepositoryInterface::class);
        $repository->method('getDefaultTheme')->willReturn(null);

        $this->assertSame('', $this->themeCss($repository)->forStore(3, null));
    }

    /**
     * A theme that cannot be read is logged, and the email renders without theme tokens
     *
     * @return void
     */
    public function testAThemeThatCannotBeReadIsLoggedAndLeftOut(): void
    {
        $repository = $this->createMock(ThemeRepositoryInterface::class);
        $repository->method('getDefaultTheme')->willThrowException(new \RuntimeException('table missing'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with($this->stringContains('table missing'));

        $this->assertSame('', $this->themeCss($repository, $logger)->forStore(3, null));
    }

    /**
     * @param ThemeRepositoryInterface&MockObject $repository
     * @param (LoggerInterface&MockObject)|null $logger
     * @return PreviewThemeCss
     */
    private function themeCss(MockObject $repository, ?MockObject $logger = null): PreviewThemeCss
    {
        $generator = $this->createMock(UtilityCssGeneratorInterface::class);
        $generator->method('generate')->willReturnCallback(static fn (string $json): string => 'generated:' . $json);

        return new PreviewThemeCss(
            $repository,
            $generator,
            $logger ?? $this->createMock(LoggerInterface::class)
        );
    }
}
