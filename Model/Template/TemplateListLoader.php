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
use Magento\Email\Model\BackendTemplate;
use Psr\Log\LoggerInterface;

/**
 * The sidebar's tree: every email template, grouped, with the overrides and legacy rows of each
 */
class TemplateListLoader implements TemplateListLoaderInterface
{
    use ReadsTemplateText;

    /**
     * Entity fields the sidebar summary reads
     *
     * Restricting the select keeps template_content, custom_css and tailwind_css — three
     * MEDIUMTEXT columns the summary never touches — out of a result set that spans every
     * override in the install.
     */
    private const SUMMARY_FIELDS = [
        TemplateOverrideInterface::ENTITY_ID,
        TemplateOverrideInterface::TEMPLATE_IDENTIFIER,
        TemplateOverrideInterface::STORE_ID,
        TemplateOverrideInterface::STATUS,
        TemplateOverrideInterface::DRAFT_NAME,
        TemplateOverrideInterface::VERSION_COMMENT,
        TemplateOverrideInterface::SCHEDULED_AT,
        TemplateOverrideInterface::ACTIVE_FROM,
        TemplateOverrideInterface::ACTIVE_TO,
        TemplateOverrideInterface::CREATED_BY_USERNAME,
        TemplateOverrideInterface::LAST_EDITED_BY_USERNAME,
        TemplateOverrideInterface::CREATED_AT,
        TemplateOverrideInterface::UPDATED_AT,
        TemplateOverrideInterface::IS_ACTIVE,
    ];

    /**
     * Order the sidebar groups override statuses in
     *
     * A status absent from this map is not shown at all, matching the fact that the tree only
     * ever asked for these three.
     *
     * @var array<string, int>
     */
    private const STATUS_ORDER = [
        TemplateOverrideInterface::STATUS_PUBLISHED => 0,
        TemplateOverrideInterface::STATUS_SCHEDULED => 1,
        TemplateOverrideInterface::STATUS_DRAFT => 2,
    ];

    /**
     * @param TemplateCatalogueInterface $catalogue
     * @param TemplateOverrideRepositoryInterface $overrideRepository
     * @param TemplateAreaResolverInterface $areaResolver
     * @param LegacyTemplateRepositoryInterface $legacyRepository
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly TemplateCatalogueInterface $catalogue,
        private readonly TemplateOverrideRepositoryInterface $overrideRepository,
        private readonly TemplateAreaResolverInterface $areaResolver,
        private readonly LegacyTemplateRepositoryInterface $legacyRepository,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritDoc
     */
    public function loadTemplateList(int $storeId = 0): array
    {
        $grouped = [];

        try {
            $templates = $this->catalogue->getTemplates();

            $identifiers = [];
            foreach ($templates as $template) {
                $identifiers[] = (string)$template['value'];
            }

            $scopes = $this->getStoreScopes($storeId);
            $overridesByIdentifier = $this->fetchOverrides($identifiers, $scopes);
            $legacyByOrigCode = $this->fetchLegacyRows($identifiers);

            foreach ($templates as $template) {
                $templateId = (string)$template['value'];
                $label = $template['label'];
                $group = $template['group'] ?? $this->catalogue->deriveGroup($templateId);

                $grouped[$group][] = [
                    'id' => $templateId,
                    'label' => (string)$label,
                    'module' => $this->catalogue->getModuleName($templateId),
                    'area' => $this->areaResolver->resolve($templateId),
                    'overrides' => $this->buildOverridesForTemplate(
                        $scopes,
                        $overridesByIdentifier[$templateId] ?? [],
                        $legacyByOrigCode[$templateId] ?? []
                    ),
                ];
            }

            ksort($grouped);
        } catch (\Exception $e) {
            $this->logger->error('Failed to load available templates: ' . $e->getMessage());
        }

        return $grouped;
    }

    /**
     * Fetch the override rows of every listed template in one repository call
     *
     * A failure here costs the overrides and nothing else: the caller still renders the full
     * template tree with empty override lists, which is what the admin saw when the lookup was
     * per-template and failed. Letting the exception escape instead would empty the sidebar
     * entirely. One call site means one warning per request rather than one per template.
     *
     * @param string[] $identifiers
     * @param int[] $scopes
     * @return array<string, TemplateOverrideInterface[]>
     */
    private function fetchOverrides(array $identifiers, array $scopes): array
    {
        try {
            return $this->overrideRepository->getOverridesForIdentifiers(
                $identifiers,
                $scopes,
                [],
                self::SUMMARY_FIELDS
            );
        } catch (\Exception $e) {
            $this->logger->warning(
                'Failed to load template overrides for store scopes ' . implode(', ', $scopes)
                . '; the sidebar will list templates without them: ' . $e->getMessage()
            );

            return [];
        }
    }

    /**
     * Fetch the legacy email_template rows of every listed template in one repository call
     *
     * Degrades the same way the override fetch does: the tree still renders, without the legacy
     * entries. Only theme-free identifiers can match, since orig_template_code never carries a
     * theme suffix.
     *
     * @param string[] $identifiers
     * @return array<string, BackendTemplate[]>
     */
    private function fetchLegacyRows(array $identifiers): array
    {
        try {
            return $this->legacyRepository->getByOrigCodes($identifiers);
        } catch (\Exception $e) {
            $this->logger->warning(
                'Failed to load legacy email templates; the sidebar will list managed overrides '
                . 'only: ' . $e->getMessage()
            );

            return [];
        }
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
     * Turn one template's fetched rows into its sidebar children
     *
     * Takes the rows already fetched for the whole list rather than querying per template.
     * Managed overrides (draft, published, scheduled) come first, ordered by sortOverrides().
     * Legacy Magento email_template rows whose orig_template_code matches the identifier are
     * appended as a separate "source = legacy" subset. A legacy row is hidden when a managed
     * override already exists for the same identifier in either the requested scope or the
     * default ("All Store Views") scope, since the runtime overlay represents the legacy row
     * through the managed one in that case.
     *
     * @param int[] $scopes
     * @param TemplateOverrideInterface[] $overrideRows
     * @param BackendTemplate[] $legacyRows
     * @return array<int, array<string, mixed>>
     */
    private function buildOverridesForTemplate(array $scopes, array $overrideRows, array $legacyRows): array
    {
        $overrides = [];
        $seenIds = [];

        foreach ($this->sortOverrides($overrideRows, $scopes) as $override) {
            $entityId = (int)$override->getEntityId();
            if (isset($seenIds[$entityId])) {
                continue;
            }

            $seenIds[$entityId] = true;
            $overrides[] = $this->buildOverrideSummary($override);
        }

        try {
            $managedScopes = [];
            foreach ($overrides as $entry) {
                $managedScopes[(int)$entry['store_id']] = true;
            }

            foreach ($legacyRows as $legacyRow) {
                $legacyEntityId = (int)$legacyRow->getId();
                if ($legacyEntityId <= 0) {
                    continue;
                }

                $bindings = $this->legacyRepository->getScopeBindingsForTemplate($legacyRow);
                if ($this->isLegacyCoveredByManaged($bindings, $managedScopes)) {
                    continue;
                }

                $overrides[] = $this->buildLegacyOverrideSummary($legacyRow, $bindings);
            }
        } catch (\Exception $e) {
            $this->logger->warning(
                'Failed to append legacy templates to the sidebar; managed overrides are still '
                . 'listed: ' . $e->getMessage()
            );
        }

        return $overrides;
    }

    /**
     * Put override rows into the order the sidebar has always presented them in
     *
     * The order is a policy of this class, not of the query that fetched the rows: the
     * per-identifier repository lookups it replaces disagreed among themselves, two of them
     * imposing no SQL order at all and simply returning what the composite index handed back.
     *
     * Published rows come first, then scheduled, then draft. Inside a status, the specific store
     * precedes the default scope, in the order the scope list gives. Inside a scope, published and
     * draft rows go by ascending entity id — the index order they arrived in before — while
     * scheduled rows go by ascending schedule date with undated rows first, matching how the
     * database sorts nulls ascending, and fall back to ascending entity id when two dates match.
     * That last tie-break is firmer than the database guaranteed; it makes the tree deterministic
     * rather than changing which rows appear.
     *
     * A row whose status or store scope is outside the requested set is dropped, since the
     * per-status, per-scope lookups could never have returned it.
     *
     * @param TemplateOverrideInterface[] $rows
     * @param int[] $scopes
     * @return TemplateOverrideInterface[]
     */
    private function sortOverrides(array $rows, array $scopes): array
    {
        $scopeOrder = array_flip(array_map('intval', array_values($scopes)));

        $ordered = [];
        foreach ($rows as $row) {
            if (!array_key_exists($row->getStatus(), self::STATUS_ORDER)) {
                continue;
            }

            if (!isset($scopeOrder[(int)$row->getStoreId()])) {
                continue;
            }

            $ordered[] = $row;
        }

        usort(
            $ordered,
            function (TemplateOverrideInterface $left, TemplateOverrideInterface $right) use ($scopeOrder): int {
                $byStatus = self::STATUS_ORDER[$left->getStatus()] <=> self::STATUS_ORDER[$right->getStatus()];
                if ($byStatus !== 0) {
                    return $byStatus;
                }

                $byScope = $scopeOrder[(int)$left->getStoreId()] <=> $scopeOrder[(int)$right->getStoreId()];
                if ($byScope !== 0) {
                    return $byScope;
                }

                if ($left->getStatus() === TemplateOverrideInterface::STATUS_SCHEDULED) {
                    $bySchedule = $this->compareScheduledAt($left->getScheduledAt(), $right->getScheduledAt());
                    if ($bySchedule !== 0) {
                        return $bySchedule;
                    }
                }

                return (int)$left->getEntityId() <=> (int)$right->getEntityId();
            }
        );

        return $ordered;
    }

    /**
     * Compare two schedule dates the way an ascending database sort does, with nulls first
     *
     * @param string|null $left
     * @param string|null $right
     * @return int
     */
    private function compareScheduledAt(?string $left, ?string $right): int
    {
        if ($left === $right) {
            return 0;
        }

        if ($left === null) {
            return -1;
        }

        if ($right === null) {
            return 1;
        }

        return $left <=> $right;
    }

    /**
     * Decide whether existing managed overrides already cover all of a legacy row's bindings
     *
     * A managed override at store 0 covers every binding via the runtime overlay
     * fallback ladder; otherwise each binding is covered only by a managed
     * override that lives at that specific store id.
     *
     * @param int[] $bindings
     * @param array<int,bool> $managedScopes
     * @return bool
     */
    private function isLegacyCoveredByManaged(array $bindings, array $managedScopes): bool
    {
        if (empty($bindings)) {
            // No bindings means the legacy row is dangling — nothing managed can
            // currently cover it. Surface it so the admin can clean it up.
            return false;
        }

        if (isset($managedScopes[0])) {
            return true;
        }

        foreach ($bindings as $storeId) {
            if (!isset($managedScopes[(int)$storeId])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Build a sidebar summary entry for a legacy email_template row
     *
     * @param BackendTemplate $legacyRow
     * @param int[] $storeIds
     * @return array<string, mixed>
     */
    private function buildLegacyOverrideSummary(BackendTemplate $legacyRow, array $storeIds): array
    {
        $primaryStoreId = !empty($storeIds) ? (int)$storeIds[0] : 0;
        $label = $this->text($legacyRow->getTemplateCode()) ?? '';
        if ($label === '') {
            $label = (string)__('Legacy template #%1', $legacyRow->getId());
        }

        $modifiedAt = $this->text($legacyRow->getModifiedAt()) ?? $this->text($legacyRow->getAddedAt()) ?? '';

        return [
            'entity_id' => null,
            'legacy_id' => (int)$legacyRow->getId(),
            'source' => 'legacy',
            'store_id' => $primaryStoreId,
            'store_ids' => array_values(array_map('intval', $storeIds)),
            'label' => $label,
            'version_comment' => null,
            'draft_name' => null,
            'status' => 'legacy',
            'scheduled_at' => null,
            'active_from' => null,
            'active_to' => null,
            'created_by_username' => null,
            'last_edited_by' => null,
            'created_at' => $this->text($legacyRow->getAddedAt()) ?? '',
            'updated_at' => $modifiedAt,
            'is_active' => true,
        ];
    }

    /**
     * Build a short summary of an override for the sidebar tree
     *
     * @param TemplateOverrideInterface $override
     * @return array{
     *     entity_id: int|null,
     *     legacy_id: null,
     *     source: string,
     *     store_id: int,
     *     store_ids: list<int>,
     *     label: string,
     *     version_comment: string|null,
     *     draft_name: string|null,
     *     status: string,
     *     scheduled_at: string|null,
     *     active_from: string|null,
     *     active_to: string|null,
     *     created_by_username: string|null,
     *     last_edited_by: string|null,
     *     created_at: string|null,
     *     updated_at: string|null,
     *     is_active: bool
     * }
     */
    private function buildOverrideSummary(TemplateOverrideInterface $override): array
    {
        $draftName = $override->getDraftName();
        $comment = $override->getVersionComment();
        // The explicit name (set via Rename) takes precedence over the publish
        // comment, so renaming an override is reflected in the tree label.
        $label = $draftName !== null && $draftName !== ''
            ? $draftName
            : ($comment !== null && $comment !== ''
                ? $comment
                : 'Untitled');

        return [
            'entity_id' => $override->getEntityId(),
            'legacy_id' => null,
            'source' => 'managed',
            'store_id' => $override->getStoreId(),
            'store_ids' => [$override->getStoreId()],
            'label' => $label,
            'version_comment' => $comment,
            'draft_name' => $draftName,
            'status' => $override->getStatus(),
            'scheduled_at' => $override->getScheduledAt(),
            'active_from' => $override->getActiveFrom(),
            'active_to' => $override->getActiveTo(),
            'created_by_username' => $override->getCreatedByUsername(),
            'last_edited_by' => $override->getLastEditedByUsername(),
            'created_at' => $override->getCreatedAt(),
            'updated_at' => $override->getUpdatedAt(),
            'is_active' => $override->getIsActive(),
        ];
    }
}
