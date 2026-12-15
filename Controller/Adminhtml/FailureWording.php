<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml;

use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use Psr\Log\LoggerInterface;

/**
 * Passes on refusals, and logs everything else behind a plain message
 *
 * A failure to save or delete is a localized exception too, but its text is the database's: it
 * tells the administrator nothing they can act on and shows them the shop's internals.
 */
class FailureWording implements FailureWordingInterface
{
    /**
     * @param LoggerInterface $logger
     */
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    /**
     * @inheritDoc
     */
    public function explain(\Throwable $failure, Phrase $whatFailed): string
    {
        $storing = $failure instanceof CouldNotSaveException || $failure instanceof CouldNotDeleteException;

        if ($failure instanceof LocalizedException && !$storing) {
            return $failure->getMessage();
        }

        $this->logger->error($whatFailed->render() . ' ' . $failure->getMessage(), ['exception' => $failure]);

        return $whatFailed->render();
    }
}
