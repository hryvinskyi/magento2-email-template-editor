<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Preview;

use Hryvinskyi\EmailTemplateEditor\Api\ThemeRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\UtilityCssGeneratorInterface;
use Psr\Log\LoggerInterface;

class PreviewThemeCss implements PreviewThemeCssInterface
{
    /**
     * @param ThemeRepositoryInterface $themeRepository
     * @param UtilityCssGeneratorInterface $utilityCssGenerator
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly ThemeRepositoryInterface $themeRepository,
        private readonly UtilityCssGeneratorInterface $utilityCssGenerator,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritDoc
     */
    public function forStore(int $storeId, ?string $shownThemeJson): string
    {
        if ($shownThemeJson !== null && trim($shownThemeJson) !== '') {
            return $this->utilityCssGenerator->generate($shownThemeJson);
        }

        // A theme that cannot be read leaves the email without theme tokens rather than without a preview.
        try {
            $themeJson = $this->themeRepository->getDefaultTheme($storeId)?->getThemeCss();
        } catch (\Exception $e) {
            $this->logger->warning('Failed to resolve theme CSS: ' . $e->getMessage());

            return '';
        }

        return $themeJson !== null ? $this->utilityCssGenerator->generate($themeJson) : '';
    }
}
