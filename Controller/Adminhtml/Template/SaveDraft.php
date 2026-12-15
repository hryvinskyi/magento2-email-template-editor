<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface as Override;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateDraftSaverInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateEditPublisherInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\FailureWordingInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\NamesTheSignedInAuthor;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\ReadsRequestParameters;
use Hryvinskyi\EmailTemplateEditor\Model\Schedule\PublicationWindowInterface;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

class SaveDraft extends Action implements HttpPostActionInterface
{
    use NamesTheSignedInAuthor;
    use ReadsRequestParameters;

    public const ADMIN_RESOURCE = 'Hryvinskyi_EmailTemplateEditor::editor';

    /**
     * Request fields stored with a draft besides its body; one the request leaves out keeps its value
     */
    private const OPTIONAL_FIELDS = [
        Override::TEMPLATE_SUBJECT,
        Override::CUSTOM_CSS,
        Override::TAILWIND_CSS,
        Override::THEME_ID,
        Override::DRAFT_NAME,
        Override::ACTIVE_FROM,
        Override::ACTIVE_TO,
        'provider_code' => Override::SAMPLE_PROVIDER_CODE,
        Override::CUSTOM_VARIABLES,
    ];

    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param TemplateDraftSaverInterface $draftSaver
     * @param TemplateEditPublisherInterface $editPublisher
     * @param AuthSession $authSession
     * @param FailureWordingInterface $failureWording
     * @param PublicationWindowInterface $window
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly TemplateDraftSaverInterface $draftSaver,
        private readonly TemplateEditPublisherInterface $editPublisher,
        private readonly AuthSession $authSession,
        private readonly FailureWordingInterface $failureWording,
        private readonly PublicationWindowInterface $window
    ) {
        parent::__construct($context);
    }

    /**
     * Save a template override as a draft, or store and publish it when the request says publish_now
     *
     * @return Json
     */
    public function execute(): Json
    {
        $resultJson = $this->resultJsonFactory->create();
        // Only publish_now publishes. A client that sends intent=publish publishes the row by id
        // in a request of its own, so this request only stores the edit.
        $publishing = $this->stringParam('publish_now') === '1';

        try {
            $templateIdentifier = $this->stringParam('template_identifier');
            $templateContent = $this->stringParam('template_content');
            $entityId = $this->optionalStringParam('entity_id');

            if ($templateIdentifier === '') {
                return $resultJson->setData([
                    'success' => false,
                    'message' => (string)__('Template identifier is required.'),
                ]);
            }

            if ($templateContent === '') {
                return $resultJson->setData([
                    'success' => false,
                    'message' => (string)__('Template content is required.'),
                ]);
            }

            if ($publishing) {
                return $resultJson->setData($this->publishEdit($templateIdentifier, $templateContent, $entityId));
            }

            $saved = $this->draftSaver->save(
                $templateIdentifier,
                $this->intParam('store_id'),
                $templateContent,
                $this->presentFields(),
                $entityId !== null ? (int)$entityId : null,
                (bool)$this->getRequest()->getParam('force_new', false),
                $this->stringParam('intent') === 'publish',
                $this->authorIn($this->authSession)
            );

            return $resultJson->setData([
                'success' => true,
                'entity_id' => $saved['entity_id'],
                'forked' => $saved['forked'],
                'message' => (string)__('Draft saved successfully.'),
            ]);
        } catch (\Exception $e) {
            return $resultJson->setData([
                'success' => false,
                'message' => $this->failureWording->explain(
                    $e,
                    $publishing
                        ? __('The template could not be published. See the log for details.')
                        : __('The draft could not be saved. See the log for details.')
                ),
            ]);
        }
    }

    /**
     * Store the content and publish it in one change, and say what is live now
     *
     * @param string $templateIdentifier
     * @param string $templateContent
     * @param string|null $entityId
     * @return array<string, mixed>
     */
    private function publishEdit(string $templateIdentifier, string $templateContent, ?string $entityId): array
    {
        $published = $this->editPublisher->publishEdit(
            $templateIdentifier,
            $this->intParam('store_id'),
            $templateContent,
            $this->presentFields(),
            $entityId !== null ? (int)$entityId : null,
            (bool)$this->getRequest()->getParam('force_new', false),
            $this->optionalStringParam('version_comment'),
            $this->authorIn($this->authSession)
        );

        return [
            'success' => true,
            'entity_id' => $published['entity_id'],
            'forked' => $published['forked'],
            'published' => true,
            'is_active' => $published['is_active'],
            // The editor sends both dates with every publication; an empty one is no date.
            'window' => $this->window->judge(
                $this->optionalStringParam(Override::ACTIVE_FROM),
                $this->optionalStringParam(Override::ACTIVE_TO),
                $this->intParam('store_id')
            ),
            'window_now' => $this->window->now($this->intParam('store_id')),
            'message' => (string)__('Template published successfully.'),
        ];
    }

    /**
     * The optional fields the request actually carries, keyed by column
     *
     * @return array<string, string>
     */
    private function presentFields(): array
    {
        $fields = [];

        foreach (self::OPTIONAL_FIELDS as $param => $column) {
            $value = $this->getRequest()->getParam(is_string($param) ? $param : $column);

            if (is_scalar($value)) {
                $fields[$column] = (string)$value;
            }
        }

        return $fields;
    }
}
