<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Preview;

use Hryvinskyi\EmailTemplateEditor\Api\PreviewPlaceholderInterface;

class MockLayoutPlaceholders implements MockLayoutPlaceholdersInterface
{
    /**
     * A layout directive as the email template filter reads it
     *
     * The filter takes the letters after the opening braces as the directive's name, in any case, and ends the
     * directive at its first closing double brace. So the name is "layout" whenever no other letter follows it, an
     * underscore or a digit included.
     */
    private const LAYOUT_DIRECTIVE = '/\{\{\s*layout(?![a-z])(.*?)\}\}/si';

    /**
     * A handle the placeholder may name: a plain layout handle, which can carry no directive into the label
     */
    private const PLAIN_HANDLE = '/handle\s*=\s*"([A-Za-z0-9_.\-]+)"/';

    /**
     * @param PreviewPlaceholderInterface $placeholder
     */
    public function __construct(
        private readonly PreviewPlaceholderInterface $placeholder
    ) {
    }

    /**
     * @inheritDoc
     */
    public function replace(string $content): string
    {
        $replaced = preg_replace_callback(
            self::LAYOUT_DIRECTIVE,
            function (array $directive): string {
                $label = preg_match(self::PLAIN_HANDLE, $directive[1], $handle) === 1
                    ? $handle[1]
                    : (string)__('layout block');

                return $this->placeholder->render((string)__('%1 requires real data to render', $label));
            },
            $content
        );

        if ($replaced === null) {
            throw new \RuntimeException('The layout directives of the preview could not be searched: '
                . preg_last_error_msg());
        }

        return $replaced;
    }
}
