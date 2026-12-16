<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Template;

use Hryvinskyi\EmailTemplateEditor\Api\DeclaredTemplatesInterface;

/**
 * Answers from the catalogue the template list is built from, so the two never disagree
 */
class DeclaredTemplates implements DeclaredTemplatesInterface
{
    /**
     * @param TemplateCatalogueInterface $catalogue
     */
    public function __construct(private readonly TemplateCatalogueInterface $catalogue)
    {
    }

    /**
     * @inheritDoc
     */
    public function isDeclared(string $identifier): bool
    {
        foreach ($this->catalogue->getTemplates() as $template) {
            if ($template['value'] === $identifier) {
                return true;
            }
        }

        return false;
    }
}
