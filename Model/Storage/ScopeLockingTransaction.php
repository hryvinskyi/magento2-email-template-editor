<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Storage;

/**
 * Names the scopes to lock, then opens the transaction and locks them before the work runs
 */
class ScopeLockingTransaction implements ScopeLockingTransactionInterface
{
    /**
     * @param TransactionInterface $transaction
     * @param PublicationScopeLockInterface $scopeLock
     * @param OverrideScopeReaderInterface $scopeReader
     */
    public function __construct(
        private readonly TransactionInterface $transaction,
        private readonly PublicationScopeLockInterface $scopeLock,
        private readonly OverrideScopeReaderInterface $scopeReader
    ) {
    }

    /**
     * @inheritDoc
     */
    public function runOnScope(string $templateIdentifier, int $storeId, callable $work): mixed
    {
        return $this->runLocking([['identifier' => $templateIdentifier, 'storeId' => $storeId]], $work);
    }

    /**
     * @inheritDoc
     */
    public function runOnScopeOf(int $overrideId, callable $work): mixed
    {
        $scope = $this->scopeReader->scopeOf($overrideId);

        return $this->runLocking($scope === null ? [] : [$scope], $work);
    }

    /**
     * @inheritDoc
     */
    public function runOnScopeAndScopeOf(
        string $templateIdentifier,
        int $storeId,
        int $overrideId,
        callable $work
    ): mixed {
        $scopes = [['identifier' => $templateIdentifier, 'storeId' => $storeId]];
        $scope = $this->scopeReader->scopeOf($overrideId);

        if ($scope !== null) {
            $scopes[] = $scope;
        }

        return $this->runLocking($scopes, $work);
    }

    /**
     * Run the work in one transaction whose first reads lock the named scopes
     *
     * @template T
     * @param list<array{identifier: string, storeId: int}> $scopes
     * @param callable():T $work
     * @return T
     */
    private function runLocking(array $scopes, callable $work): mixed
    {
        return $this->transaction->run(function () use ($scopes, $work): mixed {
            $this->scopeLock->lockScopes($scopes);

            return $work();
        });
    }
}
