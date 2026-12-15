<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Template;

use Magento\Email\Model\Template\Config as EmailConfig;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;

/**
 * The email templates Magento declares, with their labels, modules and groups
 */
class TemplateCatalogue implements TemplateCatalogueInterface, ResetAfterRequestInterface
{
    /**
     * The email template list, resolved once per request
     *
     * The underlying call is uncached and costs a filesystem probe per template per installed
     * theme. Its result does not vary by store: the theme sweep walks every installed theme
     * package rather than the active design theme, so store emulation cannot change it.
     *
     * @var list<array{value: string, label: string|\Stringable, group?: string}>|null
     */
    private ?array $availableTemplates = null;

    /**
     * Identifier to human-readable label, built once from the template list
     *
     * @var array<string, string>|null
     */
    private ?array $templateLabels = null;

    /**
     * @param EmailConfig $emailConfig
     */
    public function __construct(private readonly EmailConfig $emailConfig)
    {
    }

    /**
     * @inheritDoc
     *
     * Resolved once per request.
     *
     * The label stays what the list gives, a phrase translated only when it is printed. An entry
     * without an identifier or a label names no template and is left out.
     *
     * @return list<array{value: string, label: string|\Stringable, group?: string}>
     */
    public function getTemplates(): array
    {
        if ($this->availableTemplates === null) {
            $templates = [];

            foreach ($this->emailConfig->getAvailableTemplates() as $template) {
                $value = $template['value'] ?? null;
                $label = $template['label'] ?? null;

                if (!is_scalar($value) || !(is_string($label) || $label instanceof \Stringable)) {
                    continue;
                }

                $entry = ['value' => (string)$value, 'label' => $label];
                $group = $template['group'] ?? null;

                if (is_string($group)) {
                    $entry['group'] = $group;
                }

                $templates[] = $entry;
            }

            $this->availableTemplates = $templates;
        }

        return $this->availableTemplates;
    }

    /**
     * Get the human-readable label for a template
     *
     * @param string $identifier
     * @return string
     */
    public function getLabel(string $identifier): string
    {
        try {
            if ($this->templateLabels === null) {
                $labels = [];
                foreach ($this->getTemplates() as $template) {
                    $value = (string)$template['value'];
                    // First entry wins, as the scan this replaces returned the first match.
                    if (!isset($labels[$value])) {
                        $labels[$value] = (string)$template['label'];
                    }
                }

                $this->templateLabels = $labels;
            }

            return $this->templateLabels[$identifier] ?? $identifier;
        } catch (\Exception) {
            return $identifier;
        }
    }

    /**
     * Extract the module name from a template identifier
     *
     * @param string $templateId
     * @return string
     */
    public function getModuleName(string $templateId): string
    {
        try {
            $filePath = $this->emailConfig->getTemplateFilename($this->splitIdentifier($templateId)['templateId']);
        } catch (\Exception) {
            // A template without a file of its own is named from its identifier below.
            $filePath = '';
        }

        if (preg_match('#/([A-Z][a-z]+_[A-Z]\w+)/#', $filePath, $matches)) {
            return $matches[1];
        }

        $idParts = explode('_', $templateId);
        if (count($idParts) >= 2) {
            return ucfirst($idParts[0]) . '_' . ucfirst($idParts[1]);
        }

        return 'Unknown';
    }

    /**
     * Derive a group name from the template identifier
     *
     * @param string $templateId
     * @return string
     */
    public function deriveGroup(string $templateId): string
    {
        $module = $this->getModuleName($templateId);
        $parts = explode('_', $module);

        return $parts[1] ?? $parts[0];
    }

    /**
     * A template's identifier without its theme, and the theme it names, if it names one
     *
     * @param string $identifier
     * @return array{templateId: string, theme: string|null}
     */
    public function splitIdentifier(string $identifier): array
    {
        $parts = $this->emailConfig->parseTemplateIdParts($identifier);
        $templateId = $parts['templateId'] ?? null;
        $theme = $parts['theme'] ?? null;

        return [
            'templateId' => is_string($templateId) ? $templateId : $identifier,
            'theme' => is_string($theme) ? $theme : null,
        ];
    }

    /**
     * @inheritDoc
     */
    public function _resetState(): void
    {
        $this->availableTemplates = null;
        $this->templateLabels = null;
    }
}
