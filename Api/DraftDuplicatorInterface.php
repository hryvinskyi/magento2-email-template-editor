<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Api;

use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;

/**
 * Makes a new draft that copies an override
 *
 * The copy is a draft of the same template and store view, holding the override's body, subject, styles and
 * theme as they stand once no other write of that template and store view can run. It is named after the
 * override as its copy, and records its author as the one who made it and as its last editor.
 *
 * @api
 */
interface DraftDuplicatorInterface
{
    /**
     * Copy an override into a new draft
     *
     * @param int $overrideId Override to copy
     * @param array{id:int|null,name:string}|null $author Account making the copy, recorded as its creator and
     *        last editor: an administrator by their admin id and username, an account that is no administrator
     *        by its name with id null; null records no author
     * @return int Id of the new draft
     * @throws NoSuchEntityException When the override does not exist
     * @throws CouldNotSaveException When the copy cannot be stored
     */
    public function duplicate(int $overrideId, ?array $author): int;
}
