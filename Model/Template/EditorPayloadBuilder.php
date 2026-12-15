<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Template;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Schedule\PublicationWindowInterface;
use Magento\Email\Model\BackendTemplate;

/**
 * Builds the editor's answer for one template from the rows already chosen for it
 *
 * It reads no override rows: which override is on screen, which is published and which drafts
 * exist are decided before it is called. The answer's window verdict judges the dates it carries
 * on the selected store view's clock, so the editor never judges saved dates on the browser's.
 */
class EditorPayloadBuilder implements EditorPayloadBuilderInterface
{
    use ReadsTemplateText;

    /**
     * @param TemplateCatalogueInterface $catalogue
     * @param PublicationWindowInterface $window
     */
    public function __construct(
        private readonly TemplateCatalogueInterface $catalogue,
        private readonly PublicationWindowInterface $window
    ) {
    }

    /**
     * @inheritDoc
     */
    public function forDefault(
        string $identifier,
        string $area,
        int $storeId,
        array $defaultData,
        ?TemplateOverrideInterface $published,
        bool $hasDraft,
        array $drafts
    ): array {
        return $this->buildBasePayload(
            $identifier,
            $area,
            $defaultData,
            $defaultData['content'],
            $defaultData['subject'],
            ''
        ) + [
            'entity_id' => null,
            'store_id' => $storeId,
            'tailwind_css' => '',
            'is_override' => false,
            'is_legacy_seed' => false,
            'legacy_id' => null,
            'legacy_label' => '',
            'status' => '',
            'has_published' => $published !== null,
            'has_draft' => $hasDraft,
            'published' => $published !== null ? $this->buildOverrideData($published) : null,
            'draft' => null,
            'drafts' => array_map([$this, 'buildOverrideData'], $drafts),
            'active_from' => '',
            'active_to' => '',
            'window' => null,
            'window_now' => null,
            'sample_provider_code' => '',
            'custom_variables' => '',
        ];
    }

    /**
     * @inheritDoc
     */
    public function forLegacySeed(
        string $identifier,
        string $area,
        array $defaultData,
        array $drafts,
        ?TemplateOverrideInterface $published,
        BackendTemplate $legacyRow,
        int $legacyId,
        int $storeId
    ): array {
        $content = $this->text($legacyRow->getTemplateText()) ?? '';
        $subject = $this->text($legacyRow->getTemplateSubject()) ?? '';
        $customCss = $this->text($legacyRow->getTemplateStyles()) ?? '';

        return $this->buildBasePayload(
            $identifier,
            $area,
            $defaultData,
            $content,
            $subject,
            $customCss
        ) + [
            'entity_id' => null,
            'store_id' => $storeId,
            'tailwind_css' => '',
            'is_override' => true,
            'is_legacy_seed' => true,
            'legacy_id' => $legacyId,
            'legacy_label' => $this->text($legacyRow->getTemplateCode()) ?? '',
            'status' => '',
            'has_published' => $published !== null,
            'has_draft' => false,
            'published' => $published !== null ? $this->buildOverrideData($published) : null,
            'draft' => null,
            'drafts' => array_map([$this, 'buildOverrideData'], $drafts),
            'active_from' => '',
            'active_to' => '',
            'window' => null,
            'window_now' => null,
            'sample_provider_code' => '',
            'custom_variables' => '',
        ];
    }

    /**
     * @inheritDoc
     */
    public function forOverride(
        string $identifier,
        string $area,
        int $storeId,
        array $defaultData,
        ?TemplateOverrideInterface $onScreen,
        ?TemplateOverrideInterface $published,
        bool $hasDraft,
        array $drafts
    ): array {
        $isActiveDraft = $onScreen !== null
            && $onScreen->getStatus() === TemplateOverrideInterface::STATUS_DRAFT;
        $isActivePublished = $onScreen !== null
            && $onScreen->getStatus() === TemplateOverrideInterface::STATUS_PUBLISHED;

        $scheduleSource = $isActivePublished ? $onScreen : $published;

        return [
            'identifier' => $identifier,
            'label' => $this->catalogue->getLabel($identifier),
            'module' => $this->catalogue->getModuleName($identifier),
            'area' => $area,
            'entity_id' => $onScreen !== null ? $onScreen->getEntityId() : null,
            'store_id' => $onScreen !== null ? (int)$onScreen->getStoreId() : $storeId,
            'default_content' => $defaultData['content'],
            'default_subject' => $defaultData['subject'],
            'default_styles' => $defaultData['styles'],
            'content' => $onScreen !== null && $onScreen->getTemplateContent() !== null
                ? $onScreen->getTemplateContent()
                : $defaultData['content'],
            'subject' => $onScreen !== null && $onScreen->getTemplateSubject() !== null
                ? $onScreen->getTemplateSubject()
                : $defaultData['subject'],
            'custom_css' => $onScreen !== null ? ($onScreen->getCustomCss() ?? '') : '',
            'tailwind_css' => $onScreen !== null ? ($onScreen->getTailwindCss() ?? '') : '',
            'variables' => $defaultData['variables'],
            'type' => $defaultData['type'],
            'is_override' => $onScreen !== null,
            'is_legacy_seed' => false,
            'legacy_id' => null,
            'legacy_label' => '',
            'status' => $onScreen !== null ? $onScreen->getStatus() : '',
            'has_published' => $published !== null,
            'has_draft' => $hasDraft,
            'published' => $published !== null ? $this->buildOverrideData($published) : null,
            'draft' => $isActiveDraft ? $this->buildOverrideData($onScreen) : null,
            'drafts' => array_map([$this, 'buildOverrideData'], $drafts),
            'active_from' => $scheduleSource !== null ? ($scheduleSource->getActiveFrom() ?? '') : '',
            'active_to' => $scheduleSource !== null ? ($scheduleSource->getActiveTo() ?? '') : '',
            'window' => $scheduleSource !== null
                ? $this->window->judge($scheduleSource->getActiveFrom(), $scheduleSource->getActiveTo(), $storeId)
                : null,
            'window_now' => $this->window->now($storeId),
            'sample_provider_code' => $onScreen !== null ? ($onScreen->getSampleProviderCode() ?? '') : '',
            'custom_variables' => $onScreen !== null ? ($onScreen->getCustomVariables() ?? '') : '',
        ];
    }

    /**
     * Build the immutable identifier/label/area/default block shared by every payload
     *
     * @param string $identifier
     * @param string $area
     * @param array{content:string,subject:string,styles:string,variables:string,type:int} $defaultData
     * @param string $content
     * @param string $subject
     * @param string $customCss
     * @return array<string, mixed>
     */
    private function buildBasePayload(
        string $identifier,
        string $area,
        array $defaultData,
        string $content,
        string $subject,
        string $customCss
    ): array {
        return [
            'identifier' => $identifier,
            'label' => $this->catalogue->getLabel($identifier),
            'module' => $this->catalogue->getModuleName($identifier),
            'area' => $area,
            'default_content' => $defaultData['content'],
            'default_subject' => $defaultData['subject'],
            'default_styles' => $defaultData['styles'],
            'content' => $content,
            'subject' => $subject,
            'custom_css' => $customCss,
            'variables' => $defaultData['variables'],
            'type' => $defaultData['type'],
        ];
    }

    /**
     * Build a structured data array from a template override entity
     *
     * @param TemplateOverrideInterface $override
     * @return array<string, mixed>
     */
    private function buildOverrideData(TemplateOverrideInterface $override): array
    {
        return [
            'entity_id' => $override->getEntityId(),
            'template_identifier' => $override->getTemplateIdentifier(),
            'template_content' => $override->getTemplateContent(),
            'template_subject' => $override->getTemplateSubject(),
            'custom_css' => $override->getCustomCss(),
            'tailwind_css' => $override->getTailwindCss(),
            'theme_id' => $override->getThemeId(),
            'store_id' => $override->getStoreId(),
            'status' => $override->getStatus(),
            'draft_name' => $override->getDraftName(),
            'active_from' => $override->getActiveFrom(),
            'active_to' => $override->getActiveTo(),
            'created_at' => $override->getCreatedAt(),
            'updated_at' => $override->getUpdatedAt(),
            'created_by_username' => $override->getCreatedByUsername(),
            'last_edited_by' => $override->getLastEditedByUsername(),
            'is_active' => $override->getIsActive(),
            'sample_provider_code' => $override->getSampleProviderCode(),
            'custom_variables' => $override->getCustomVariables(),
        ];
    }
}
