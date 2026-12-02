<?php

namespace Tests\Unit\Schema\Definition\Types;

use Efabrica\GraphQL\Schema\Definition\Types\ObjectType;
use Efabrica\GraphQL\Schema\Definition\Types\UnionType;
use PHPUnit\Framework\TestCase;

class UnionTypeTest extends TestCase
{
    public function testObjectTypesAreIndexedByName(): void
    {
        $dog = new ObjectType('Dog');
        $cat = new ObjectType('Cat');

        $union = (new UnionType('Pet'))->setObjectTypes([$dog, $cat]);

        $this->assertSame(['Dog' => $dog, 'Cat' => $cat], $union->getObjectTypes());
    }

    public function testSetObjectTypesReplacesPreviousObjectTypes(): void
    {
        $dog = new ObjectType('Dog');
        $cat = new ObjectType('Cat');

        $union = (new UnionType('Pet'))
            ->setObjectTypes([$dog])
            ->setObjectTypes([$cat]);

        $this->assertSame(['Cat' => $cat], $union->getObjectTypes());
    }

    public function testCanAddObjectType(): void
    {
        $dog = new ObjectType('Dog');
        $cat = new ObjectType('Cat');

        $union = (new UnionType('Pet'))
            ->setObjectTypes([$dog])
            ->addObjectType($cat);

        $this->assertSame(['Dog' => $dog, 'Cat' => $cat], $union->getObjectTypes());
    }

    public function testObjectTypesCanBeLoadedLazilyByCallback(): void
    {
        $dog = new ObjectType('Dog');
        $cat = new ObjectType('Cat');
        $calls = 0;

        $union = (new UnionType('Pet'))
            ->setObjectTypes(static function () use ($dog, &$calls): array {
                $calls++;
                return [$dog];
            })
            ->addObjectType($cat);

        $this->assertSame(0, $calls);
        $this->assertSame(['Dog' => $dog, 'Cat' => $cat], $union->getObjectTypes());
        $this->assertSame(1, $calls);
    }

    public function testCanSetResolveType(): void
    {
        $dog = new ObjectType('Dog');
        $resolveType = static function () use ($dog): ObjectType {
            return $dog;
        };

        $union = (new UnionType('Pet'))->setResolveType($resolveType);

        $this->assertSame($resolveType, $union->getResolveType());
        $this->assertSame($dog, call_user_func($union->getResolveType()));
    }
}
