<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model\Author;

use Hryvinskyi\EmailTemplateEditor\Model\Author\AdminSessionAdministrator;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\DataObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AdminSessionAdministratorTest extends TestCase
{
    /**
     * A change is recorded under an administrator only when the session names them by account id and username
     *
     * @param DataObject|null $user
     * @param array{id: int, name: string}|null $expected
     * @return void
     */
    #[DataProvider('sessions')]
    public function testTheAdministratorIsTheSessionsUserWhenItNamesThemFully(?DataObject $user, ?array $expected): void
    {
        $session = $this->getMockBuilder(Session::class)->disableOriginalConstructor()
            ->addMethods(['getUser'])->getMock();
        $session->method('getUser')->willReturn($user);

        self::assertSame($expected, (new AdminSessionAdministrator($session))->current());
    }

    /**
     * @return array<string, array{DataObject|null, array{id: int, name: string}|null}>
     */
    public static function sessions(): array
    {
        return [
            'nobody signed in' => [null, null],
            'an administrator' => [new DataObject(['user_id' => '7', 'username' => 'olena']), ['id' => 7, 'name' => 'olena']],
            'an account without an id' => [new DataObject(['username' => 'olena']), null],
            'an account without a username' => [new DataObject(['user_id' => '7']), null],
        ];
    }
}
