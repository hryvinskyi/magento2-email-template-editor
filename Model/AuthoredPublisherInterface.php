<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Magento\Framework\Exception\LocalizedException;

/**
 * Publishes an override under the author its caller names
 */
interface AuthoredPublisherInterface
{
    /**
     * Publish an override, recording the given author on its version and as its last editor
     *
     * The rules are those of a publication through the published contract; only the author comes from the caller.
     *
     * @param int $overrideId
     * @param string|null $versionComment
     * @param array{id:int,name:string}|null $author The administrator by admin id and username; null records none,
     *        and the override keeps the last editor it has
     * @return int The published override's id
     * @throws LocalizedException
     */
    public function publishAs(int $overrideId, ?string $versionComment, ?array $author): int;
}
