<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Api\Knowledge;

/**
 * Says what each directive of a document is, and what it renders as right now, a batch at a time
 *
 * The batch is bounded, and what is left out is reported rather than dropped. A key the grammar
 * refuses is answered with a block saying so while the rest of the batch is described as usual.
 * The template being described is stated for the sources that need it while the batch runs, and
 * forgotten afterwards whatever happened.
 */
interface ReferenceBatchDescriberInterface
{
    /**
     * Describe the given references as they read in one template and store view
     *
     * @param list<string> $references Canonical reference strings, in the order to answer them
     * @param string $templateId Template the references were found in
     * @param int $storeId Store view the description is asked for
     * @return array{
     *     truncated: bool,
     *     entries: array<string, array<string, mixed>>,
     *     modifiers: array<int, array<string, mixed>>
     * } Whether references were left out, the description of each one described, keyed by the
     *   reference, and the modifier vocabulary
     */
    public function describe(array $references, string $templateId, int $storeId): array;
}
