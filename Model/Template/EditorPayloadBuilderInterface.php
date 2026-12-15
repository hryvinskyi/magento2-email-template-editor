<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Template;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Magento\Email\Model\BackendTemplate;

/**
 * Builds the editor's answer for one template from the rows already chosen for it
 */
interface EditorPayloadBuilderInterface
{
    /**
     * The answer that shows the template's default, with no override on screen
     *
     * @param string $identifier
     * @param string $area
     * @param int $storeId
     * @param array{content:string,subject:string,styles:string,variables:string,type:int} $defaultData
     * @param TemplateOverrideInterface|null $published The template's published version
     * @param bool $hasDraft Whether a working draft exists
     * @param TemplateOverrideInterface[] $drafts
     * @return array<string, mixed>
     */
    public function forDefault(
        string $identifier,
        string $area,
        int $storeId,
        array $defaultData,
        ?TemplateOverrideInterface $published,
        bool $hasDraft,
        array $drafts
    ): array;

    /**
     * The answer that seeds the editor from a legacy email template
     *
     * @param string $identifier
     * @param string $area
     * @param array{content:string,subject:string,styles:string,variables:string,type:int} $defaultData
     * @param TemplateOverrideInterface[] $drafts
     * @param TemplateOverrideInterface|null $published The template's published version
     * @param BackendTemplate $legacyRow
     * @param int $legacyId
     * @param int $storeId Store scope the seeded edit is saved in
     * @return array<string, mixed>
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
    ): array;

    /**
     * The answer that puts an override on screen, or the default when there is none
     *
     * Its window is the verdict for the dates it carries — the published version's over a draft —
     * on the store view's clock: one of PublicationWindowInterface's verdicts, or null. Its
     * window_now is the time on that clock the verdict was judged at.
     *
     * @param string $identifier
     * @param string $area
     * @param int $storeId
     * @param array{content:string,subject:string,styles:string,variables:string,type:int} $defaultData
     * @param TemplateOverrideInterface|null $onScreen The override on screen
     * @param TemplateOverrideInterface|null $published The template's published version
     * @param bool $hasDraft Whether a working draft exists
     * @param TemplateOverrideInterface[] $drafts
     * @return array<string, mixed>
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
    ): array;
}
