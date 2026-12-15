<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Version;

use Hryvinskyi\EmailTemplateEditor\Api\VersionRestorerInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\FailureWordingInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\NamesTheSignedInAuthor;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\ReadsRequestParameters;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

class Restore extends Action implements HttpPostActionInterface
{
    use NamesTheSignedInAuthor;
    use ReadsRequestParameters;

    public const ADMIN_RESOURCE = 'Hryvinskyi_EmailTemplateEditor::history';

    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param VersionRestorerInterface $versionRestorer
     * @param AuthSession $authSession
     * @param FailureWordingInterface $failureWording
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly VersionRestorerInterface $versionRestorer,
        private readonly AuthSession $authSession,
        private readonly FailureWordingInterface $failureWording
    ) {
        parent::__construct($context);
    }

    /**
     * Restore a version as the working draft of its template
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
            $restored = $this->versionRestorer->restore($versionId, $this->authorIn($this->authSession));

            return $resultJson->setData([
                'success' => true,
                'entity_id' => $restored['entity_id'],
                'content' => $restored['content'],
                'subject' => $restored['subject'],
                'message' => (string)__(
                    'Draft created from version v%1. Publish to make it live.',
                    $restored['version_number']
                ),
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
