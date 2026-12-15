<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model\Knowledge;

use Hryvinskyi\EmailTemplateEditor\Api\Data\Knowledge\DirectiveReferenceInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Data\Knowledge\OriginInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Data\Knowledge\ResolvedValueInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Data\Knowledge\VariableKnowledgeInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Knowledge\ModifierRegistryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Knowledge\ReferenceValueResolverInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Knowledge\VariableKnowledgeRegistryInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Knowledge\Data\DirectiveReference;
use Hryvinskyi\EmailTemplateEditor\Model\Knowledge\Data\EditAffordance;
use Hryvinskyi\EmailTemplateEditor\Model\Knowledge\Data\ModifierDescriptor;
use Hryvinskyi\EmailTemplateEditor\Model\Knowledge\Data\Origin;
use Hryvinskyi\EmailTemplateEditor\Model\Knowledge\Data\ResolvedValue;
use Hryvinskyi\EmailTemplateEditor\Model\Knowledge\Data\VariableKnowledge;
use Hryvinskyi\EmailTemplateEditor\Model\Knowledge\DescribeContext;
use Hryvinskyi\EmailTemplateEditor\Model\Knowledge\DirectiveReferenceParser;
use Hryvinskyi\EmailTemplateEditor\Model\Knowledge\KnowledgeSerializer;
use Hryvinskyi\EmailTemplateEditor\Model\Knowledge\ReferenceBatchDescriber;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Describing a document's directives, a batch at a time.
 *
 * The parser, the serializer and the describe context are used for real rather than mocked. All three
 * are dependency-free, and the questions worth asking here - is an unreadable key really unreadable,
 * is the answer really the shape the browser reads, was the template really forgotten - stop meaning
 * anything when the thing under test is a double that was told to say yes.
 */
class ReferenceBatchDescriberTest extends TestCase
{
    private const STORE_ID = 3;

    private const TEMPLATE_ID = 'order_new';

    /**
     * The registry that describes each reference
     *
     * @var MockObject
     * @phpstan-var VariableKnowledgeRegistryInterface&MockObject
     */
    private MockObject $knowledgeRegistry;

    /**
     * The resolver of each reference's value
     *
     * @var MockObject
     * @phpstan-var ReferenceValueResolverInterface&MockObject
     */
    private MockObject $valueResolver;

    /**
     * The registry of the modifiers the answer lists
     *
     * @var MockObject
     * @phpstan-var ModifierRegistryInterface&MockObject
     */
    private MockObject $modifierRegistry;

    /**
     * The template being described, while it is
     *
     * @var DescribeContext
     */
    private DescribeContext $describeContext;

    /**
     * The references the next batch asks about
     *
     * @var list<string>
     */
    private array $references = [];

    /**
     * What the last batch answered
     *
     * @var mixed
     */
    private mixed $payload = null;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->knowledgeRegistry = $this->createMock(VariableKnowledgeRegistryInterface::class);
        $this->knowledgeRegistry->method('describe')->willReturnCallback(
            fn (DirectiveReferenceInterface $reference): VariableKnowledgeInterface => $this->entry($reference)
        );

        $this->valueResolver = $this->createMock(ReferenceValueResolverInterface::class);
        $this->valueResolver->method('resolve')->willReturn(new ResolvedValue());

        $this->modifierRegistry = $this->createMock(ModifierRegistryInterface::class);
        $this->modifierRegistry->method('getAll')->willReturn([
            new ModifierDescriptor('escape', 'Escape', 'Escapes the value.'),
        ]);

        $this->describeContext = new DescribeContext();
    }

    /**
     * @return void
     */
    public function testEveryRequestedReferenceIsAnsweredIncludingOneWhoseKeyCannotBeRead(): void
    {
        $this->references = [
            'config:general/store_information/name',
            'not a reference at all',
            'var:order.increment_id',
        ];

        $this->describeBatch();

        self::assertFalse($this->answered('truncated'));
        self::assertSame(
            [
                'config:general/store_information/name',
                'not a reference at all',
                'var:order.increment_id',
            ],
            array_keys($this->answeredList('entries'))
        );
        self::assertTrue($this->answered('entries', 'config:general/store_information/name', 'known'));
        self::assertFalse($this->answered('entries', 'not a reference at all', 'known'));
        self::assertSame(
            'not a reference at all',
            $this->answered('entries', 'not a reference at all', 'reference')
        );
    }

    /**
     * @return void
     */
    public function testTheBatchIsCappedAndTheOverflowIsReportedRatherThanDropped(): void
    {
        $references = [];

        for ($index = 1; $index <= 201; $index++) {
            $references[] = 'var:field' . $index;
        }

        $this->references = $references;

        $this->describeBatch();

        self::assertTrue($this->answered('truncated'));
        self::assertCount(200, $this->answeredList('entries'));
        self::assertArrayHasKey('var:field200', $this->answeredList('entries'));
        self::assertArrayNotHasKey('var:field201', $this->answeredList('entries'));
    }

    /**
     * @return void
     */
    public function testTheModifierVocabularyTravelsWithEveryAnswer(): void
    {
        $this->describeBatch();

        self::assertSame(
            [['name' => 'escape', 'label' => 'Escape', 'description' => 'Escapes the value.',
                'implemented' => true, 'arguments' => []]],
            $this->answered('modifiers')
        );
    }

    /**
     * @return void
     */
    public function testTheTemplateBeingDescribedIsStatedWhileDescribingAndForgottenAfterwards(): void
    {
        $seen = [];

        $registry = $this->createMock(VariableKnowledgeRegistryInterface::class);
        $registry->method('describe')->willReturnCallback(
            function (DirectiveReferenceInterface $reference) use (&$seen): VariableKnowledgeInterface {
                $seen[] = [$this->describeContext->getTemplateId(), $this->describeContext->getStoreId()];

                return $this->entry($reference);
            }
        );
        $this->knowledgeRegistry = $registry;
        $this->references = ['var:order.increment_id'];

        $this->describeBatch();

        self::assertSame([[self::TEMPLATE_ID, self::STORE_ID]], $seen);
        self::assertSame('', $this->describeContext->getTemplateId());
        self::assertSame(0, $this->describeContext->getStoreId());
    }

    /**
     * @return void
     */
    public function testTheTemplateIsForgottenEvenWhenDescribingFails(): void
    {
        $this->knowledgeRegistry = $this->createMock(VariableKnowledgeRegistryInterface::class);
        $this->knowledgeRegistry->method('describe')->willThrowException(
            new RuntimeException('No edit affordance resolver claims an origin of kind "config".')
        );
        $this->references = ['var:order.increment_id'];

        try {
            $this->describeBatch();
            self::fail('The failure reaches the caller.');
        } catch (RuntimeException) {
            // Expected: what is asserted is what was left behind.
        }

        self::assertSame('', $this->describeContext->getTemplateId());
        self::assertSame(0, $this->describeContext->getStoreId());
    }

    /**
     * @return void
     */
    public function testTheValueBlockIsTheOneTheValueReaderProduced(): void
    {
        $this->valueResolver = $this->createMock(ReferenceValueResolverInterface::class);
        $this->valueResolver->expects(self::once())
            ->method('resolve')
            ->with(self::anything(), self::STORE_ID, self::TEMPLATE_ID)
            ->willReturn(new ResolvedValue(
                true,
                true,
                'Acme Ltd',
                false,
                ResolvedValueInterface::SCOPE_STORE,
                self::STORE_ID,
                'Theitbay Store View'
            ));
        $this->references = ['config:general/store_information/name'];

        $this->describeBatch();

        self::assertSame(
            [
                'available' => true,
                'exact' => true,
                'truncated' => false,
                'scope' => 'stores',
                'scopeId' => self::STORE_ID,
                'scopeLabel' => 'Theitbay Store View',
                'preview' => 'Acme Ltd',
            ],
            $this->answered('entries', 'config:general/store_information/name', 'value')
        );
    }

    /**
     * A value of the answer, reached through the given keys
     *
     * @param string ...$path
     * @return mixed
     */
    private function answered(string ...$path): mixed
    {
        $value = $this->payload;

        foreach ($path as $key) {
            self::assertIsArray($value);
            self::assertArrayHasKey($key, $value);
            $value = $value[$key];
        }

        return $value;
    }

    /**
     * A list of the answer, or the answer itself, reached through the given keys
     *
     * @param string ...$path
     * @return array<mixed>
     */
    private function answeredList(string ...$path): array
    {
        $value = $this->answered(...$path);
        self::assertIsArray($value);

        return $value;
    }

    /**
     * Describe the references arranged, with whatever collaborators the current test has arranged
     *
     * @return void
     */
    private function describeBatch(): void
    {
        $this->payload = (new ReferenceBatchDescriber(
            new DirectiveReferenceParser(),
            $this->knowledgeRegistry,
            $this->valueResolver,
            $this->modifierRegistry,
            $this->describeContext,
            new KnowledgeSerializer()
        ))->describe($this->references, self::TEMPLATE_ID, self::STORE_ID);
    }

    /**
     * A knowledge entry standing in for whatever the base would have said
     *
     * @param DirectiveReferenceInterface $reference Reference the entry describes
     * @return VariableKnowledgeInterface
     */
    private function entry(DirectiveReferenceInterface $reference): VariableKnowledgeInterface
    {
        return new VariableKnowledge(
            $reference,
            true,
            'Store name',
            'The name of the store the message is sent from.',
            VariableKnowledgeInterface::OUTPUT_TEXT,
            new Origin(OriginInterface::KIND_CONFIG, $reference->getExpression(), 'Read from configuration.'),
            [],
            null,
            false,
            EditAffordance::link('Open Store Information', 'https://admin/config')
        );
    }
}
