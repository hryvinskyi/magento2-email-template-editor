<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\SampleData;

use Hryvinskyi\EmailTemplateEditor\Api\SampleDataProviderPoolInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\FailureWordingInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\ReadsRequestParameters;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

class GetVariables extends Action implements HttpGetActionInterface
{
    use ReadsRequestParameters;

    public const ADMIN_RESOURCE = 'Hryvinskyi_EmailTemplateEditor::editor';

    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param SampleDataProviderPoolInterface $providerPool
     * @param FailureWordingInterface $failureWording
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly SampleDataProviderPoolInterface $providerPool,
        private readonly FailureWordingInterface $failureWording
    ) {
        parent::__construct($context);
    }

    /**
     * Get template variables from a specific sample data provider
     *
     * @return Json
     */
    public function execute(): Json
    {
        $resultJson = $this->resultJsonFactory->create();

        try {
            $providerCode = $this->stringParam('provider_code', 'mock');
            $templateIdentifier = $this->stringParam('template_identifier');
            $storeId = $this->intParam('store_id');

            $provider = $this->providerPool->getProvider($providerCode);
            $variables = $provider->getVariables(
                $templateIdentifier,
                $storeId,
                $this->optionalStringParam('entity_id')
            );

            return $resultJson->setData([
                'success' => true,
                'variables' => $variables,
            ]);
        } catch (\Exception $e) {
            return $resultJson->setData([
                'success' => false,
                'message' => $this->failureWording->explain(
                    $e,
                    __('The sample data could not be loaded. See the log for details.')
                ),
            ]);
        }
    }
}
