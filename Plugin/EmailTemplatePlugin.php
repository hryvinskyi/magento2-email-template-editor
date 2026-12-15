<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Plugin;

use Hryvinskyi\EmailTemplateEditor\Api\ConfigInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Css\EmailStylesheetCollectorInterface;
use Hryvinskyi\EmailTemplateEditor\Api\CssInlinerInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\EditorContextFlagInterface;
use Hryvinskyi\EmailTemplateEditor\Api\LivePublicationResolverInterface;
use Hryvinskyi\EmailTemplateEditor\Api\PluginBypassFlagInterface;
use Hryvinskyi\EmailTemplateEditor\Api\ThemeRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\UtilityCssGeneratorInterface;
use Magento\Email\Model\AbstractTemplate;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class EmailTemplatePlugin implements ResetAfterRequestInterface
{
    /**
     * Overrides already resolved during the current email, keyed by "templateId|storeId|themeCode"
     *
     * A null value is a cached "there is no override", so a template without one does not repeat
     * the lookup on every include. The theme code belongs in the key because it decides which
     * identifiers are searched, so the same template rendered under two themes must not share an
     * entry.
     *
     * Emptied whenever an outermost render finishes. A cron run or a queue consumer sends many
     * messages from one long-lived process, and an answer kept past the email it was looked up for
     * would go on applying an override after it was replaced, switched off or its window closed.
     *
     * @var array<string,TemplateOverrideInterface|null>
     */
    private array $resolvedOverrides = [];

    /**
     * @param ConfigInterface $config
     * @param LivePublicationResolverInterface $livePublicationResolver
     * @param ThemeRepositoryInterface $themeRepository
     * @param UtilityCssGeneratorInterface $cssGenerator
     * @param CssInlinerInterface $cssInliner
     * @param StoreManagerInterface $storeManager
     * @param LoggerInterface $logger
     * @param PluginBypassFlagInterface $pluginBypassFlag
     * @param EditorContextFlagInterface $editorContextFlag
     * @param EmailStylesheetCollectorInterface $stylesheets
     */
    public function __construct(
        private readonly ConfigInterface $config,
        private readonly LivePublicationResolverInterface $livePublicationResolver,
        private readonly ThemeRepositoryInterface $themeRepository,
        private readonly UtilityCssGeneratorInterface $cssGenerator,
        private readonly CssInlinerInterface $cssInliner,
        private readonly StoreManagerInterface $storeManager,
        private readonly LoggerInterface $logger,
        private readonly PluginBypassFlagInterface $pluginBypassFlag,
        private readonly EditorContextFlagInterface $editorContextFlag,
        private readonly EmailStylesheetCollectorInterface $stylesheets
    ) {
    }

    /**
     * After loading default template, apply the best matching published override
     *
     * @param AbstractTemplate $subject
     * @param AbstractTemplate $result
     * @param string $templateId
     * @return AbstractTemplate
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    public function afterLoadDefault(
        AbstractTemplate $subject,
        AbstractTemplate $result,
        string $templateId
    ): AbstractTemplate {
        if ($this->pluginBypassFlag->isBypassed()) {
            return $result;
        }

        $this->applyOverlay($result, $templateId);

        return $result;
    }

    /**
     * After loading by primary key (legacy email_template row), overlay a managed override
     *
     * Mirrors afterLoadDefault for the path AbstractTemplate::loadByConfigPath takes
     * when system configuration stores a numeric template_id rather than a file
     * identifier — i.e. a legacy Magento "Transactional Emails" override. Without this
     * hook the legacy row's stored template_text/subject is what gets sent, even when
     * an admin has subsequently edited the template through this module's editor.
     *
     * @param AbstractTemplate $subject
     * @param AbstractTemplate $result
     * @return AbstractTemplate
     */
    public function afterLoad(
        AbstractTemplate $subject,
        AbstractTemplate $result
    ): AbstractTemplate {
        if ($this->pluginBypassFlag->isBypassed()) {
            return $result;
        }

        // Mirror AdminEditControllerPlugin's fallback: a legacy row without an
        // orig_template_code (a wholly custom template_code) gets seeded into a
        // managed override under its template_code, so the overlay must look it
        // up by that same key for the runtime substitution to fire.
        $identifier = $subject->getData('orig_template_code');
        if (!is_string($identifier) || $identifier === '') {
            $identifier = $subject->getData('template_code');
        }

        if (!is_string($identifier) || $identifier === '') {
            return $result;
        }

        $this->applyOverlay($result, $identifier);

        return $result;
    }

    /**
     * Apply the best-matching managed override's content/subject/CSS to a loaded template
     *
     * Shared between afterLoadDefault (file-load path) and afterLoad (legacy-row
     * path). The "enabled" config gates live transactional emails; inside the admin
     * editor preview the override is always applied so the editor reflects it
     * regardless of the module switch.
     *
     * @param AbstractTemplate $result
     * @param string $templateId
     * @return void
     */
    private function applyOverlay(AbstractTemplate $result, string $templateId): void
    {
        try {
            $storeId = (int)$this->storeManager->getStore()->getId();

            if (!$this->config->isEnabled($storeId) && !$this->editorContextFlag->isActive()) {
                return;
            }

            // No second look at whether the override is switched on: the ranking passes over
            // switched-off rows outright, so anything it hands back is one that applies. Testing
            // it again here is what used to let a switched-off row win its rung and then stop the
            // overlay, taking every lower-ranked override down with it.
            $override = $this->loadPublishedOverride($templateId, $storeId, $this->resolveThemeCode($result));

            if ($override === null) {
                return;
            }

            $result->setData('template_text', $override->getTemplateContent());

            if ($override->getTemplateSubject()) {
                $result->setData('template_subject', $override->getTemplateSubject());
            }

            $this->stylesheets->assign(
                $result,
                $this->resolveThemeCss($override, $storeId),
                (string)$override->getTailwindCss(),
                (string)$override->getCustomCss()
            );
        } catch (\Exception $e) {
            $this->logger->error(
                'EmailTemplateEditor plugin error for template "' . $templateId . '": ' . $e->getMessage()
            );
        }
    }

    /**
     * Render the template inside its own stylesheet scope, and inline the email's CSS once it is whole
     *
     * Every template collects what the templates it includes hand up, adds its own sheet and passes
     * the lot to whatever includes it in turn. Only the outermost render - the email being sent, or
     * the one the editor previews - inlines, and it does so into the finished document. A header
     * opens a document the footer closes, so CSS inlined into either alone would be inlined into a
     * document the parser had to invent, and a style block left inside one stays where the core
     * filter's own inlining pass deliberately never looks, reaching only the clients that honour a
     * style block in the body.
     *
     * The core filter has already inlined the theme's email-inline.css by then, and that pass leaves
     * an inline style attribute that would otherwise have the last word; the inliner promotes the
     * editor's CSS so that it wins, and the theme's own style blocks are left exactly as the core
     * left them. A plain-text email carries no markup to style and is returned as it was rendered.
     *
     * @param AbstractTemplate $subject
     * @param callable(array<string,mixed>):string $proceed
     * @param array<string,mixed> $variables
     * @return string
     */
    public function aroundGetProcessedTemplate(
        AbstractTemplate $subject,
        callable $proceed,
        array $variables = []
    ): string {
        if ($this->pluginBypassFlag->isBypassed()) {
            return $proceed($variables);
        }

        $this->stylesheets->begin();

        try {
            $html = $proceed($variables);
        } finally {
            $sheet = $this->stylesheets->end($subject);

            if ($sheet !== null) {
                $this->resolvedOverrides = [];
            }
        }

        if ($sheet === null || $subject->isPlain()) {
            return $html;
        }

        return $this->cssInliner->inline($html, $sheet['custom'], $sheet['utility'], $sheet['theme']);
    }

    /**
     * The published override this email is sent with, answered once per email
     *
     * @param string $templateId
     * @param int $storeId
     * @param string|null $themeCode
     * @return TemplateOverrideInterface|null
     */
    private function loadPublishedOverride(
        string $templateId,
        int $storeId,
        ?string $themeCode = null
    ): ?TemplateOverrideInterface {
        $cacheKey = $templateId . '|' . $storeId . '|' . ($themeCode ?? '');

        // array_key_exists, not isset: a resolved "no override" is stored as null and must
        // still count as answered, or every template without one repeats the lookup.
        if (array_key_exists($cacheKey, $this->resolvedOverrides)) {
            return $this->resolvedOverrides[$cacheKey];
        }

        $override = $this->livePublicationResolver->resolve($templateId, $storeId, $themeCode);
        $this->resolvedOverrides[$cacheKey] = $override;

        return $override;
    }

    /**
     * Resolve the active design theme code for the template being rendered
     *
     * @param AbstractTemplate $template
     * @return string|null
     */
    private function resolveThemeCode(AbstractTemplate $template): ?string
    {
        try {
            $theme = $template->getDesignParams()['theme'] ?? null;

            return is_string($theme) && $theme !== '' ? $theme : null;
        } catch (\Exception $e) {
            // Falling back to the bare identifier is the right behaviour, but it drops every
            // theme-specific rung of the lookup, so an override created against the admin's
            // theme just stops applying. Without this line nothing anywhere records why.
            $this->logger->warning(
                'EmailTemplateEditor could not resolve the design theme code; theme-specific '
                . 'overrides will not be considered: ' . $e->getMessage()
            );

            return null;
        }
    }

    /**
     * Generate the CSS of the theme an override was saved with, or of the store's default theme
     *
     * @param TemplateOverrideInterface $override
     * @param int $storeId
     * @return string
     */
    private function resolveThemeCss(TemplateOverrideInterface $override, int $storeId): string
    {
        try {
            $themeId = $override->getThemeId();
            $theme = $themeId
                ? $this->themeRepository->getById($themeId)
                : $this->themeRepository->getDefaultTheme($storeId);

            $themeJson = $theme?->getThemeCss();

            return $themeJson !== null && $themeJson !== '' ? $this->cssGenerator->generate($themeJson) : '';
        } catch (\Exception $e) {
            $this->logger->warning('Failed to load theme CSS: ' . $e->getMessage());

            return '';
        }
    }

    /**
     * @inheritDoc
     *
     * The resolved overrides are per-email state on a shared singleton; an application server
     * reuses the instance across requests.
     */
    public function _resetState(): void
    {
        $this->resolvedOverrides = [];
    }
}
