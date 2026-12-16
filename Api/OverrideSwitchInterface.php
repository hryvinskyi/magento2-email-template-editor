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
 * Switches an override on or off
 *
 * The caller names the state it wants rather than asking for the stored one to be turned around: the switch
 * an administrator clicks can show a row that a publication has since replaced, and turning the new row's
 * state around would undo what they asked for.
 *
 * Switching is an edit, like changing an override's schedule: the override records its author as its last
 * editor. It changes the flag and nothing else, so an edit stored while the switch waits stays as it was stored.
 *
 * @api
 */
interface OverrideSwitchInterface
{
    /**
     * Put an override in the state asked for
     *
     * @param int $overrideId Override to switch
     * @param bool|null $active The state wanted; null turns the stored state around, for a caller that cannot
     *        name the state it wants
     * @param array{id:int|null,name:string}|null $author Account making the change, recorded as the
     *        override's last editor: an administrator by their admin id and username, an account that is no
     *        administrator by its name with id null; null records no author
     * @return bool The state the override is stored in
     * @throws NoSuchEntityException When the override does not exist
     * @throws CouldNotSaveException When the switched override cannot be stored
     */
    public function switchTo(int $overrideId, ?bool $active, ?array $author): bool;
}
