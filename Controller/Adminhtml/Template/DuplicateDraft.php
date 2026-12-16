<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Api\DraftDuplicatorInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\FailureWordingInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\ReadsRequestParameters;
use Hryvinskyi\EmailTemplateEditor\Model\Author\SignedInAdministratorInterface;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

class DuplicateDraft extends Action implements HttpPostActionInterface
{
    use ReadsRequestParameters;

    public const ADMIN_RESOURCE = 'Hryvinskyi_EmailTemplateEditor::editor';

    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param DraftDuplicatorInterface $draftDuplicator
     * @param SignedInAdministratorInterface $administrator
     * @param FailureWordingInterface $failureWording
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly DraftDuplicatorInterface $draftDuplicator,
        private readonly SignedInAdministratorInterface $administrator,
        private readonly FailureWordingInterface $failureWording
    ) {
        parent::__construct($context);
    }

    /**
     * Copy an override into a new draft, in the name of the signed-in administrator
     *
     * @return Json
     */
    public function execute(): Json
    {
        $resultJson = $this->resultJsonFactory->create();
        $entityId = $this->intParam('entity_id');

        if ($entityId === 0) {
            return $resultJson->setData([
                'success' => false,
                'message' => (string)__('Entity ID is required.'),
            ]);
        }

        try {
            $copyId = $this->draftDuplicator->duplicate($entityId, $this->administrator->current());

            return $resultJson->setData([
                'success' => true,
                'entity_id' => $copyId,
                'message' => (string)__('Draft duplicated successfully.'),
            ]);
        } catch (\Exception $e) {
            return $resultJson->setData([
                'success' => false,
                'message' => $this->failureWording->explain(
                    $e,
                    __('The draft could not be duplicated. See the log for details.')
                ),
            ]);
        }
    }
}
