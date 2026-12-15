<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Knowledge;

use Hryvinskyi\EmailTemplateEditor\Api\Knowledge\ReferenceBatchDescriberInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\FailureWordingInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\ReadsRequestParameters;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Throwable;

/**
 * Answers a batch of "what is this directive, and what does it render as right now"
 */
class Describe extends Action implements HttpPostActionInterface
{
    use ReadsRequestParameters;

    public const ADMIN_RESOURCE = 'Hryvinskyi_EmailTemplateEditor::editor';

    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param ReferenceBatchDescriberInterface $describer
     * @param FailureWordingInterface $failureWording
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly ReferenceBatchDescriberInterface $describer,
        private readonly FailureWordingInterface $failureWording
    ) {
        parent::__construct($context);
    }

    /**
     * Describe every reference the request asks about, and publish the modifier vocabulary
     *
     * @return Json
     */
    public function execute(): Json
    {
        $resultJson = $this->resultJsonFactory->create();

        try {
            return $resultJson->setData(['success' => true] + $this->describer->describe(
                $this->requestedReferences(),
                $this->stringParam('template_id'),
                $this->intParam('store_id')
            ));
        } catch (Throwable $exception) {
            return $resultJson->setData([
                'success' => false,
                'message' => $this->failureWording->explain(
                    $exception,
                    __('The directives in this template could not be described.')
                ),
            ]);
        }
    }

    /**
     * The reference keys the request asks about
     *
     * Anything that is not a string is not a reference and is dropped here rather than being coerced
     * into one: a coerced value would be answered as an unreadable key, which says the browser sent
     * something malformed when in truth it sent something that is not a key at all.
     *
     * @return list<string>
     */
    private function requestedReferences(): array
    {
        $requested = $this->getRequest()->getParam('references', []);

        if (is_string($requested)) {
            $requested = [$requested];
        }

        if (!is_array($requested)) {
            return [];
        }

        return array_values(array_filter($requested, 'is_string'));
    }
}
