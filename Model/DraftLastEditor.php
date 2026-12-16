<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\DraftLastEditorInterface;

class DraftLastEditor implements DraftLastEditorInterface
{
    /**
     * @inheritDoc
     */
    public function isLastEditedBy(TemplateOverrideInterface $draft, ?array $author): bool
    {
        return $draft->getLastEditedByUserId() === ($author === null ? null : $author['id'])
            && $draft->getLastEditedByUsername() === ($author === null ? null : $author['name']);
    }
}
