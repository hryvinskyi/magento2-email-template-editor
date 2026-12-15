<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Editor;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\LivePublicationResolverInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Schedule\PublicationWindowInterface;

/**
 * The opened template's own live publication, or one an administrator switched off
 *
 * Only rows of the opened identifier count: a copy of the template made for a theme is a template
 * of its own. The live row is ranked by the sending path's rule, asked for this identifier alone.
 * Only when nothing is live does a switched-off publication take its place, the newest one of the
 * store view and then of All Store Views, because switching it back on is the one thing the
 * administrator can still do with it. A row whose window starts later or has ended is neither.
 * Windows are read on the store view's clock, as its emails are.
 */
class EditorPublicationResolver implements EditorPublicationResolverInterface
{
    /**
     * @param LivePublicationResolverInterface $livePublication
     * @param TemplateOverrideRepositoryInterface $overrideRepository
     * @param PublicationWindowInterface $window
     */
    public function __construct(
        private readonly LivePublicationResolverInterface $livePublication,
        private readonly TemplateOverrideRepositoryInterface $overrideRepository,
        private readonly PublicationWindowInterface $window
    ) {
    }

    /**
     * @inheritDoc
     */
    public function resolve(string $templateIdentifier, int $storeId): ?TemplateOverrideInterface
    {
        return $this->livePublication->resolve($templateIdentifier, $storeId, null)
            ?? $this->newestSwitchedOff($templateIdentifier, $storeId);
    }

    /**
     * The newest switched-off publication of the store view, else of All Store Views
     *
     * @param string $templateIdentifier
     * @param int $storeId
     * @return TemplateOverrideInterface|null
     */
    private function newestSwitchedOff(string $templateIdentifier, int $storeId): ?TemplateOverrideInterface
    {
        foreach (array_unique([$storeId, 0]) as $scopeId) {
            $newest = null;

            foreach ($this->overrideRepository->getPublishedList($templateIdentifier, $scopeId) as $publication) {
                $window = $this->window->judge(
                    $publication->getActiveFrom(),
                    $publication->getActiveTo(),
                    $storeId
                );

                if (!$publication->getIsActive()
                    && ($window === null || $window === PublicationWindowInterface::OPEN)
                    && ($newest === null || (int)$publication->getEntityId() > (int)$newest->getEntityId())
                ) {
                    $newest = $publication;
                }
            }

            if ($newest !== null) {
                return $newest;
            }
        }

        return null;
    }
}
