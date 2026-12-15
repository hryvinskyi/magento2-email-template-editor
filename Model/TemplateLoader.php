<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Hryvinskyi\EmailTemplateEditor\Api\TemplateLoaderInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Template\EditorTemplateLoaderInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Template\TemplateListLoaderInterface;

/**
 * The template loading contract, answered by the sidebar list and the editor loader
 */
class TemplateLoader implements TemplateLoaderInterface
{
    /**
     * @param TemplateListLoaderInterface $listLoader
     * @param EditorTemplateLoaderInterface $editorLoader
     */
    public function __construct(
        private readonly TemplateListLoaderInterface $listLoader,
        private readonly EditorTemplateLoaderInterface $editorLoader
    ) {
    }

    /**
     * @inheritDoc
     */
    public function loadTemplateList(int $storeId = 0): array
    {
        return $this->listLoader->loadTemplateList($storeId);
    }

    /**
     * @inheritDoc
     */
    public function loadTemplate(
        string $identifier,
        int $storeId = 0,
        ?int $overrideEntityId = null,
        bool $defaultOnly = false,
        ?int $legacyId = null
    ): array {
        return $this->editorLoader->loadTemplate($identifier, $storeId, $overrideEntityId, $defaultOnly, $legacyId);
    }
}
