<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Route;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;
use Spatie\LaravelData\Attributes\MapInputName;
use Tests\TestCase;

final class RequestParameterCoverageTest extends TestCase
{
    public function testSharedParametersAndRequestPropertiesAreDocumented(): void
    {
        $spec = json_decode(file_get_contents(base_path('storage/api-docs/api-docs.json')), true, flags: JSON_THROW_ON_ERROR);
        // These inherited inputs are ignored by the upstream request builders.
        $unused = ['/users' => ['sort', 'letter'], '/top/reviews' => ['limit']];
        $checked = [];
        foreach (Route::getRoutes() as $route) {
            $path = str_replace('{episodeId}', '{episode}', preg_replace('~/\{\w+\?\}$~', '', substr($route->uri(), 2)));
            if (!isset($spec['paths'][$path]['get'])) {
                continue;
            }
            $checked[$path] = true;
            $names = [];
            foreach ($spec['paths'][$path]['get']['parameters'] ?? [] as $arg) {
                if (isset($arg['$ref'])) {
                    $arg = $spec['components']['parameters'][basename($arg['$ref'])];
                }
                self::assertNotContains($arg['name'], $names, $path);
                $names[] = $arg['name'];
            }
            $method = new ReflectionMethod(...explode('@', $route->getActionName()));
            foreach ($method->getParameters() as $arg) {
                $type = $arg->getType();
                if (!$type instanceof ReflectionNamedType || !str_starts_with($type->getName(), 'App\Dto')) {
                    continue;
                }
                $dto = new \ReflectionClass($type->getName());
                foreach ($dto->getProperties(ReflectionProperty::IS_PUBLIC) as $prop) {
                    if ($prop->isStatic()) {
                        continue;
                    }
                    $attrs = $prop->getAttributes(MapInputName::class);
                    $key = $attrs ? $attrs[0]->getArguments()[0] : $prop->getName();
                    if ($key === 'episodeId') {
                        $key = 'episode';
                    }
                    if (!in_array($key, $unused[$path] ?? [], true)) {
                        self::assertContains($key, $names, $path);
                    }
                }
            }
        }
        self::assertSame([], array_diff(array_keys($spec['paths']), array_keys($checked)));
    }
}
