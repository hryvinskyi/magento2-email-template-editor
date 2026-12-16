<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Css\EmailStylesheetCollectorInterface;
use Hryvinskyi\EmailTemplateEditor\Api\EditorContextFlagInterface;
use Hryvinskyi\EmailTemplateEditor\Api\EmailStoreResolverInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateAreaResolverInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplatePreviewFramerInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateRendererInterface;
use Hryvinskyi\EmailTemplateEditor\Exception\RenderingFailedException;
use Hryvinskyi\EmailTemplateEditor\Model\Preview\MockLayoutPlaceholdersInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Preview\PreviewThemeCssInterface;
use Magento\Email\Model\Template;
use Magento\Email\Model\TemplateFactory;
use Magento\Framework\App\State;
use Magento\Store\Model\App\Emulation;
use Psr\Log\LoggerInterface;

class TemplateRenderer implements TemplateRendererInterface
{
    /**
     * @param TemplateAreaResolverInterface $areaResolver
     * @param EmailStylesheetCollectorInterface $stylesheets
     * @param PreviewThemeCssInterface $themeCss
     * @param State $appState
     * @param Emulation $appEmulation
     * @param TemplateFactory $templateFactory
     * @param EmailStoreResolverInterface $emailStoreResolver
     * @param LoggerInterface $logger
     * @param EditorContextFlagInterface $editorContextFlag
     * @param TemplatePreviewFramerInterface $previewFramer
     * @param MockLayoutPlaceholdersInterface $layoutPlaceholders
     */
    public function __construct(
        private readonly TemplateAreaResolverInterface $areaResolver,
        private readonly EmailStylesheetCollectorInterface $stylesheets,
        private readonly PreviewThemeCssInterface $themeCss,
        private readonly State $appState,
        private readonly Emulation $appEmulation,
        private readonly TemplateFactory $templateFactory,
        private readonly EmailStoreResolverInterface $emailStoreResolver,
        private readonly LoggerInterface $logger,
        private readonly EditorContextFlagInterface $editorContextFlag,
        private readonly TemplatePreviewFramerInterface $previewFramer,
        private readonly MockLayoutPlaceholdersInterface $layoutPlaceholders
    ) {
    }

    /**
     * @inheritDoc
     */
    public function render(
        string $content,
        array $variables,
        int $storeId,
        ?string $customCss = null,
        ?string $tailwindCss = null,
        ?string $templateIdentifier = null,
        bool $isMockData = false,
        ?string $themeCssOverride = null
    ): string {
        $emulationStarted = false;

        // Mark this render as happening inside the editor preview so the EmailTemplatePlugin
        // applies overrides on included templates (header/footer) even when the module's
        // "enabled" config is off - the toggle gates live transactional emails, not the
        // editor's own preview. Without this, included headers render as the base default.
        $this->editorContextFlag->enable();

        try {
            $area = $templateIdentifier !== null
                ? $this->areaResolver->resolve($templateIdentifier)
                : $this->resolveAreaForContent($content);

            $storeId = $this->emailStoreResolver->resolve($storeId);

            // A header or footer is half of a document; framed, it renders as the email it is part of.
            if ($templateIdentifier !== null) {
                $content = $this->previewFramer->frame($templateIdentifier, $content, $storeId);
            }

            if ($isMockData) {
                $content = $this->layoutPlaceholders->replace($content);
            }

            $this->appEmulation->startEnvironmentEmulation($storeId, $area, true);
            $emulationStarted = true;

            $template = $this->templateFactory->create();
            $template->setTemplateType(Template::TYPE_HTML);
            $template->setTemplateText($content);

            // The draft's CSS is this template's own sheet. The render collects it together with
            // the CSS of every header and footer the content includes and inlines the lot once,
            // into the finished email - the same pass a real send goes through. When the editor
            // sends the theme it is showing, that theme supplies the tokens; otherwise the store's
            // default theme does.
            $this->stylesheets->assign(
                $template,
                $this->themeCss->forStore($storeId, $themeCssOverride),
                (string)$tailwindCss,
                (string)$customCss
            );

            $processedContent = $this->processInArea($area, $template, $variables);

            $this->appEmulation->stopEnvironmentEmulation();
            $emulationStarted = false;

            return $processedContent;
        } catch (\Exception $e) {
            // The template's own errors never arrive here: Magento's template filter writes them into
            // the rendered text. What does is a failure of the shop underneath, whose text names its
            // database, files and classes, so it goes to the log and the caller learns only that the
            // email could not be rendered, never something it could show or send as the email.
            $this->logger->error('Template rendering failed: ' . $e->getMessage(), [
                'exception' => $e,
            ]);

            throw new RenderingFailedException(
                __('This email could not be rendered. See the log for details.'),
                $e
            );
        } finally {
            if ($emulationStarted) {
                $this->appEmulation->stopEnvironmentEmulation();
            }

            $this->editorContextFlag->disable();
        }
    }

    /**
     * @inheritDoc
     */
    public function renderPlain(
        string $text,
        array $variables,
        int $storeId,
        ?string $templateIdentifier = null
    ): string {
        $emulationStarted = false;

        try {
            $area = $templateIdentifier !== null
                ? $this->areaResolver->resolve($templateIdentifier)
                : 'frontend';

            $storeId = $this->emailStoreResolver->resolve($storeId);

            $this->appEmulation->startEnvironmentEmulation($storeId, $area, true);
            $emulationStarted = true;

            $template = $this->templateFactory->create();
            $template->setTemplateType(Template::TYPE_TEXT);
            $template->setTemplateText($text);

            $result = $this->processInArea($area, $template, $variables);

            $this->appEmulation->stopEnvironmentEmulation();
            $emulationStarted = false;

            return $result;
        } catch (\Exception $e) {
            $this->logger->error('Plain text rendering failed: ' . $e->getMessage(), [
                'exception' => $e,
            ]);

            throw new RenderingFailedException(
                __('This email could not be rendered. See the log for details.'),
                $e
            );
        } finally {
            if ($emulationStarted) {
                $this->appEmulation->stopEnvironmentEmulation();
            }
        }
    }

    /**
     * Process a template's directives with the given area's design loaded
     *
     * @param string $area
     * @param Template $template
     * @param array<string,mixed> $variables
     * @return string
     * @throws \Exception When processing fails or yields no text
     */
    private function processInArea(string $area, Template $template, array $variables): string
    {
        $processed = $this->appState->emulateAreaCode(
            $area,
            static fn (): string => $template->getProcessedTemplate($variables)
        );

        if (!is_string($processed)) {
            throw new \UnexpectedValueException('Template processing returned no text.');
        }

        return $processed;
    }

    /**
     * Resolve the application area based on template content heuristics
     *
     * @param string $content
     * @return string
     */
    private function resolveAreaForContent(string $content): string
    {
        if (str_contains($content, 'adminhtml') || str_contains($content, 'backend')) {
            return 'adminhtml';
        }

        return 'frontend';
    }
}
