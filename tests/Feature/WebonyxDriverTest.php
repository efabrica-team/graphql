<?php

namespace Tests\Feature;

use Efabrica\GraphQL\Drivers\WebonyxDriver;
use Efabrica\GraphQL\Exceptions\ResolverException;
use Efabrica\GraphQL\Helpers\AdditionalResponseData;
use Efabrica\GraphQL\Resolvers\ResolverInterface;
use Efabrica\GraphQL\Schema\Definition\Fields\Field;
use Efabrica\GraphQL\Schema\Definition\ResolveInfo;
use Efabrica\GraphQL\Schema\Definition\Schema;
use Efabrica\GraphQL\Schema\Definition\Types\ObjectType;
use Efabrica\GraphQL\Schema\Definition\Types\Scalar\StringType;
use Efabrica\GraphQL\Schema\Loaders\DefinitionSchemaLoader;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

class WebonyxDriverTest extends TestCase
{
    public function testResolverExceptionMessageIsReturnedToClient(): void
    {
        $driver = $this->createDriver(
            $this->createFailingSchema(new ResolverException('Item not found', 0, new RuntimeException('SQL error'))),
            new AdditionalResponseData()
        );

        $result = $driver->executeQuery('{ item }');

        $this->assertSame(['item' => null], $result['data']);
        $this->assertCount(1, $result['errors']);
        $this->assertSame('Item not found', $result['errors'][0]['message']);
        $this->assertSame(['item'], $result['errors'][0]['path']);
    }

    public function testDebugExceptionMessageIsReturnedInDebugMode(): void
    {
        $driver = $this->createDriver(
            $this->createFailingSchema(new ResolverException('Item not found', 0, new RuntimeException('SQL error'))),
            new AdditionalResponseData()
        );
        $driver->setDebug(true);

        $result = $driver->executeQuery('{ item }');

        $this->assertSame(['item' => null], $result['data']);
        $this->assertCount(1, $result['errors']);
        $this->assertSame('SQL error', $result['errors'][0]['message']);
        $this->assertSame(['item'], $result['errors'][0]['path']);
    }

    public function testResolverExceptionWithoutDebugExceptionKeepsMessageInDebugMode(): void
    {
        $driver = $this->createDriver(
            $this->createFailingSchema(new ResolverException('Item not found')),
            new AdditionalResponseData()
        );
        $driver->setDebug(true);

        $result = $driver->executeQuery('{ item }');

        $this->assertSame('Item not found', $result['errors'][0]['message']);
    }

    public function testUnsafeExceptionMessageIsHiddenFromClient(): void
    {
        $driver = $this->createDriver(
            $this->createFailingSchema(new RuntimeException('SQL error')),
            new AdditionalResponseData()
        );

        $result = $driver->executeQuery('{ item }');

        $this->assertSame('Internal server error', $result['errors'][0]['message']);
    }

    public function testAdditionalResponseDataIsMergedToResult(): void
    {
        $additionalResponseData = new AdditionalResponseData();
        $additionalResponseData->data = ['meta' => ['total' => 1]];
        $additionalResponseData->debugData = ['queries' => ['SELECT 1']];

        $driver = $this->createDriver($this->createEchoSchema(), $additionalResponseData);

        $this->assertSame([
            'data' => [
                'item' => 'value',
            ],
            'meta' => [
                'total' => 1,
            ],
        ], $driver->executeQuery('{ item }'));
    }

    public function testDebugDataIsMergedToResultInDebugMode(): void
    {
        $additionalResponseData = new AdditionalResponseData();
        $additionalResponseData->data = ['meta' => ['total' => 1]];
        $additionalResponseData->debugData = ['queries' => ['SELECT 1']];

        $driver = $this->createDriver($this->createEchoSchema(), $additionalResponseData);
        $driver->setDebug(true);

        $this->assertSame([
            'data' => [
                'item' => 'value',
            ],
            'meta' => [
                'total' => 1,
            ],
            'debug' => [
                'queries' => ['SELECT 1'],
            ],
        ], $driver->executeQuery('{ item }'));
    }

    private function createDriver(Schema $schema, AdditionalResponseData $additionalResponseData): WebonyxDriver
    {
        return new WebonyxDriver(new DefinitionSchemaLoader($schema), $additionalResponseData);
    }

    private function createEchoSchema(): Schema
    {
        return $this->createSchema(
            new class implements ResolverInterface {
                public function __invoke($parentValue, array $args, ResolveInfo $resolveInfo): string
                {
                    return 'value';
                }
            }
        );
    }

    private function createFailingSchema(Throwable $exception): Schema
    {
        return $this->createSchema(
            new class ($exception) implements ResolverInterface {
                private Throwable $exception;

                public function __construct(Throwable $exception)
                {
                    $this->exception = $exception;
                }

                public function __invoke($parentValue, array $args, ResolveInfo $resolveInfo)
                {
                    throw $this->exception;
                }
            }
        );
    }

    private function createSchema(ResolverInterface $resolver): Schema
    {
        return (new Schema())
            ->setQuery(
                (new ObjectType('Query'))
                    ->setFields([
                        (new Field('item', new StringType()))
                            ->setResolver($resolver)
                            ->setNullable(),
                    ])
            );
    }
}
