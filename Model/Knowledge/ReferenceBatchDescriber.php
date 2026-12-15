<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Knowledge;

use Hryvinskyi\EmailTemplateEditor\Api\Knowledge\DescribeContextInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Knowledge\DirectiveReferenceParserInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Knowledge\KnowledgeSerializerInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Knowledge\ModifierRegistryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Knowledge\ReferenceBatchDescriberInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Knowledge\ReferenceValueResolverInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Knowledge\VariableKnowledgeRegistryInterface;
use InvalidArgumentException;

/**
 * A request may ask about several directives at once, which makes three things matter here.
 *
 * The batch is bounded. The list of keys arrives from the browser, so its length is whatever the
 * request carried; an unbounded list would let one request describe an arbitrary number of
 * references, each of which reads configuration. The overflow is reported rather than dropped, so a
 * caller can tell a short answer from a complete one and ask again for the rest.
 *
 * One bad key does not cost the others. A key the grammar refuses is answered with a block saying so
 * and the rest of the batch is described as usual: a single unreadable directive in a template must
 * not leave the panel with nothing to say about the ninety-nine beside it.
 *
 * And the context that says which template is being described is cleared whatever happens. It is
 * request-scoped state read by a source of knowledge that cannot answer without it, and a template
 * identifier left behind by a failed batch would not make the next one fail - it would make it answer
 * confidently about the wrong template.
 */
class ReferenceBatchDescriber implements ReferenceBatchDescriberInterface
{
    /**
     * How many references one request may ask about
     *
     * Anything beyond it is reported as left out rather than described, because describing an
     * unbounded list would read configuration once per reference on behalf of whatever the request
     * happened to carry.
     */
    private const MAX_REFERENCES = 200;

    /**
     * @param DirectiveReferenceParserInterface $referenceParser
     * @param VariableKnowledgeRegistryInterface $knowledgeRegistry
     * @param ReferenceValueResolverInterface $valueResolver
     * @param ModifierRegistryInterface $modifierRegistry
     * @param DescribeContextInterface $describeContext
     * @param KnowledgeSerializerInterface $serializer
     */
    public function __construct(
        private readonly DirectiveReferenceParserInterface $referenceParser,
        private readonly VariableKnowledgeRegistryInterface $knowledgeRegistry,
        private readonly ReferenceValueResolverInterface $valueResolver,
        private readonly ModifierRegistryInterface $modifierRegistry,
        private readonly DescribeContextInterface $describeContext,
        private readonly KnowledgeSerializerInterface $serializer
    ) {
    }

    /**
     * @inheritDoc
     */
    public function describe(array $references, string $templateId, int $storeId): array
    {
        try {
            // Stated inside the guarded block, not before it, so that the clearing below covers it
            // however it went. A template identifier left standing is not a failure that shows: the
            // next batch would be described against it and answer confidently about another template.
            $this->describeContext->set($templateId, $storeId);

            $entries = [];

            foreach (array_slice($references, 0, self::MAX_REFERENCES) as $reference) {
                $entries[$reference] = $this->describeOne($reference, $storeId, $templateId);
            }

            return [
                'truncated' => count($references) > self::MAX_REFERENCES,
                'entries' => $entries,
                // The same for every batch. It is sent with each answer rather than from an endpoint
                // of its own so that a panel opened on the first directive an administrator clicks
                // already knows the vocabulary, without a second round trip.
                'modifiers' => $this->serializer->serializeModifiers($this->modifierRegistry->getAll()),
            ];
        } finally {
            $this->describeContext->clear();
        }
    }

    /**
     * Describe one reference, or say plainly that its key could not be read
     *
     * @param string $reference Canonical reference string as the browser sent it
     * @param int $storeId Store view the description is asked for
     * @param string $templateId Template the reference was found in
     * @return array<string, mixed>
     */
    private function describeOne(string $reference, int $storeId, string $templateId): array
    {
        try {
            $parsed = $this->referenceParser->parse($reference);
        } catch (InvalidArgumentException) {
            // Not logged. The keys arrive from a scan of a document an administrator is editing, so a
            // half-typed directive produces one of these on every keystroke; recording each would bury
            // the log without telling anybody anything the answer does not already say.
            return $this->serializer->serializeUnreadableReference($reference);
        }

        $entry = $this->knowledgeRegistry->describe($parsed, $storeId);

        return $this->serializer->serializeEntry(
            $entry,
            $this->valueResolver->resolve($entry, $storeId, $templateId)
        );
    }
}
