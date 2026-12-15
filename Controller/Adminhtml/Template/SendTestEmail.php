<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Api\TestEmailSenderInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\FailureWordingInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\ReadsRequestParameters;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

class SendTestEmail extends Action implements HttpPostActionInterface
{
    use ReadsRequestParameters;

    public const ADMIN_RESOURCE = 'Hryvinskyi_EmailTemplateEditor::editor';

    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param TestEmailSenderInterface $testEmailSender
     * @param FailureWordingInterface $failureWording
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly TestEmailSenderInterface $testEmailSender,
        private readonly FailureWordingInterface $failureWording
    ) {
        parent::__construct($context);
    }

    /**
     * Send a test email with the editor's current content
     *
     * @return Json
     */
    public function execute(): Json
    {
        $resultJson = $this->resultJsonFactory->create();
        $recipient = trim($this->stringParam('recipient_email'));

        try {
            $this->testEmailSender->send(
                $recipient,
                $this->stringParam('template_identifier'),
                $this->intParam('store_id'),
                $this->stringParam('template_content'),
                $this->stringParam('template_subject'),
                [
                    'provider_code' => $this->stringParam('provider_code', 'mock'),
                    'entity_id' => $this->optionalStringParam('entity_id'),
                    'custom_variables' => $this->optionalStringParam('custom_variables'),
                ],
                [
                    'custom_css' => $this->optionalStringParam('custom_css'),
                    'tailwind_css' => $this->optionalStringParam('tailwind_css'),
                    'theme_css' => $this->optionalStringParam('theme_css'),
                ]
            );

            return $resultJson->setData([
                'success' => true,
                'message' => (string)__('Test email sent to %1', $recipient),
            ]);
        } catch (\Exception $e) {
            // A refusal worded for the administrator, a mail server's included, is passed on.
            return $resultJson->setData([
                'success' => false,
                'message' => $this->failureWording->explain(
                    $e,
                    __('The test email could not be sent. See the log for details.')
                ),
            ]);
        }
    }
}
