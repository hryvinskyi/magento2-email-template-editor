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
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

/**
 * Publishes or schedules a draft by its id
 *
 * Answers whether it succeeded, the published row's id and a message.
 */
class Publish extends Action implements HttpPostActionInterface
{
    use ReadsRequestParameters;

    public const ADMIN_RESOURCE = 'Hryvinskyi_EmailTemplateEditor::editor';

    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param TemplatePublisherInterface $templatePublisher
     * @param FailureWordingInterface $failureWording
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly TemplatePublisherInterface $templatePublisher,
        private readonly FailureWordingInterface $failureWording
    ) {
        parent::__construct($context);
    }

    /**
     * Publish a draft override, optionally scheduling it for future activation
     *
     * @return Json
     */
    public function execute(): Json
    {
        $resultJson = $this->resultJsonFactory->create();

        try {
            $entityId = $this->intParam('entity_id');
            $versionCommentValue = $this->optionalStringParam('version_comment');
            $scheduledAt = $this->optionalStringParam('scheduled_at');

            if (!$entityId) {
                return $resultJson->setData([
                    'success' => false,
                    'message' => (string)__('Override ID is required.'),
                ]);
            }

            if ($scheduledAt !== null) {
                $scheduledTime = strtotime($scheduledAt);
                if ($scheduledTime !== false && $scheduledTime > time()) {
                    $this->templatePublisher->schedulePublish($entityId, $scheduledAt, $versionCommentValue);

                    return $resultJson->setData([
                        'success' => true,
                        'message' => (string)__('Template scheduled for publication at %1.', $scheduledAt),
                    ]);
                }
            }

            $publishedEntityId = $this->templatePublisher->publish($entityId, $versionCommentValue);

            return $resultJson->setData([
                'success' => true,
                'entity_id' => $publishedEntityId,
                'message' => (string)__('Template published successfully.'),
            ]);
        } catch (\Exception $e) {
            return $resultJson->setData([
                'success' => false,
                'message' => $this->failureWording->explain(
                    $e,
                    __('The template could not be published. See the log for details.')
                ),
            ]);
        }
    }
}
