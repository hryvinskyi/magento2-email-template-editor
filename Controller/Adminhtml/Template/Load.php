<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Api\TemplateLoaderInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\FailureWordingInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\ReadsRequestParameters;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

class Load extends Action implements HttpGetActionInterface
{
    use ReadsRequestParameters;

    public const ADMIN_RESOURCE = 'Hryvinskyi_EmailTemplateEditor::editor';

    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param TemplateLoaderInterface $templateLoader
     * @param FailureWordingInterface $failureWording
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly TemplateLoaderInterface $templateLoader,
        private readonly FailureWordingInterface $failureWording
    ) {
        parent::__construct($context);
    }

    /**
     * Load a specific email template by identifier, returning default, published, and draft data
     *
     * @return Json
     */
    public function execute(): Json
    {
        $resultJson = $this->resultJsonFactory->create();
        $identifier = $this->stringParam('template_identifier');
        $storeId = $this->intParam('store_id');
        // The draft's own name for the id is read only when the request leaves entity_id out.
        $entityId = $this->optionalStringParam(
            $this->getRequest()->getParam('entity_id') !== null ? 'entity_id' : 'draft_entity_id'
        );
        $defaultOnly = (bool)$this->getRequest()->getParam('default_only', false);
        $legacyId = $this->optionalStringParam('legacy_id');

        if ($identifier === '') {
            return $resultJson->setData([
                'success' => false,
                'message' => (string)__('Template identifier is required.'),
            ]);
        }

        try {
            $templateData = $this->templateLoader->loadTemplate(
                $identifier,
                $storeId,
                $defaultOnly || $entityId === null ? null : (int)$entityId,
                $defaultOnly,
                $defaultOnly || $legacyId === null ? null : (int)$legacyId
            );

            return $resultJson->setData([
                'success' => true,
                'template' => $templateData,
            ]);
        } catch (\Exception $e) {
            return $resultJson->setData([
                'success' => false,
                'message' => $this->failureWording->explain(
                    $e,
                    __('The template could not be loaded. See the log for details.')
                ),
            ]);
        }
    }
}
