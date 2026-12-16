<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Api\OverrideSwitchInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\FailureWordingInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\ReadsRequestParameters;
use Hryvinskyi\EmailTemplateEditor\Model\Author\SignedInAdministratorInterface;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

/**
 * Switches an override on or off, to the state the request names
 *
 * A request that names no state asks for the stored state to be turned around: the client that sends it
 * shows no refusal, so refusing it would leave its switch dead without a word.
 */
class ToggleActive extends Action implements HttpPostActionInterface
{
    use ReadsRequestParameters;

    public const ADMIN_RESOURCE = 'Hryvinskyi_EmailTemplateEditor::editor';

    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param OverrideSwitchInterface $overrideSwitch
     * @param SignedInAdministratorInterface $administrator
     * @param FailureWordingInterface $failureWording
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly OverrideSwitchInterface $overrideSwitch,
        private readonly SignedInAdministratorInterface $administrator,
        private readonly FailureWordingInterface $failureWording
    ) {
        parent::__construct($context);
    }

    /**
     * Put a template override in the requested state, in the name of the signed-in administrator
     *
     * @return Json
     */
    public function execute(): Json
    {
        $resultJson = $this->resultJsonFactory->create();

        try {
            $entityId = $this->intParam('entity_id');

            if (!$entityId) {
                return $resultJson->setData([
                    'success' => false,
                    'message' => (string)__('Entity ID is required.'),
                ]);
            }

            $requested = $this->getRequest()->getParam('is_active');

            if ($requested !== null && !in_array($requested, ['0', '1', 0, 1], true)) {
                return $resultJson->setData([
                    'success' => false,
                    'message' => (string)__('Say whether the override should be switched on or off.'),
                ]);
            }

            $newState = $this->overrideSwitch->switchTo(
                $entityId,
                $requested === null ? null : (int)$requested === 1,
                $this->administrator->current()
            );

            return $resultJson->setData([
                'success' => true,
                'is_active' => $newState,
                'message' => $newState
                    ? (string)__('Override enabled.')
                    : (string)__('Override disabled.'),
            ]);
        } catch (\Exception $e) {
            return $resultJson->setData([
                'success' => false,
                'message' => $this->failureWording->explain(
                    $e,
                    __('The override could not be switched on or off. See the log for details.')
                ),
            ]);
        }
    }
}
