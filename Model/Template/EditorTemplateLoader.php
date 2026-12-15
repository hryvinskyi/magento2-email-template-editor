<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Template;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\LegacyTemplateRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateAreaResolverInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Editor\EditorPublicationResolverInterface;
use Psr\Log\LoggerInterface;

/**
 * Chooses what the editor opens for one template: its default, the override on screen, its drafts
 * and its publication
 *
 * The answer is built from those rows by the payload builder.
 */
class EditorTemplateLoader implements EditorTemplateLoaderInterface
{
    /**
     * @param EditorPayloadBuilderInterface $payload
     * @param DefaultTemplateReaderInterface $defaultTemplate
     * @param TemplateOverrideRepositoryInterface $overrideRepository
     * @param TemplateAreaResolverInterface $areaResolver
     * @param LegacyTemplateRepositoryInterface $legacyRepository
     * @param EditorPublicationResolverInterface $editorPublication
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly EditorPayloadBuilderInterface $payload,
        private readonly DefaultTemplateReaderInterface $defaultTemplate,
        private readonly TemplateOverrideRepositoryInterface $overrideRepository,
        private readonly TemplateAreaResolverInterface $areaResolver,
        private readonly LegacyTemplateRepositoryInterface $legacyRepository,
        private readonly EditorPublicationResolverInterface $editorPublication,
        private readonly LoggerInterface $logger
    ) {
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
        $area = $this->areaResolver->resolve($identifier);
        $defaultData = $this->defaultTemplate->read($identifier, $storeId, $area);
        $drafts = $this->getDraftsWithFallback($identifier, $storeId);
        $workingDraft = $this->getWorkingDraftWithFallback($identifier, $storeId);
        $published = $this->editorPublication->resolve($identifier, $storeId);

        if ($defaultOnly) {
            return $this->payload->forDefault(
                $identifier,
                $area,
                $storeId,
                $defaultData,
                $published,
                $workingDraft !== null,
                $drafts
            );
        }

        $activeOverride = null;

        if ($overrideEntityId !== null) {
            $activeOverride = $this->openedOverride($identifier, $overrideEntityId);
        }

        $activeOverride ??= $workingDraft;

        if ($activeOverride !== null
            && $activeOverride->getStatus() === TemplateOverrideInterface::STATUS_PUBLISHED
        ) {
            $published = $activeOverride;
        }

        $activeOverride ??= $published;

        // No managed override exists yet for this identifier+scope: when a legacy
        // email_template id was supplied, seed the editor from that row's content.
        // Saving the seeded edit creates a managed override via the existing
        // SaveDraft / Publish flow.
        if ($activeOverride === null && $legacyId !== null) {
            $legacyRow = $this->legacyRepository->getById($legacyId);
            if ($legacyRow !== null) {
                $bindings = $this->legacyRepository->getScopeBindings($legacyId);

                return $this->payload->forLegacySeed(
                    $identifier,
                    $area,
                    $defaultData,
                    $drafts,
                    $published,
                    $legacyRow,
                    $legacyId,
                    !empty($bindings) ? (int)$bindings[0] : 0
                );
            }
        }

        return $this->payload->forOverride(
            $identifier,
            $area,
            $storeId,
            $defaultData,
            $activeOverride,
            $published,
            $workingDraft !== null,
            $drafts
        );
    }

    /**
     * Resolve the effective store scopes for override lookup
     *
     * Prefers the specific store and falls back to the default scope (store 0 = all
     * store views), mirroring how overrides are matched at send time. This ensures a
     * store-0 ("All Store Views") override is shown when a specific store is selected.
     *
     * @param int $storeId
     * @return int[]
     */
    private function getStoreScopes(int $storeId): array
    {
        return $storeId !== 0 ? [$storeId, 0] : [0];
    }

    /**
     * The override opened by its id, when it is one of the opened template's rows
     *
     * A row of another template is refused as a missing row is: the editor shows and saves the
     * opened template's own rows only, and a copy made for a theme is a template of its own.
     *
     * @param string $identifier
     * @param int $entityId
     * @return TemplateOverrideInterface|null
     */
    private function openedOverride(string $identifier, int $entityId): ?TemplateOverrideInterface
    {
        try {
            $override = $this->overrideRepository->getById($entityId);
        } catch (\Exception $e) {
            $this->logger->error('Failed to load override by ID: ' . $e->getMessage());

            return null;
        }

        if ($override->getTemplateIdentifier() !== $identifier) {
            $this->logger->error(
                'Override ' . $entityId . ' belongs to another template than ' . $identifier . '.'
            );

            return null;
        }

        return $override;
    }

    /**
     * Get the newest active draft for a store, including the default scope if needed
     *
     * @param string $identifier
     * @param int $storeId
     * @return TemplateOverrideInterface|null
     */
    private function getWorkingDraftWithFallback(string $identifier, int $storeId): ?TemplateOverrideInterface
    {
        foreach ($this->getStoreScopes($storeId) as $scopeId) {
            $draft = $this->overrideRepository->getDraft($identifier, $scopeId);
            if ($draft !== null) {
                return $draft;
            }
        }

        return null;
    }

    /**
     * Get drafts for a store, falling back to the default scope when none exist
     *
     * @param string $identifier
     * @param int $storeId
     * @return TemplateOverrideInterface[]
     */
    private function getDraftsWithFallback(string $identifier, int $storeId): array
    {
        foreach ($this->getStoreScopes($storeId) as $scopeId) {
            $drafts = $this->overrideRepository->getDrafts($identifier, $scopeId);
            if (!empty($drafts)) {
                return $drafts;
            }
        }

        return [];
    }
}
