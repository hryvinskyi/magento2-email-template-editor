<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Hryvinskyi\EmailTemplateEditor\Api\EditorContentRendererInterface;
use Hryvinskyi\EmailTemplateEditor\Api\EmailStoreResolverInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TestEmailSenderInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Store\Model\ScopeInterface;

class TestEmailSender implements TestEmailSenderInterface
{
    /**
     * Wrapper email template that simply outputs the pre-rendered HTML body
     */
    private const TEST_TEMPLATE_ID = 'hryvinskyi_email_template_editor_test';

    /**
     * @param EditorContentRendererInterface $contentRenderer
     * @param TransportBuilder $transportBuilder
     * @param EmailStoreResolverInterface $emailStoreResolver
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly EditorContentRendererInterface $contentRenderer,
        private readonly TransportBuilder $transportBuilder,
        private readonly EmailStoreResolverInterface $emailStoreResolver,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * @inheritDoc
     *
     * The pre-rendered HTML is sent through the standard TransportBuilder pipeline, rather than a
     * transport built by hand, so that store-scoped mail extensions hooking into it apply here too.
     */
    public function send(
        string $recipient,
        string $templateIdentifier,
        int $storeId,
        string $content,
        string $subject,
        array $sampleData,
        array $styles
    ): void {
        if ($recipient === '' || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            throw new LocalizedException(__('Please enter a valid email address.'));
        }

        if ($content === '') {
            throw new LocalizedException(__('Template content is required.'));
        }

        $emailStoreId = $this->emailStoreResolver->resolve($storeId);

        $rendered = $this->contentRenderer->render(
            $templateIdentifier,
            $storeId,
            $content,
            $subject,
            $sampleData,
            $styles
        );

        $senderEmail = $this->storeText('trans_email/ident_general/email', $emailStoreId, 'no-reply@example.com');
        $senderName = $this->storeText('trans_email/ident_general/name', $emailStoreId, 'Store');

        $this->transportBuilder
            ->setTemplateIdentifier(self::TEST_TEMPLATE_ID)
            ->setTemplateOptions([
                'area' => Area::AREA_FRONTEND,
                'store' => $emailStoreId,
            ])
            ->setTemplateVars([
                'body' => $rendered['body'],
                'subject' => '[TEST] '
                    . ($rendered['subject'] !== '' ? $rendered['subject'] : 'Email Template Preview'),
            ])
            ->setFromByScope(['email' => $senderEmail, 'name' => $senderName], $emailStoreId)
            ->addTo($recipient)
            ->getTransport()
            ->sendMessage();
    }

    /**
     * A store's text configuration value, or the fallback when it has none
     *
     * @param string $path
     * @param int $storeId
     * @param string $fallback
     * @return string
     */
    private function storeText(string $path, int $storeId, string $fallback): string
    {
        $value = $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId);

        return is_string($value) && $value !== '' ? $value : $fallback;
    }
}
