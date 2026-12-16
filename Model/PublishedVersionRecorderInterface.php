<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\LocalizedException;

/**
 * Records the version a publication puts live
 */
interface PublishedVersionRecorderInterface
{
    /**
     * Store the override's content as the next version of its template and store, under the given author
     *
     * The caller holds the lock of the template and store, so that no two publications count the same
     * version number.
     *
     * @param TemplateOverrideInterface $override
     * @param string|null $versionComment
     * @param array{id:int,name:string}|null $author The administrator by admin id and username; null records none
     * @return void
     * @throws CouldNotSaveException When the version cannot be stored; the publication must fail with it
     * @throws LocalizedException When the override names no email template
     */
    public function record(TemplateOverrideInterface $override, ?string $versionComment, ?array $author): void;
}
