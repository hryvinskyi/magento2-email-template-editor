<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\LivePublicationResolverInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Schedule\PublicationWindowInterface;

/**
 * Ranks every published candidate of a template in one lookup
 *
 * Every candidate for every combination of identifier and store scope is fetched at once and
 * ranked here, because ranking the rows costs nothing next to asking the database once per rung.
 *
 * Identifier priority: the theme-specific id ("<templateId>/<themeCode>") first, then the bare id.
 * This lets an override created against the active theme apply even when the template is pulled
 * in by its base id, e.g. a header included via
 * {{template config_path="design/email/header_template"}} on a themed store view.
 *
 * Store priority: the specific store first, then the default scope (0 = all store views).
 * Window priority: an active override whose availability window is open now first — a window
 * left open at one end counts, from or until the bound it does carry — then an override that
 * carries no window at all.
 */
class LivePublicationResolver implements LivePublicationResolverInterface
{
    /**
     * @param TemplateOverrideRepositoryInterface $overrideRepository
     * @param PublicationWindowInterface $window
     */
    public function __construct(
        private readonly TemplateOverrideRepositoryInterface $overrideRepository,
        private readonly PublicationWindowInterface $window
    ) {
    }

    /**
     * @inheritDoc
     */
    public function resolve(string $templateId, int $storeId, ?string $themeCode = null): ?TemplateOverrideInterface
    {
        $identifiers = [];
        if ($themeCode !== null && $themeCode !== '' && !str_contains($templateId, '/')) {
            $identifiers[] = $templateId . '/' . $themeCode;
        }
        $identifiers[] = $templateId;

        $storeIds = [$storeId];
        if ($storeId !== 0) {
            $storeIds[] = 0;
        }

        $candidates = $this->overrideRepository->getOverridesForIdentifiers(
            $identifiers,
            $storeIds,
            [TemplateOverrideInterface::STATUS_PUBLISHED]
        );

        return $this->pickHighestPriority($candidates, $identifiers, $storeIds, $storeId);
    }

    /**
     * Rank the fetched candidates and return the winner
     *
     * The availability window is the outermost dimension, so a candidate whose window is open
     * right now outranks every undated one regardless of identifier or store — a bare,
     * default-scope windowed override beats a themed, store-specific undated one. Identifier comes
     * next, store last.
     *
     * @param array<string,TemplateOverrideInterface[]> $candidates Rows grouped by identifier
     * @param string[] $identifiers Identifiers in descending priority
     * @param int[] $storeIds Store scopes in descending priority
     * @param int $storeId Store view whose clock judges the windows: its emails are sent under its emulation
     * @return TemplateOverrideInterface|null
     */
    private function pickHighestPriority(
        array $candidates,
        array $identifiers,
        array $storeIds,
        int $storeId
    ): ?TemplateOverrideInterface {
        // A row carrying no dates is judged null and a dated one never is, so the two rungs are
        // disjoint and no row is claimed by both.
        $windows = [
            fn (TemplateOverrideInterface $o): bool =>
                $this->windowOf($o, $storeId) === PublicationWindowInterface::OPEN,
            fn (TemplateOverrideInterface $o): bool => $this->windowOf($o, $storeId) === null,
        ];

        foreach ($windows as $matchesWindow) {
            foreach ($identifiers as $identifier) {
                foreach ($storeIds as $scopeId) {
                    $winner = $this->lowestIdMatching($candidates[$identifier] ?? [], $scopeId, $matchesWindow);

                    if ($winner !== null) {
                        return $winner;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Pick the lowest-id row of one scope that satisfies a window test
     *
     * The single place where a switched-off override is passed over, for every rung of the ladder.
     * Switching an override off means it is not there, so it must not win a rung it cannot then
     * fill: a row that wins and is then discarded further down suppresses the override standing
     * behind it, and an admin who switches off a store-view override gets stock templates instead
     * of the All Store Views one they were expecting to fall back to. Testing it here rather than
     * in each window predicate is what keeps the two rungs from drifting apart on the point.
     *
     * Ascending entity id is the tie-break because that is the order the single-row queries this
     * replaced happened to receive rows in, and one of several equally ranked overrides has
     * always been chosen that way.
     *
     * @param TemplateOverrideInterface[] $candidates
     * @param int $storeId
     * @param callable(TemplateOverrideInterface):bool $matchesWindow
     * @return TemplateOverrideInterface|null
     */
    private function lowestIdMatching(
        array $candidates,
        int $storeId,
        callable $matchesWindow
    ): ?TemplateOverrideInterface {
        $winner = null;

        foreach ($candidates as $candidate) {
            if (!$candidate->getIsActive()
                || $candidate->getStoreId() !== $storeId
                || !$matchesWindow($candidate)
            ) {
                continue;
            }

            if ($winner === null || (int)$candidate->getEntityId() < (int)$winner->getEntityId()) {
                $winner = $candidate;
            }
        }

        return $winner;
    }

    /**
     * Where an override's dates stand on the store view's clock
     *
     * Whether the override is switched on is not asked here. That belongs to the ranking, which
     * applies it to every rung at once.
     *
     * @param TemplateOverrideInterface $override
     * @param int $storeId
     * @return string|null
     */
    private function windowOf(TemplateOverrideInterface $override, int $storeId): ?string
    {
        return $this->window->judge($override->getActiveFrom(), $override->getActiveTo(), $storeId);
    }
}
