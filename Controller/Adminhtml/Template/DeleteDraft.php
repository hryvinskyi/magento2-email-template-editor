<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\OverrideDeleterInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\FailureWordingInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\ReadsRequestParameters;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

/**
 * Deletes the override the editor names, or the working draft of the template and store view it names
 *
 * A request naming an override says the status the editor showed it in; one that names none deletes a draft.
 */
class DeleteDraft extends Action implements HttpPostActionInterface
{
    use ReadsRequestParameters;

    public const ADMIN_RESOURCE = 'Hryvinskyi_EmailTemplateEditor::editor';

    /**
     * The statuses an override can be in
     */
    private const STATUSES = [
        TemplateOverrideInterface::STATUS_DRAFT,
        TemplateOverrideInterface::STATUS_PUBLISHED,
        TemplateOverrideInterface::STATUS_SCHEDULED,
    ];

    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param OverrideDeleterInterface $overrideDeleter
     * @param FailureWordingInterface $failureWording
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly OverrideDeleterInterface $overrideDeleter,
        private readonly FailureWordingInterface $failureWording
    ) {
        parent::__construct($context);
    }

    /**
     * Delete an override, or the working draft of a template and store view
     *
     * @return Json
     */
    public function execute(): Json
    {
        $resultJson = $this->resultJsonFactory->create();

        try {
            $entityId = $this->intParam('entity_id');
            $templateIdentifier = $this->stringParam('template_identifier');

            if ($entityId > 0) {
                $status = $this->stringParam('status', TemplateOverrideInterface::STATUS_DRAFT);

                if (!in_array($status, self::STATUSES, true)) {
                    return $resultJson->setData([
                        'success' => false,
                        'message' => (string)__(
                            'An override cannot be "%1". Reload the template and try again.',
                            $status
                        ),
                    ]);
                }

                $this->overrideDeleter->delete($entityId, $status);

                return $this->deleted($resultJson);
            }

            if ($templateIdentifier === '') {
                return $resultJson->setData([
                    'success' => false,
                    'message' => (string)__('Entity ID or template identifier is required.'),
                ]);
            }

            $this->overrideDeleter->deleteWorkingDraft($templateIdentifier, $this->intParam('store_id'));

            return $this->deleted($resultJson);
        } catch (\Exception $e) {
            return $resultJson->setData([
                'success' => false,
                'message' => $this->failureWording->explain(
                    $e,
                    __('The draft could not be deleted. See the log for details.')
                ),
            ]);
        }
    }

    /**
     * The answer to a delete that went through
     *
     * @param Json $resultJson
     * @return Json
     */
    private function deleted(Json $resultJson): Json
    {
        return $resultJson->setData([
            'success' => true,
            'message' => (string)__('Draft deleted successfully.'),
        ]);
    }
}
