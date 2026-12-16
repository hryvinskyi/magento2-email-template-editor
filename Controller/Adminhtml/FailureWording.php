<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml;

use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\ValidatorException;
use Magento\Framework\Phrase;
use Psr\Log\LoggerInterface;

/**
 * Passes on refusals, and logs everything else behind a plain message
 *
 * A failure to save or delete is passed on like a refusal: the repository that raised it has logged
 * it once already and worded it without the database's text. A failure of the file system names the
 * server's directories, and a failure that is not worded for a person may carry the driver's text;
 * both are logged here and replaced.
 */
class FailureWording implements FailureWordingInterface
{
    /**
     * The untranslated text of the refusals the file system's path validators raise
     *
     * Configuration fields refuse a value with the same exception type, and that reason is the
     * administrator's to read; only these name the server's directories.
     */
    private const FILE_SYSTEM_PATH_REFUSALS = [
        'Path "%1" cannot be used with directory "%2"',
        '"%1" is not a valid file path',
    ];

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
        if ($failure instanceof LocalizedException && !$this->describesTheServer($failure)) {
            return $failure->getMessage();
        }

        $this->logger->error($whatFailed->render() . ' ' . $failure->getMessage(), ['exception' => $failure]);

        return $whatFailed->render();
    }

    /**
     * Whether a worded failure is about the server rather than the request
     *
     * A failure of the file system, a path it refused included, names the server's directories. A
     * value a configuration field refused is not about the server, though it arrives as the same type
     * as a refused path.
     *
     * @param LocalizedException $failure
     * @return bool
     */
    private function describesTheServer(LocalizedException $failure): bool
    {
        return $failure instanceof FileSystemException
            || ($failure instanceof ValidatorException
                && in_array($failure->getRawMessage(), self::FILE_SYSTEM_PATH_REFUSALS, true));
    }
}
