<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Model\DraftLastEditor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Whether an author is the last editor a draft records
 *
 * The author is the draft's last editor only when the admin id and the name both match, a missing admin id included;
 * no author matches only a draft that records no last editor at all.
 */
class DraftLastEditorTest extends TestCase
{
    /**
     * @param array{id:int|null,name:string}|null $author
     * @param array{int|null, string|null} $lastEditor Admin id and name the draft records as its last editor
     * @param bool $expected
     * @return void
     */
    #[DataProvider('lastEditors')]
    public function testAnAuthorIsTheLastEditorOnlyWhenTheIdAndTheNameBothMatch(
        ?array $author,
        array $lastEditor,
        bool $expected
    ): void {
        $draft = $this->createStub(TemplateOverrideInterface::class);
        $draft->method('getLastEditedByUserId')->willReturn($lastEditor[0]);
        $draft->method('getLastEditedByUsername')->willReturn($lastEditor[1]);

        self::assertSame($expected, (new DraftLastEditor())->isLastEditedBy($draft, $author));
    }

    /**
     * @return array<string, array{array{id:int|null,name:string}|null, array{int|null, string|null}, bool}>
     */
    public static function lastEditors(): array
    {
        $author = ['id' => 3, 'name' => 'jane.doe (client)'];

        return [
            'the author edited the draft last' => [$author, [3, 'jane.doe (client)'], true],
            'another admin id under the author\'s name' => [$author, [8, 'jane.doe (client)'], false],
            'the author\'s admin id under another name' => [$author, [3, 'jane.doe'], false],
            'no author, and the draft records no last editor' => [null, [null, null], true],
            'no author, and the draft records a last editor' => [null, [3, 'jane.doe (client)'], false],
        ];
    }
}
