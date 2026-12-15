<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Hryvinskyi\EmailTemplateEditor\Api\CustomVariableMergerInterface;
use Hryvinskyi\EmailTemplateEditor\Api\EditorContentRendererInterface;
use Hryvinskyi\EmailTemplateEditor\Api\SampleDataProviderPoolInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateRendererInterface;

class EditorContentRenderer implements EditorContentRendererInterface
{
    /**
     * The sample data source that invents its records, whose layout blocks are shown as placeholders
     */
    private const MOCK_PROVIDER_CODE = 'mock';

    /**
     * @param TemplateRendererInterface $templateRenderer
     * @param SampleDataProviderPoolInterface $sampleDataProviderPool
     * @param CustomVariableMergerInterface $customVariableMerger
     */
    public function __construct(
        private readonly TemplateRendererInterface $templateRenderer,
        private readonly SampleDataProviderPoolInterface $sampleDataProviderPool,
        private readonly CustomVariableMergerInterface $customVariableMerger
    ) {
    }

    /**
     * @inheritDoc
     */
    public function render(
        string $templateIdentifier,
        int $storeId,
        string $content,
        string $subject,
        array $sampleData,
        array $styles
    ): array {
        $providerCode = $sampleData['provider_code'];
        $variables = $this->customVariableMerger->merge(
            $this->sampleDataProviderPool->getProvider($providerCode)->getVariables(
                $templateIdentifier,
                $storeId,
                $sampleData['entity_id']
            ),
            $sampleData['custom_variables']
        );

        $body = $this->templateRenderer->render(
            $content,
            $variables,
            $storeId,
            $styles['custom_css'],
            $styles['tailwind_css'],
            $templateIdentifier !== '' ? $templateIdentifier : null,
            $providerCode === self::MOCK_PROVIDER_CODE,
            $styles['theme_css']
        );

        return [
            'body' => $body,
            'subject' => $subject !== ''
                ? $this->templateRenderer->renderPlain($subject, $variables, $storeId, $templateIdentifier)
                : '',
        ];
    }
}
