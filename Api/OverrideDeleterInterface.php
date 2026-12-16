<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Api;

use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;

/**
 * Deletes an override only while it is still what the person deleting it saw
 *
 * The override is read once no other write of its template and store view can run, and is deleted in the same
 * transaction. A publication turns a draft into the published override in place, so an override is deleted only
 * while its status is still the one the caller saw; a draft published since then is refused rather than
 * taking the live content with it.
 *
 * @api
 */
interface OverrideDeleterInterface
{
    /**
     * Delete an override whose status is still the one the caller saw
     *
     * @param int $overrideId
     * @param string $expectedStatus The status the caller saw the override in
     * @return void
     * @throws LocalizedException When the override is gone or its status changed; nothing is deleted then
     * @throws CouldNotDeleteException When the override cannot be deleted
     */
    public function delete(int $overrideId, string $expectedStatus): void;

    /**
     * Delete the working draft of a template in a store view
     *
     * @param string $templateIdentifier
     * @param int $storeId
     * @return void
     * @throws NoSuchEntityException When the template has no working draft in the store view
     * @throws CouldNotDeleteException When the draft cannot be deleted
     */
    public function deleteWorkingDraft(string $templateIdentifier, int $storeId): void;
}
