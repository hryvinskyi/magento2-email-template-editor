<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Theme;

use Hryvinskyi\EmailTemplateEditor\Api\ThemeWriterInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\FailureWordingInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\ReadsRequestParameters;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

class ChangeScope extends Action implements HttpPostActionInterface
{
    use ReadsRequestParameters;

    public const ADMIN_RESOURCE = 'Hryvinskyi_EmailTemplateEditor::themes';

    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param ThemeWriterInterface $themeWriter
     * @param FailureWordingInterface $failureWording
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly ThemeWriterInterface $themeWriter,
        private readonly FailureWordingInterface $failureWording
    ) {
        parent::__construct($context);
    }

    /**
     * Move a theme to another store scope
     *
     * The destination is read from `target_store_id`, not from `store_id`: every request the
     * editor sends already carries the store view currently chosen in its toolbar under
     * `store_id`, and that ambient value is a different thing from the scope this action moves
     * the theme to. Reading them from one parameter would make the two indistinguishable.
     *
     * @return Json
     */
    public function execute(): Json
    {
        $resultJson = $this->resultJsonFactory->create();

        try {
            $themeId = $this->intParam('theme_id');
            $storeId = $this->intParam('target_store_id');

            $theme = $this->themeWriter->changeScope($themeId, $storeId);

            return $resultJson->setData([
                'success' => true,
                'theme' => [
                    'theme_id' => $theme->getThemeId(),
                    'name' => $theme->getName(),
                    'is_default' => $theme->getIsDefault(),
                    'store_id' => $theme->getStoreId(),
                ],
                'message' => (string)__('Theme scope updated.'),
            ]);
        } catch (\Exception $e) {
            // A refusal arrives already phrased for the admin and is passed on; a failed save is
            // logged behind a plain message.
            return $this->errorResponse(
                $resultJson,
                $this->failureWording->explain($e, __('The theme scope could not be changed. See the log for details.'))
            );
        }
    }

    /**
     * Build the failure payload the theme editor expects
     *
     * @param Json $resultJson Result object created for this request.
     * @param string $message Message to surface to the admin.
     * @return Json
     */
    private function errorResponse(Json $resultJson, string $message): Json
    {
        return $resultJson->setData([
            'success' => false,
            'message' => $message,
        ]);
    }
}
