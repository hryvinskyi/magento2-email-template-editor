<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml;

use Magento\Framework\Phrase;

/**
 * Words a failed editor request for the administrator who sent it
 */
interface FailureWordingInterface
{
    /**
     * What to tell the administrator about a failure
     *
     * A refusal worded for the administrator is passed on as it is, and so is a repository's failure
     * to save or delete, which the repository has logged already. Any other failure, one of the file
     * system included, is logged, and the administrator is told what was asked for did not happen.
     *
     * @param \Throwable $failure
     * @param Phrase $whatFailed Said when the failure's own text is not for the administrator
     * @return string
     */
    public function explain(\Throwable $failure, Phrase $whatFailed): string;
}
