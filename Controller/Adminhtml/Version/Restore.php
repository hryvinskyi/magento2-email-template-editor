<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Version;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterfaceFactory;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateVersionRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\FailureWordingInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\NamesTheSignedInAuthor;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\ReadsRequestParameters;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Stdlib\DateTime\DateTime;

class Restore extends Action implements HttpPostActionInterface
{
    use NamesTheSignedInAuthor;
    use ReadsRequestParameters;

    public const ADMIN_RESOURCE = 'Hryvinskyi_EmailTemplateEditor::history';

    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param TemplateVersionRepositoryInterface $versionRepository
     * @param TemplateOverrideRepositoryInterface $overrideRepository
     * @param TemplateOverrideInterfaceFactory $overrideFactory
     * @param AuthSession $authSession
     * @param FailureWordingInterface $failureWording
     * @param DateTime $dateTime
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly TemplateVersionRepositoryInterface $versionRepository,
        private readonly TemplateOverrideRepositoryInterface $overrideRepository,
        private readonly TemplateOverrideInterfaceFactory $overrideFactory,
        private readonly AuthSession $authSession,
        private readonly FailureWordingInterface $failureWording,
        private readonly DateTime $dateTime
    ) {
        parent::__construct($context);
    }

    /**
     * Restore a version by creating a new draft override from its content
     *
     * @return Json
     */
    public function execute(): Json
    {
        $resultJson = $this->resultJsonFactory->create();
        $versionId = $this->intParam('version_id');

        if (!$versionId) {
            return $resultJson->setData([
                'success' => false,
                'message' => (string)__('Version ID is required.'),
            ]);
        }

        try {
            $version = $this->versionRepository->getById($versionId);
            $templateIdentifier = (string)$version->getTemplateIdentifier();
            $storeId = $version->getStoreId();

            $draft = $this->overrideRepository->getDraft($templateIdentifier, $storeId);

            if ($draft === null) {
                $draft = $this->overrideFactory->create();
                $draft->setTemplateIdentifier($templateIdentifier);
                $draft->setStoreId($storeId);
                $draft->setStatus(TemplateOverrideInterface::STATUS_DRAFT);
            }

            $draft->setTemplateContent((string)$version->getTemplateContent());
            $draft->setTemplateSubject($version->getTemplateSubject());
            $draft->setCustomCss($version->getCustomCss());
            $draft->setTailwindCss($version->getTailwindCss());
            $draft->setThemeId($version->getThemeId());

            $author = $this->authorIn($this->authSession);

            if ($draft->getEntityId() === null && $author !== null) {
                $draft->setCreatedByUserId($author['id']);
                $draft->setCreatedByUsername($author['name']);
            }

            if ($author !== null) {
                $draft->setLastEditedByUserId($author['id']);
                $draft->setLastEditedByUsername($author['name']);
            }

            $draft->setLastEditedAt($this->dateTime->gmtDate());
            $this->overrideRepository->save($draft);

            $versionNumber = $version->getVersionNumber();

            return $resultJson->setData([
                'success' => true,
                'entity_id' => $draft->getEntityId(),
                'content' => (string)$version->getTemplateContent(),
                'subject' => $version->getTemplateSubject(),
                'message' => (string)__('Draft created from version v%1. Publish to make it live.', $versionNumber),
            ]);
        } catch (\Exception $e) {
            return $resultJson->setData([
                'success' => false,
                'message' => $this->failureWording->explain(
                    $e,
                    __('The version could not be restored. See the log for details.')
                ),
            ]);
        }
    }
}
