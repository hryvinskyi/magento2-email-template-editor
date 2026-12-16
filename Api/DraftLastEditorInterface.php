<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Api;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;

/**
 * Decides whether an author is the last editor a draft records
 *
 * This is the one rule the editor applies when a write must be made only while the author is still the draft's last
 * editor (DraftInPlaceWriterInterface::writeInto() with its last argument true). A caller that chooses a draft by the
 * same condition before it writes asks this rule too, so that the choice and the write under the editor's lock never
 * disagree.
 *
 * @api
 */
interface DraftLastEditorInterface
{
    /**
     * Whether the draft records this author as its last editor
     *
     * The admin id (null included) and the name must both equal the author's. A null author is the last editor only of
     * a draft that records neither an id nor a name.
     *
     * @param \Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface $draft
     * @param array{id:int|null,name:string}|null $author An administrator by admin id and the name a save recorded,
     *        an account that is no administrator by its name with id null, or null for no author
     * @return bool
     */
    public function isLastEditedBy(TemplateOverrideInterface $draft, ?array $author): bool;
}
