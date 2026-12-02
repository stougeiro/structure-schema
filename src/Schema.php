<?php declare(strict_types=1);

namespace STDW\Structure\Schema;

use STDW\Contract\Structure\SchemaInterface;
use STDW\Structure\Schema\Exception\SchemaException;


final class Schema implements SchemaInterface
{
    /**
     * @var array<int, mixed>
     */
    protected const BOOL_COERCION = [0, 1, '0', '1', 'true', 'false'];


    /**
     * @var bool
     */
    protected static bool $production = true;

    /**
     * @var bool
     */
    protected bool $optional = false;

    /**
     * @var bool
     */
    protected bool $many = false;

    /**
     * @var null|array{
     *   required: array<string, string|Schema>,
     *   optional: array<string, string|Schema>,
     *   collection: array<string, true>
     * }
     */
    protected ?array $compiled = null;

    /**
     * @var array<string, string>
     */
    protected array $constCache = [];

    /**
     * @var array<string, array<int, string>>
     */
    protected array $enumCache = [];


    /**
     * Create a new schema instance.
     *
     * @param array<string, mixed> $schema
     */
    public function __construct(
        private readonly array $schema )
    { }


    /**
     * Include values in validation errors for development and testing.
     *
     * @return void
     */
    public static function development(): void
    {
        self::$production = false;
    }

    /**
     * Restore production error messages (values redacted).
     *
     * @return void
     */
    public static function production(): void
    {
        self::$production = true;
    }


    /**
     * Validate the given data against the schema.
     *
     * Returns false when the payload does not match the schema. A malformed
     * schema definition throws SchemaException instead.
     *
     * @param array<int|string, mixed> $data
     * @param null|string &$error Receives the failure message, when any.
     * @return bool
     * @throws SchemaException
     */
    public function validate(array $data, ?string &$error = null): bool
    {
        return $this->doValidate($data, $error, '');
    }

    /**
     * Mark this schema as optional. Mutates this instance.
     *
     * @return Schema
     */
    public function optional(): Schema
    {
        $this->optional = true;

        return $this;
    }

    /**
     * Mark this schema as a list of schemas. Mutates this instance.
     *
     * @return Schema
     */
    public function many(): Schema
    {
        $this->many = true;

        return $this;
    }


    /**
     * @param mixed $data
     * @param null|string &$error
     * @param string $context
     * @return bool
     * @throws SchemaException
     */
    protected function doValidate(mixed $data, ?string &$error, string $context): bool
    {
        if ( ! is_array($data)) {
            $label = $this->optional ? 'optional' : 'required';

            $error = "Invalid {$label} [{$context}]: expected [array], got [{$this->getType($data)}]";

            return false;
        }

        $this->compiled ??= $this->compile();

        $required = $this->compiled['required'];
        $optional = $this->compiled['optional'];

        /**
         * Validation: Unexpected fields
         */
        if ($diff = array_diff_key($data, $this->compiled['collection'])) {
            $where = $context === '' ? '' : " at [{$context}]";

            $error = self::$production
                ? 'Unexpected fields present'. $where .': '. count($diff)
                : 'Unexpected fields'. $where .': ['. implode(', ', array_keys($diff)) .']';

            return false;
        }

        /**
         * Required fields
         */
        foreach ($required as $key => $type) {
            if ( ! is_string($type) && $type->optional) {
                continue;
            }

            if ( ! array_key_exists($key, $data)) {
                $path = ($context === '') ? $key : "{$context}.{$key}";
                $error = "Missing required: {$path}";

                return false;
            }

            $value = $data[$key];

            if ( ! $this->validateField($key, $type, $value, $error, $context, false)) {
                return false;
            }
        }

        /**
         * Optional fields
         */
        foreach ($optional as $key => $type) {
            if ( ! is_string($type) && ! $type->optional) {
                continue;
            }

            if ( ! array_key_exists($key, $data)) {
                continue;
            }

            $value = $data[$key];

            if ( ! $this->validateField($key, $type, $value, $error, $context, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{required: array<string, string|Schema>, optional: array<string, string|Schema>, collection: array<string, true>}
     * @throws SchemaException
     */
    protected function compile(): array
    {
        $optional = [];
        $required = [];
        $collection = [];

        /**
         * @var string $key
         * @var mixed $type
         */
        foreach ($this->schema as $key => $type) {
            if (is_object($type)) {
                if ( ! $type instanceof Schema) {
                    throw new SchemaException(
                        "Invalid object [{$key}]: expected [Schema], got [". get_class($type) ."]"
                    );
                }

                $required[$key] = $type;
                $optional[$key] = $type;
                $collection[$key] = true;

                continue;
            }

            if (is_string($type)) {
                (str_ends_with($type, ':o'))
                    ? $optional[$key] = substr($type, 0, -2)
                    : $required[$key] = $type;

                $collection[$key] = true;

                continue;
            }

            throw new SchemaException(
                "Invalid type [{$key}]: expected [string|Schema], got [". get_debug_type($type) ."]"
            );
        }

        return [
            'required' => $required,
            'optional' => $optional,
            'collection' => $collection,
        ];
    }

    /**
     * @param string $key
     * @param string|Schema $type
     * @param mixed $value
     * @param null|string &$error
     * @param string $context
     * @param bool $isOptional
     * @return bool
     * @throws SchemaException
     */
    protected function validateField(
        string $key,
        string|Schema $type,
        mixed $value,
        ?string &$error,
        string $context,
        bool $isOptional ): bool
    {
        if ($isOptional && ! is_string($type) && ($value === null || $value === [])) {
            return true;
        }

        if (is_string($type)) {
            if ($this->match($type, $value)) {
                return true;
            }

            $path = ($context === '') ? $key : "{$context}.{$key}";
            $label = $isOptional ? 'optional' : 'required';
            $error = "Invalid {$label} [{$path}]: expected [{$type}], got [{$this->getType($value)}]";

            return false;
        }

        $path = ($context === '') ? $key : "{$context}.{$key}";

        if ($type->many) {
            if ( ! is_array($value) || ! array_is_list($value)) {
                $label = $isOptional ? 'optional' : 'required';
                $error = "Invalid {$label} [{$path}]: expected [list], got [{$this->getType($value)}]";

                return false;
            }

            foreach ($value as $index => $item) {
                if ( ! $type->doValidate($item, $error, "{$path}.{$index}")) {
                    return false;
                }
            }

            return true;
        }

        return $type->doValidate($value, $error, $path);
    }

    /**
     * Match the given value against the type.
     *
     * @param string $type
     * @param mixed $value
     * @return bool
     * @throws SchemaException
     */
    protected function match(string $type, mixed $value): bool
    {
        $isNullable = str_starts_with($type, '?');

        if ($isNullable) {
            $type = substr($type, 1);
        }


        if (str_starts_with($type, 'const(') && str_ends_with($type, ')')) {
            return $this->matchesOptions($value, [$this->constValue($type)], $isNullable);
        }

        if (str_starts_with($type, 'enum(') && str_ends_with($type, ')')) {
            return $this->matchesOptions($value, $this->enumOptions($type), $isNullable);
        }

        $result = match($type) {
            'null'     => is_null($value),
            'bool'     => is_bool($value) || in_array($value, self::BOOL_COERCION, true),
            'boolean'  => is_bool($value),
            'string'   => is_string($value),
            'int'      => is_int($value),
            'float'    => is_float($value),
            'number'   => is_int($value) || is_float($value),
            'numeric'  => is_numeric($value),
            'array'    => is_array($value),
            'list'     => is_array($value) && array_is_list($value),
            'object'   => is_object($value),
            'resource' => is_resource($value),
            'callable' => is_callable($value),

            default => throw new SchemaException("Unknown validation type: '{$type}'")
        };

        return $isNullable ? (is_null($value) || $result) : $result;
    }

    protected function constValue(string $type): string
    {
        if (array_key_exists($type, $this->constCache)) {
            return $this->constCache[$type];
        }

        $content = trim(substr($type, 6, -1));

        if ($content === '') {
            throw new SchemaException("Invalid const definition: '{$type}' has no value");
        }

        return $this->constCache[$type] = $content;
    }

    /**
     * @param string $type
     * @return array<int, string>
     * @throws SchemaException
     */
    protected function enumOptions(string $type): array
    {
        if (array_key_exists($type, $this->enumCache)) {
            return $this->enumCache[$type];
        }

        $content = trim(substr($type, 5, -1));

        if ($content === '') {
            throw new SchemaException("Invalid enum definition: '{$type}' has no values");
        }

        $separator = str_contains($content, '|') ? '|' : ',';
        $options = array_map('trim', explode($separator, $content));

        if (in_array('', $options, true)) {
            throw new SchemaException("Invalid enum definition: '{$type}' contains empty values");
        }

        return $this->enumCache[$type] = array_map(
            static fn (string $option): string => is_numeric($option) ? (string) $option : $option,
            $options
        );
    }

    /**
     * @param mixed $value
     * @param array<int, string> $options
     * @param bool $isNullable
     * @return bool
     */
    private function matchesOptions(mixed $value, array $options, bool $isNullable): bool
    {
        if (is_null($value)) {
            return $isNullable;
        }

        if (is_bool($value)) {
            return false;
        }

        $normalized = is_numeric($value) ? (string) $value : $value;

        return is_string($normalized) && in_array($normalized, $options, true);
    }

    /**
     * Get the type of the given value.
     *
     * @param mixed $value
     * @return string
     */
    protected function getType(mixed $value): string
    {
        $redacted = self::$production;

        return match(true) {
            is_null($value) => 'null',
            is_bool($value) => $redacted ? 'bool' : ($value ? 'true (bool)' : 'false (bool)'),
            is_string($value) => $redacted ? 'string' : "'{$value}' (string)",
            is_int($value) => $redacted ? 'int' : "{$value} (int)",
            is_float($value) => $redacted ? 'float' : "{$value} (float)",
            is_array($value) => $redacted ? 'array' : 'Array',
            is_object($value) => $redacted ? 'object' : 'Object('. get_class($value) .')',
            is_resource($value) => 'resource',

            default => gettype($value),
        };
    }
}
