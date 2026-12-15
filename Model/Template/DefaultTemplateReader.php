<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Template;

use Hryvinskyi\EmailTemplateEditor\Api\PluginBypassFlagInterface;
use Magento\Email\Model\TemplateFactory;
use Magento\Store\Model\App\Emulation;
use Psr\Log\LoggerInterface;

/**
 * Reads the template file Magento ships for an email, as a store view uses it
 */
class DefaultTemplateReader implements DefaultTemplateReaderInterface
{
    use ReadsTemplateText;

    /**
     * @param TemplateCatalogueInterface $catalogue
     * @param TemplateFactory $templateFactory
     * @param PluginBypassFlagInterface $pluginBypassFlag
     * @param Emulation $appEmulation
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly TemplateCatalogueInterface $catalogue,
        private readonly TemplateFactory $templateFactory,
        private readonly PluginBypassFlagInterface $pluginBypassFlag,
        private readonly Emulation $appEmulation,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Load the default template file content and extract metadata
     *
     * When the identifier does not encode a specific theme, the file is resolved through
     * the selected store's configured design theme (via environment emulation), so the
     * editor shows the same template the store actually uses instead of the base module
     * default. Theme-encoded identifiers (e.g. "..._template/Vendor/theme") keep forcing
     * their own theme and need no emulation.
     *
     * @param string $identifier
     * @param int $storeId
     * @param string $area
     * @return array{content: string, subject: string, styles: string, variables: string, type: int}
     */
    public function read(string $identifier, int $storeId, string $area): array
    {
        $result = [
            'content' => '',
            'subject' => '',
            'styles' => '',
            'variables' => '',
            'type' => 2,
        ];

        ['templateId' => $baseTemplateId, 'theme' => $theme] = $this->catalogue->splitIdentifier($identifier);
        $emulated = false;

        try {
            if ($theme === null && $storeId > 0) {
                $this->appEmulation->startEnvironmentEmulation($storeId, $area, true);
                $emulated = true;
            }

            $template = $this->templateFactory->create();
            $template->setForcedArea($baseTemplateId);

            if ($theme !== null) {
                $template->setForcedTheme($baseTemplateId, $theme);
            }

            $this->pluginBypassFlag->enable();

            try {
                $template->loadDefault($baseTemplateId);
            } finally {
                $this->pluginBypassFlag->disable();
            }

            $result['content'] = $this->text($template->getTemplateText()) ?? '';
            $result['subject'] = $this->text($template->getTemplateSubject()) ?? '';
            $result['styles'] = $this->text($template->getTemplateStyles()) ?? '';
            $result['variables'] = $this->text($template->getData('orig_template_variables')) ?? '';
            $result['type'] = (int)$template->getTemplateType();
        } catch (\Exception $e) {
            $this->logger->error(
                'Failed to load default template "' . $identifier . '": ' . $e->getMessage()
            );
        } finally {
            if ($emulated) {
                $this->appEmulation->stopEnvironmentEmulation();
            }
        }

        return $result;
    }
}
