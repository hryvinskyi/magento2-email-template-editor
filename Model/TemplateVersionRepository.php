<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateVersionInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateVersionRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Model\ResourceModel\TemplateVersion as TemplateVersionResource;
use Hryvinskyi\EmailTemplateEditor\Model\ResourceModel\TemplateVersion\CollectionFactory;
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Model\AbstractModel;
use Psr\Log\LoggerInterface;

class TemplateVersionRepository implements TemplateVersionRepositoryInterface
{
    /**
     * @param TemplateVersionFactory $versionFactory
     * @param TemplateVersionResource $resource
     * @param CollectionFactory $collectionFactory
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly TemplateVersionFactory $versionFactory,
        private readonly TemplateVersionResource $resource,
        private readonly CollectionFactory $collectionFactory,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getById(int $versionId): TemplateVersionInterface
    {
        $version = $this->versionFactory->create();
        $this->resource->load($version, $versionId);

        if (!$version->getVersionId()) {
            throw new NoSuchEntityException(__('Template version with ID "%1" does not exist.', $versionId));
        }

        return $version;
    }

    /**
     * @inheritDoc
     */
    public function save(TemplateVersionInterface $version): TemplateVersionInterface
    {
        $model = $this->storedModel($version);

        try {
            $this->resource->save($model);
        } catch (\Exception $e) {
            $this->logger->error('The email template version could not be saved.', [
                'exception' => $e,
                'version_id' => $version->getVersionId(),
            ]);

            throw new CouldNotSaveException(
                __('The email template version could not be saved. See the log for details.'),
                $e
            );
        }

        return $version;
    }

    /**
     * @inheritDoc
     */
    public function delete(TemplateVersionInterface $version): bool
    {
        $model = $this->storedModel($version);

        try {
            $this->resource->delete($model);
        } catch (\Exception $e) {
            $this->logger->error('The email template version could not be deleted.', [
                'exception' => $e,
                'version_id' => $version->getVersionId(),
            ]);

            throw new CouldNotDeleteException(
                __('The email template version could not be deleted. See the log for details.'),
                $e
            );
        }

        return true;
    }

    /**
     * @inheritDoc
     */
    public function getVersionList(string $identifier, int $storeId, int $limit = 50): array
    {
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('template_identifier', $identifier);
        $collection->addFieldToFilter('store_id', (string)$storeId);
        $collection->setOrder('version_number', 'DESC');
        $collection->setPageSize($limit);

        return array_filter(
            $collection->getItems(),
            static fn (mixed $item): bool => $item instanceof TemplateVersionInterface
        );
    }

    /**
     * @inheritDoc
     */
    public function getByVersionNumber(string $identifier, int $storeId, int $versionNumber): ?TemplateVersionInterface
    {
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('template_identifier', $identifier);
        $collection->addFieldToFilter('store_id', (string)$storeId);
        $collection->addFieldToFilter('version_number', (string)$versionNumber);
        $collection->setPageSize(1);

        $item = $collection->getFirstItem();

        return $item instanceof TemplateVersionInterface && $item->getVersionId() ? $item : null;
    }

    /**
     * @inheritDoc
     */
    public function getNextVersionNumber(string $identifier, int $storeId): int
    {
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('template_identifier', $identifier);
        $collection->addFieldToFilter('store_id', (string)$storeId);
        $collection->setOrder('version_number', 'DESC');
        $collection->setPageSize(1);

        $item = $collection->getFirstItem();

        if ($item instanceof TemplateVersionInterface && $item->getVersionId()) {
            return $item->getVersionNumber() + 1;
        }

        return 1;
    }

    /**
     * The version as the model the resource model stores
     *
     * @param TemplateVersionInterface $version
     * @return AbstractModel
     */
    private function storedModel(TemplateVersionInterface $version): AbstractModel
    {
        if (!$version instanceof AbstractModel) {
            throw new \InvalidArgumentException(
                'A template version is stored as ' . AbstractModel::class . ', not as ' . $version::class . '.'
            );
        }

        return $version;
    }
}
