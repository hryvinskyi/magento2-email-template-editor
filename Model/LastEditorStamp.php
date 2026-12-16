<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Magento\Framework\Stdlib\DateTime\DateTime;

class LastEditorStamp implements LastEditorStampInterface
{
    /**
     * @param DateTime $dateTime
     */
    public function __construct(private readonly DateTime $dateTime)
    {
    }

    /**
     * @inheritDoc
     */
    public function stamp(TemplateOverrideInterface $override, ?array $author): void
    {
        if ($author !== null) {
            $override->setLastEditedByUserId($author['id']);
            $override->setLastEditedByUsername($author['name']);
        }

        $override->setLastEditedAt($this->dateTime->gmtDate('Y-m-d H:i:s'));
    }

    /**
     * @inheritDoc
     */
    public function stampNew(TemplateOverrideInterface $override, ?array $author): void
    {
        if ($author !== null) {
            $override->setCreatedByUserId($author['id']);
            $override->setCreatedByUsername($author['name']);
        }

        $this->stamp($override, $author);
    }
}
