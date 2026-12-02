<?php declare(strict_types=1);

use STDW\Contract\Structure\StructureExceptionInterface;
use STDW\Structure\Schema\Exception\SchemaException;
use STDW\Structure\Schema\Schema;


it('reports unexpected fields with nested context', function () {
    $schema = new Schema([
        'user' => new Schema(['name' => 'string']),
    ]);

    expect($schema->validate(['user' => ['name' => 'Sidney', 'extra' => 1]], $error))
        ->toBeFalse()
        ->and($error)->toBe('Unexpected fields at [user]: [extra]');
});

it('reports missing required fields with nested context', function () {
    $schema = new Schema([
        'user' => new Schema(['name' => 'string']),
    ]);

    expect($schema->validate(['user' => []], $error))
        ->toBeFalse()
        ->and($error)->toBe('Missing required: user.name');
});

it('rejects non-schema objects as definitions', function () {
    $schema = new Schema(['x' => new stdClass()]);

    expect(fn () => $schema->validate(['x' => 'anything']))
        ->toThrow(SchemaException::class, 'Invalid object [x]: expected [Schema], got [stdClass]');
});

it('exposes SchemaException as a StructureExceptionInterface', function () {
    $schema = new Schema(['x' => 'unknown']);

    $exception = null;

    try {
        $schema->validate(['x' => 'a']);
    } catch (SchemaException $caught) {
        $exception = $caught;
    }

    expect($exception)->not->toBeNull()
        ->and($exception)->toBeInstanceOf(StructureExceptionInterface::class);
});

it('matches enum values strictly', function () {
    $schema = new Schema(['value' => 'enum(1|2)']);

    expect($schema->validate(['value' => 1]))->toBeTrue()
        ->and($schema->validate(['value' => '1']))->toBeTrue()
        ->and($schema->validate(['value' => '1e0']))->toBeFalse()
        ->and($schema->validate(['value' => true]))->toBeFalse();
});

it('restores production mode', function () {
    $schema = new Schema(['age' => 'int']);

    Schema::development();
    $schema->validate(['age' => 'x'], $error);
    expect($error)->toBe("Invalid required [age]: expected [int], got ['x' (string)]");

    Schema::production();
    $schema->validate(['age' => 'x'], $error);
    expect($error)->toBe('Invalid required [age]: expected [int], got [string]');
});

it('is safe to load the helper file more than once', function () {
    require __DIR__ .'/../../src/helper.php';

    expect(schema(['name' => 'string']))->toBeInstanceOf(Schema::class);
});

it('matches object, resource and callable types', function () {
    $resource = fopen('php://memory', 'r');

    try {
        expect((new Schema(['v' => 'resource']))->validate(['v' => $resource]))->toBeTrue();
    } finally {
        fclose($resource);
    }

    expect((new Schema(['v' => 'object']))->validate(['v' => new stdClass()]))->toBeTrue()
        ->and((new Schema(['v' => 'callable']))->validate(['v' => static fn (): null => null]))->toBeTrue();
});

it('describes resource payloads in errors', function () {
    $resource = fopen('php://memory', 'r');

    try {
        $schema = new Schema(['v' => 'int']);

        expect($schema->validate(['v' => $resource], $error))->toBeFalse()
            ->and($error)->toBe('Invalid required [v]: expected [int], got [resource]');
    } finally {
        fclose($resource);
    }
});

it('treats const as a single-item enum', function () {
    $values = [1, '1', 1.0, '1.0', '1.00', true, false, null, [], '2'];

    $const = new Schema(['v' => 'const(1)']);
    $enum = new Schema(['v' => 'enum(1)']);

    foreach ($values as $value) {
        expect($const->validate(['v' => $value]))
            ->toBe($enum->validate(['v' => $value]));
    }

    expect($const->validate(['v' => 1]))->toBeTrue()
        ->and($const->validate(['v' => '1']))->toBeTrue()
        ->and($const->validate(['v' => 1.0]))->toBeTrue()
        ->and($const->validate(['v' => '1.0']))->toBeFalse()
        ->and($const->validate(['v' => '1.00']))->toBeFalse()
        ->and($const->validate(['v' => true]))->toBeFalse();
});

it('compares decimal const values as strings', function () {
    $const = new Schema(['v' => 'const(1.00)']);
    $enum = new Schema(['v' => 'enum(1.00)']);

    expect($const->validate(['v' => '1.00']))->toBeTrue()
        ->and($const->validate(['v' => 1.0]))->toBeFalse()
        ->and($const->validate(['v' => 1]))->toBeFalse()
        ->and($enum->validate(['v' => '1.00']))->toBeTrue();
});

it('rejects empty const and enum definitions', function () {
    expect(fn () => (new Schema(['v' => 'const()']))->validate(['v' => 'x']))
        ->toThrow(SchemaException::class, "Invalid const definition: 'const()' has no value");

    expect(fn () => (new Schema(['v' => 'enum()']))->validate(['v' => 'x']))
        ->toThrow(SchemaException::class, "Invalid enum definition: 'enum()' has no values");
});
