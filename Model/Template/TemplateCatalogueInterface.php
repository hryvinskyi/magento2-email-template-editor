<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Template;

/**
 * The email templates Magento declares, with their labels, modules and groups
 */
interface TemplateCatalogueInterface
{
    /**
     * Every declared template, the theme-specific copies included
     *
     * @return list<array{value: string, label: string|\Stringable, group?: string}>
     */
    public function getTemplates(): array;

    /**
     * The template's label, or the identifier itself when no template has it
     *
     * @param string $identifier
     * @return string
     */
    public function getLabel(string $identifier): string;

    /**
     * The module that ships the template, such as "Magento_Sales"
     *
     * @param string $identifier
     * @return string
     */
    public function getModuleName(string $identifier): string;

    /**
     * The group a template is listed under when its declaration names none
     *
     * @param string $identifier
     * @return string
     */
    public function deriveGroup(string $identifier): string;

    /**
     * A template's identifier without its theme, and the theme it names, if it names one
     *
     * @param string $identifier
     * @return array{templateId: string, theme: string|null}
     */
    public function splitIdentifier(string $identifier): array;
}
