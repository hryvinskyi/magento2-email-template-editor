<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Api\EditorContentRendererInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\FailureWordingInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\ReadsRequestParameters;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Escaper;

class Preview extends Action implements HttpPostActionInterface
{
    use ReadsRequestParameters;

    public const ADMIN_RESOURCE = 'Hryvinskyi_EmailTemplateEditor::editor';

    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param RawFactory $resultRawFactory
     * @param EditorContentRendererInterface $contentRenderer
     * @param Escaper $escaper
     * @param FailureWordingInterface $failureWording
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly RawFactory $resultRawFactory,
        private readonly EditorContentRendererInterface $contentRenderer,
        private readonly Escaper $escaper,
        private readonly FailureWordingInterface $failureWording
    ) {
        parent::__construct($context);
    }

    /**
     * Render a live preview of the email template with sample data
     *
     * @return ResultInterface
     */
    public function execute(): ResultInterface
    {
        $isRaw = (bool)$this->getRequest()->getParam('raw', false);

        try {
            $templateContent = $this->stringParam('template_content');

            if ($templateContent === '') {
                if ($isRaw) {
                    return $this->rawResult('<p style="color:#eb5202;padding:20px;">Template content is required.</p>');
                }

                return $this->resultJsonFactory->create()->setData([
                    'success' => false,
                    'message' => (string)__('Template content is required.'),
                ]);
            }

            $html = $this->contentRenderer->render(
                $this->stringParam('template_identifier'),
                $this->intParam('store_id'),
                $templateContent,
                '',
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
            )['body'];

            if ($isRaw) {
                return $this->rawResult($html);
            }

            return $this->resultJsonFactory->create()->setData([
                'success' => true,
                'html' => $html,
            ]);
        } catch (\Exception $e) {
            $told = $this->failureWording->explain(
                $e,
                __('The preview could not be rendered. See the log for details.')
            );

            if ($isRaw) {
                return $this->rawResult('<p style="color:#eb5202;padding:20px;">Error: '
                    . $this->escaper->escapeHtmlAttr($told, false) . '</p>');
            }

            return $this->resultJsonFactory->create()->setData([
                'success' => false,
                'message' => $told,
            ]);
        }
    }

    /**
     * The preview as a page of its own, opened in a new tab
     *
     * The email is markup any administrator with editor access wrote, and here it is served from
     * the admin's own origin. The sandbox gives the page an origin of its own and runs no script,
     * so nothing in a template can act with the session of whoever opens the preview.
     *
     * @param string $html
     * @return ResultInterface
     */
    private function rawResult(string $html): ResultInterface
    {
        return $this->resultRawFactory->create()
            ->setHeader('Content-Type', 'text/html; charset=UTF-8')
            ->setHeader('Content-Security-Policy', 'sandbox')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setContents($html);
    }
}
