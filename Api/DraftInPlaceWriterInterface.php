<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Api;

use Hryvinskyi\EmailTemplateEditor\Exception\DraftNotWritableException;
use Magento\Framework\Exception\CouldNotSaveException;

/**
 * Writes an edit into one named draft, and nowhere else
 *
 * The write runs under the same transaction and scope locks as any draft save. When the named row
 * is no longer a draft of the template in exactly the given store view (an administrator published,
 * scheduled or deleted it meanwhile), the write is refused and nothing is stored: the edit is never
 * redirected into the store view's working draft, where it would overwrite someone else's work. A caller
 * may also require that nobody but the author edited the draft last, and is refused, with nothing
 * stored, when someone else did.
 *
 * A refusal is a DraftNotWritableException: the draft is no longer the caller's to write. A write that
 * fails while it is stored is not a refusal and is never reported as one; it reaches the caller as the
 * storage reported it.
 *
 * @api
 */
interface DraftInPlaceWriterInterface
{
    /**
     * Write the content and fields into the named draft
     *
     * @param string $templateIdentifier Template the draft must belong to
     * @param int $storeId Store view the draft must belong to; a draft of All Store Views is not a
     *        draft of a store view
     * @param int $draftId Draft to write into
     * @param string $templateContent Template body; never empty
     * @param array<string,string> $fields Other fields to write, keyed by the column names
     *        TemplateOverrideInterface declares; an absent field keeps its value, an empty one clears
     *        it where the field permits it, and a draft name is never removed
     * @param array{id:int|null,name:string}|null $author Account making the change, recorded as the
     *        draft's last editor (its creator stays as it is): an administrator by their admin id and
     *        username, an account that is no administrator (an integration) by its name with id null;
     *        null records no author
     * @param bool $onlyIfLastEditedByAuthor Whether the write is made only while the draft's last editor is
     *        this author, as DraftLastEditorInterface decides it: the same admin id (null included) and the
     *        same name. The last editor is read from the row under the locks, so an edit someone else saved
     *        since the caller read the draft is seen and kept. A null author matches only a draft that records
     *        no last editor
     * @return int The draft's id
     * @throws DraftNotWritableException When the row is no longer a draft of that template and store view,
     *         or when the last editor is required to be the author and is not; nothing is stored
     * @throws CouldNotSaveException When the write fails while the draft is stored; the transaction is
     *         rolled back
     */
    public function writeInto(
        string $templateIdentifier,
        int $storeId,
        int $draftId,
        string $templateContent,
        array $fields,
        ?array $author,
        bool $onlyIfLastEditedByAuthor = false
    ): int;
}
