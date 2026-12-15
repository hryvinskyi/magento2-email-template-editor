<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\ReadsRequestParameters;
use Hryvinskyi\EmailTemplateEditor\Model\Editor\EditorPublicationResolverInterface;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

/**
 * Says which publication of the opened template the editor shows as its published version
 *
 * That is the template's own publication live for the store view today, chosen by the sending
 * path's rule for this identifier alone, else its newest switched-off one.
 */
class LivePublication extends Action implements HttpGetActionInterface
{
    use ReadsRequestParameters;

    public const ADMIN_RESOURCE = 'Hryvinskyi_EmailTemplateEditor::editor';

    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param EditorPublicationResolverInterface $editorPublication
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly EditorPublicationResolverInterface $editorPublication
    ) {
        parent::__construct($context);
    }

    /**
     * Answer the id of the publication the editor shows, or null when it shows none
     *
     * @return Json
     */
    public function execute(): Json
    {
        $resultJson = $this->resultJsonFactory->create();
        $identifier = $this->stringParam('template_identifier');

        if ($identifier === '') {
            return $resultJson->setData([
                'success' => false,
                'message' => (string)__('Template identifier is required.'),
            ]);
        }

        $published = $this->editorPublication->resolve($identifier, $this->intParam('store_id'));

        return $resultJson->setData([
            'success' => true,
            'entity_id' => $published?->getEntityId(),
        ]);
    }
}
