<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Theme;

use Hryvinskyi\EmailTemplateEditor\Api\Data\ThemeInterfaceFactory;
use Hryvinskyi\EmailTemplateEditor\Api\ThemeJsonValidatorInterface;
use Hryvinskyi\EmailTemplateEditor\Api\ThemeRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\FailureWordingInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\ReadsRequestParameters;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Filesystem\Io\File;

class Import extends Action implements HttpPostActionInterface
{
    use ReadsRequestParameters;

    public const ADMIN_RESOURCE = 'Hryvinskyi_EmailTemplateEditor::themes';

    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param ThemeRepositoryInterface $themeRepository
     * @param ThemeInterfaceFactory $themeFactory
     * @param ThemeJsonValidatorInterface $themeJsonValidator
     * @param FailureWordingInterface $failureWording
     * @param File $file
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly ThemeRepositoryInterface $themeRepository,
        private readonly ThemeInterfaceFactory $themeFactory,
        private readonly ThemeJsonValidatorInterface $themeJsonValidator,
        private readonly FailureWordingInterface $failureWording,
        private readonly File $file
    ) {
        parent::__construct($context);
    }

    /**
     * Import a theme from an uploaded JSON file
     *
     * @return Json
     */
    public function execute(): Json
    {
        $resultJson = $this->resultJsonFactory->create();

        try {
            $upload = $this->upload();

            if ($upload === null) {
                return $resultJson->setData([
                    'success' => false,
                    'message' => (string)__('No file was uploaded.'),
                ]);
            }

            $content = $this->file->read($upload['path']);

            if (!is_string($content)) {
                return $resultJson->setData([
                    'success' => false,
                    'message' => (string)__('Failed to read uploaded file.'),
                ]);
            }

            $themeCss = $content;

            if (!$this->themeJsonValidator->validate($themeCss)) {
                $errors = $this->themeJsonValidator->getErrors();

                return $resultJson->setData([
                    'success' => false,
                    'message' => (string)__('Invalid theme content: %1', implode(', ', $errors)),
                ]);
            }

            // For legacy JSON imports the file may contain a "name" key; otherwise fall back to
            // the uploaded file name (without extension) so the theme is identifiable.
            $themeName = 'Imported Theme';
            if (str_starts_with(ltrim($themeCss), '{')) {
                $importData = json_decode($themeCss, true);
                $importedName = is_array($importData) ? ($importData['name'] ?? null) : null;
                if (is_string($importedName) && $importedName !== '') {
                    $themeName = $importedName;
                }
            } elseif ($upload['name'] !== '') {
                $pathInfo = $this->file->getPathInfo($upload['name']);
                $fileName = is_array($pathInfo) ? ($pathInfo['filename'] ?? null) : null;
                $themeName = is_string($fileName) && $fileName !== '' ? $fileName : $themeName;
            }
            $storeId = $this->intParam('store_id');

            $theme = $this->themeFactory->create();
            $theme->setName($themeName);
            $theme->setThemeCss($themeCss);
            $theme->setStoreId($storeId);
            $this->themeRepository->save($theme);

            return $resultJson->setData([
                'success' => true,
                'theme_id' => $theme->getThemeId(),
                'message' => (string)__('Theme "%1" imported successfully.', $themeName),
            ]);
        } catch (\Exception $e) {
            return $resultJson->setData([
                'success' => false,
                'message' => $this->failureWording->explain(
                    $e,
                    __('The theme could not be imported. See the log for details.')
                ),
            ]);
        }
    }

    /**
     * The uploaded theme file: where the upload put it and the name it was uploaded under
     *
     * @return array{path: string, name: string}|null
     */
    private function upload(): ?array
    {
        $request = $this->getRequest();
        $file = $request instanceof Http ? $request->getFiles('import_file') : null;

        if (!is_array($file) || !isset($file['tmp_name']) || !is_string($file['tmp_name'])
            || $file['tmp_name'] === ''
        ) {
            return null;
        }

        $name = $file['name'] ?? '';

        return ['path' => $file['tmp_name'], 'name' => is_string($name) ? $name : ''];
    }
}
