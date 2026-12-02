<?php

namespace Tests\Feature;

use Efabrica\GraphQL\Drivers\WebonyxDriver;
use Efabrica\GraphQL\Helpers\AdditionalResponseData;
use Efabrica\GraphQL\Resolvers\ResolverInterface;
use Efabrica\GraphQL\Schema\Definition\Fields\Field;
use Efabrica\GraphQL\Schema\Definition\ResolveInfo;
use Efabrica\GraphQL\Schema\Definition\Schema;
use Efabrica\GraphQL\Schema\Definition\Types\ObjectType;
use Efabrica\GraphQL\Schema\Definition\Types\Scalar\StringType;
use Efabrica\GraphQL\Schema\Definition\Types\Type;
use Efabrica\GraphQL\Schema\Definition\Types\UnionType;
use Efabrica\GraphQL\Schema\Loaders\DefinitionSchemaLoader;
use PHPUnit\Framework\TestCase;

class UnionTypeTest extends TestCase
{
    private const QUERY = '{ pets { ... on Dog { name } ... on Cat { nickname } } }';

    public function testCanResolveUnionType(): void
    {
        $dog = $this->createDogType();
        $cat = $this->createCatType();

        $union = (new UnionType('Pet'))
            ->setObjectTypes([$dog, $cat])
            ->setResolveType(static function (array $value) use ($dog, $cat): Type {
                return $value['kind'] === 'dog' ? $dog : $cat;
            });

        $this->assertSame([
            'data' => [
                'pets' => [
                    ['name' => 'Rex'],
                    ['nickname' => 'Tom'],
                ],
            ],
        ], $this->createDriver($union)->executeQuery(self::QUERY));
    }

    public function testCanResolveUnionTypeWithObjectTypesCallback(): void
    {
        $dog = $this->createDogType();
        $cat = $this->createCatType();

        $union = (new UnionType('Pet'))
            ->setObjectTypes(static function () use ($dog, $cat): array {
                return [$dog, $cat];
            })
            ->setResolveType(static function (array $value) use ($dog, $cat): Type {
                return $value['kind'] === 'dog' ? $dog : $cat;
            });

        $this->assertSame([
            'data' => [
                'pets' => [
                    ['name' => 'Rex'],
                    ['nickname' => 'Tom'],
                ],
            ],
        ], $this->createDriver($union)->executeQuery(self::QUERY));
    }

    public function testResolveTypeHasToReturnObjectType(): void
    {
        $union = (new UnionType('Pet'))
            ->setObjectTypes([$this->createDogType(), $this->createCatType()])
            ->setResolveType(static function (): Type {
                return new StringType();
            });

        $driver = $this->createDriver($union);
        $driver->setDebug(true);

        $result = $driver->executeQuery(self::QUERY);

        $this->assertSame(['pets' => [null, null]], $result['data']);
        $this->assertCount(2, $result['errors']);
        $this->assertStringStartsWith(
            'Union resolveType must be instance of',
            $result['errors'][0]['extensions']['debugMessage']
        );
    }

    private function createDogType(): ObjectType
    {
        return (new ObjectType('Dog'))
            ->setFields([
                (new Field('name', new StringType()))->setNullable(),
            ]);
    }

    private function createCatType(): ObjectType
    {
        return (new ObjectType('Cat'))
            ->setFields([
                (new Field('nickname', new StringType()))->setNullable(),
            ]);
    }

    private function createDriver(UnionType $union): WebonyxDriver
    {
        $schema = (new Schema())
            ->setQuery(
                (new ObjectType('Query'))
                    ->setFields([
                        (new Field('pets', $union))
                            ->setMulti()
                            ->setMultiItemNullable()
                            ->setNullable()
                            ->setResolver(
                                new class implements ResolverInterface {
                                    public function __invoke($parentValue, array $args, ResolveInfo $resolveInfo): array
                                    {
                                        return [
                                            ['kind' => 'dog', 'name' => 'Rex'],
                                            ['kind' => 'cat', 'nickname' => 'Tom'],
                                        ];
                                    }
                                }
                            ),
                    ])
            );

        return new WebonyxDriver(new DefinitionSchemaLoader($schema), new AdditionalResponseData());
    }
}
