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

class SearchEntities extends Action implements HttpGetActionInterface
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
     * Search for entities matching a query within a sample data provider
     *
     * @return Json
     */
    public function execute(): Json
    {
        $resultJson = $this->resultJsonFactory->create();

        try {
            $providerCode = $this->stringParam('provider_code');
            $query = $this->stringParam('query');
            $storeId = $this->intParam('store_id');

            if ($providerCode === '' || $query === '') {
                return $resultJson->setData([
                    'success' => true,
                    'results' => [],
                ]);
            }

            $provider = $this->providerPool->getProvider($providerCode);

            if (!$provider->supportsEntitySearch()) {
                return $resultJson->setData([
                    'success' => true,
                    'results' => [],
                ]);
            }

            $results = $provider->searchEntities($query, $storeId);

            return $resultJson->setData([
                'success' => true,
                'results' => $results,
            ]);
        } catch (\Exception $e) {
            return $resultJson->setData([
                'success' => false,
                'message' => $this->failureWording->explain(
                    $e,
                    __('The sample records could not be searched. See the log for details.')
                ),
                'results' => [],
            ]);
        }
    }
}
