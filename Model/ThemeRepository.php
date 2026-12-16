<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\ThemeInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Data\ThemeSearchResultsInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Data\ThemeSearchResultsInterfaceFactory;
use Hryvinskyi\EmailTemplateEditor\Api\ThemeRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Model\ResourceModel\Theme as ThemeResource;
use Hryvinskyi\EmailTemplateEditor\Model\ResourceModel\Theme\Collection;
use Hryvinskyi\EmailTemplateEditor\Model\ResourceModel\Theme\CollectionFactory;
use Magento\Framework\Api\SearchCriteria\CollectionProcessorInterface;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Model\AbstractModel;
use Psr\Log\LoggerInterface;

class ThemeRepository implements ThemeRepositoryInterface
{
    /**
     * @param ThemeFactory $themeFactory
     * @param ThemeResource $resource
     * @param CollectionFactory $collectionFactory
     * @param ThemeSearchResultsInterfaceFactory $searchResultsFactory
     * @param CollectionProcessorInterface $collectionProcessor
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly ThemeFactory $themeFactory,
        private readonly ThemeResource $resource,
        private readonly CollectionFactory $collectionFactory,
        private readonly ThemeSearchResultsInterfaceFactory $searchResultsFactory,
        private readonly CollectionProcessorInterface $collectionProcessor,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getById(int $themeId): ThemeInterface
    {
        $theme = $this->themeFactory->create();
        $this->resource->load($theme, $themeId);

        if (!$theme->getThemeId()) {
            throw new NoSuchEntityException(__('Theme with ID "%1" does not exist.', $themeId));
        }

        return $theme;
    }

    /**
     * @inheritDoc
     */
    public function save(ThemeInterface $theme): ThemeInterface
    {
        $model = $this->storedModel($theme);

        try {
            $this->resource->save($model);
        } catch (\Exception $e) {
            $this->logger->error('The theme could not be saved.', [
                'exception' => $e,
                'theme_id' => $theme->getThemeId(),
            ]);

            throw new CouldNotSaveException(__('The theme could not be saved. See the log for details.'), $e);
        }

        return $theme;
    }

    /**
     * @inheritDoc
     */
    public function delete(ThemeInterface $theme): bool
    {
        $model = $this->storedModel($theme);

        try {
            $this->resource->delete($model);
        } catch (\Exception $e) {
            $this->logger->error('The theme could not be deleted.', [
                'exception' => $e,
                'theme_id' => $theme->getThemeId(),
            ]);

            throw new CouldNotDeleteException(__('The theme could not be deleted. See the log for details.'), $e);
        }

        return true;
    }

    /**
     * @inheritDoc
     */
    public function getList(SearchCriteriaInterface $searchCriteria): ThemeSearchResultsInterface
    {
        $collection = $this->collectionFactory->create();
        $this->collectionProcessor->process($searchCriteria, $collection);

        $searchResults = $this->searchResultsFactory->create();
        $searchResults->setSearchCriteria($searchCriteria);
        $searchResults->setItems($this->themesIn($collection));
        $searchResults->setTotalCount($collection->getSize());

        return $searchResults;
    }

    /**
     * The rows of a theme collection, as themes
     *
     * The collection is built on the theme model, so every row it loads is a theme.
     *
     * @param Collection $collection
     * @return list<ThemeInterface>
     */
    private function themesIn(Collection $collection): array
    {
        return array_values(array_filter(
            $collection->getItems(),
            static fn (object $row): bool => $row instanceof ThemeInterface
        ));
    }

    /**
     * @inheritDoc
     */
    public function getDefaultTheme(int $storeId): ?ThemeInterface
    {
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('is_default', '1');
        $collection->addFieldToFilter('store_id', ['in' => [0, $storeId]]);
        $collection->setOrder('store_id', 'DESC');
        $collection->setPageSize(1);

        $theme = $collection->getFirstItem();

        return $theme instanceof ThemeInterface && $theme->getThemeId() ? $theme : null;
    }

    /**
     * The theme as the model the resource model stores
     *
     * @param ThemeInterface $theme
     * @return AbstractModel
     */
    private function storedModel(ThemeInterface $theme): AbstractModel
    {
        if (!$theme instanceof AbstractModel) {
            throw new \InvalidArgumentException(
                'A theme is stored as ' . AbstractModel::class . ', not as ' . $theme::class . '.'
            );
        }

        return $theme;
    }
}
