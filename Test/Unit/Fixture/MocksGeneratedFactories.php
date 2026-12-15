<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Fixture;

use PHPUnit\Framework\MockObject\MockObject;

/**
 * Mocks a factory the framework generates, whether or not it has been generated yet
 *
 * The root package autoloads generated code, so a factory that has been compiled is a real class
 * whose create() is stubbed with onlyMethods(); one that has not does not exist and only
 * addMethods() can declare it. A clean recompile flips which case applies, so it is decided here.
 */
trait MocksGeneratedFactories
{
    /**
     * @template T of object
     * @param class-string<T> $factoryClass
     * @return T&MockObject
     */
    private function generatedFactory(string $factoryClass): MockObject
    {
        $builder = $this->getMockBuilder($factoryClass)->disableOriginalConstructor();

        return method_exists($factoryClass, 'create')
            ? $builder->onlyMethods(['create'])->getMock()
            : $builder->addMethods(['create'])->getMock();
    }
}
