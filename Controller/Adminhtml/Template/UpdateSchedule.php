<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Api\TemplatePublisherInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\FailureWordingInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\ReadsRequestParameters;
use Hryvinskyi\EmailTemplateEditor\Model\Schedule\PublicationWindowInterface;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

class UpdateSchedule extends Action implements HttpPostActionInterface
{
    use ReadsRequestParameters;

    public const ADMIN_RESOURCE = 'Hryvinskyi_EmailTemplateEditor::editor';

    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param TemplatePublisherInterface $templatePublisher
     * @param FailureWordingInterface $failureWording
     * @param PublicationWindowInterface $window
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly TemplatePublisherInterface $templatePublisher,
        private readonly FailureWordingInterface $failureWording,
        private readonly PublicationWindowInterface $window
    ) {
        parent::__construct($context);
    }

    /**
     * Update the schedule of a published override without creating a draft
     *
     * @return Json
     */
    public function execute(): Json
    {
        $resultJson = $this->resultJsonFactory->create();

        try {
            $entityId = $this->intParam('entity_id');

            if (!$entityId) {
                return $resultJson->setData([
                    'success' => false,
                    'message' => (string)__('Override ID is required.'),
                ]);
            }

            $activeFromValue = $this->optionalStringParam('active_from');
            $activeToValue = $this->optionalStringParam('active_to');

            $this->templatePublisher->updateSchedule($entityId, $activeFromValue, $activeToValue);

            return $resultJson->setData([
                'success' => true,
                'entity_id' => $entityId,
                'active_from' => $activeFromValue ?? '',
                'active_to' => $activeToValue ?? '',
                'window' => $this->window->judge($activeFromValue, $activeToValue, $this->intParam('store_id')),
                'window_now' => $this->window->now($this->intParam('store_id')),
                'message' => (string)__('Schedule updated successfully.'),
            ]);
        } catch (\Exception $e) {
            return $resultJson->setData([
                'success' => false,
                'message' => $this->failureWording->explain(
                    $e,
                    __('The schedule could not be changed. See the log for details.')
                ),
            ]);
        }
    }
}
