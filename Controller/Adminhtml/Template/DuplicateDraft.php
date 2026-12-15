<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterfaceFactory;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\FailureWordingInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\NamesTheSignedInAuthor;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\ReadsRequestParameters;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Stdlib\DateTime\DateTime;

class DuplicateDraft extends Action implements HttpPostActionInterface
{
    use NamesTheSignedInAuthor;
    use ReadsRequestParameters;

    public const ADMIN_RESOURCE = 'Hryvinskyi_EmailTemplateEditor::editor';

    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param TemplateOverrideRepositoryInterface $overrideRepository
     * @param TemplateOverrideInterfaceFactory $overrideFactory
     * @param AuthSession $authSession
     * @param FailureWordingInterface $failureWording
     * @param DateTime $dateTime
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly TemplateOverrideRepositoryInterface $overrideRepository,
        private readonly TemplateOverrideInterfaceFactory $overrideFactory,
        private readonly AuthSession $authSession,
        private readonly FailureWordingInterface $failureWording,
        private readonly DateTime $dateTime
    ) {
        parent::__construct($context);
    }

    /**
     * Duplicate an existing draft by entity ID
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
            $source = $this->overrideRepository->getById($entityId);
            $identifier = $source->getTemplateIdentifier();

            if ($identifier === null) {
                // A stored row always names its template; one that does not was never stored.
                throw new NoSuchEntityException(__('Template override with ID "%1" does not exist.', $entityId));
            }

            $clone = $this->overrideFactory->create();
            $clone->setTemplateIdentifier($identifier);
            $clone->setStoreId($source->getStoreId());
            $clone->setStatus(TemplateOverrideInterface::STATUS_DRAFT);
            $clone->setTemplateContent($source->getTemplateContent() ?? '');
            $clone->setTemplateSubject($source->getTemplateSubject());
            $clone->setCustomCss($source->getCustomCss());
            $clone->setTailwindCss($source->getTailwindCss());
            $clone->setThemeId($source->getThemeId());
            $clone->setDraftName(($source->getDraftName() ?? 'Draft') . ' (copy)');

            $author = $this->authorIn($this->authSession);

            if ($author !== null) {
                $clone->setCreatedByUserId($author['id']);
                $clone->setCreatedByUsername($author['name']);
                $clone->setLastEditedByUserId($author['id']);
                $clone->setLastEditedByUsername($author['name']);
            }

            $clone->setLastEditedAt($this->dateTime->gmtDate());
            $this->overrideRepository->save($clone);

            return $resultJson->setData([
                'success' => true,
                'entity_id' => $clone->getEntityId(),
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
