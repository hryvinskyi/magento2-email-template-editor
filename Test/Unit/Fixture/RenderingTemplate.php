<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Fixture;

use Magento\Email\Model\Template;

/** Makes the template's dynamic setters available to PHPUnit's mock generator. */
class RenderingTemplate extends Template
{
    public function setTemplateText(string $text): self
    {
        return $this->setData('template_text', $text);
    }

    public function setTemplateStyles(string $styles): self
    {
        return $this->setData('template_styles', $styles);
    }
}
