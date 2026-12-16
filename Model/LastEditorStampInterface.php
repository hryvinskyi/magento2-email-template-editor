<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;

/**
 * Records on an override who edited it last, and when
 */
interface LastEditorStampInterface
{
    /**
     * Record the author as the override's last editor, at the current time
     *
     * Who created the override is left as it is. Without an author the last editor recorded stays,
     * and only the time of the edit moves.
     *
     * @param TemplateOverrideInterface $override
     * @param array{id:int|null,name:string}|null $author An administrator by admin id and username, an
     *        account that is no administrator by its name with id null, or null for no author
     * @return void
     */
    public function stamp(TemplateOverrideInterface $override, ?array $author): void;

    /**
     * Record the author of an override not stored yet as the one who created it and as its last editor
     *
     * Without an author nobody is recorded as its creator or last editor, and only the time is.
     *
     * @param TemplateOverrideInterface $override
     * @param array{id:int|null,name:string}|null $author An administrator by admin id and username, an
     *        account that is no administrator by its name with id null, or null for no author
     * @return void
     */
    public function stampNew(TemplateOverrideInterface $override, ?array $author): void;
}
