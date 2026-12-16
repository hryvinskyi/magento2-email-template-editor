<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Api;

use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;

/**
 * Gives an override a new name
 *
 * A rename is an edit: the override records its author as its last editor, as every other edit does.
 * It changes the name and nothing else, so an edit stored while the rename waits stays as it was stored.
 *
 * @api
 */
interface DraftRenamerInterface
{
    /**
     * Rename an override
     *
     * @param int $overrideId Override to rename
     * @param string $draftName The new name; a name is never taken away, so an empty one is refused
     * @param array{id:int|null,name:string}|null $author Account making the change, recorded as the
     *        override's last editor: an administrator by their admin id and username, an account that is no
     *        administrator by its name with id null; null records no author
     * @return void
     * @throws LocalizedException When the name is empty
     * @throws NoSuchEntityException When the override does not exist
     * @throws CouldNotSaveException When the renamed override cannot be stored
     */
    public function rename(int $overrideId, string $draftName, ?array $author): void;
}
