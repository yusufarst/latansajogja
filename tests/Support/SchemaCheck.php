<?php

namespace Tests\Support;

/**
 * A small JSON Schema (2020-12) checker for the contracts the frontend handoff exports (contracts/*.schema.json), so a
 * prop that drifts from its documented shape fails a test. It knows the keywords those files use and nothing else:
 * `$ref` (local `#/$defs/…`), `oneOf`, `type` (one or a list), `const`, `enum`, `pattern`, `required`, `properties`,
 * `additionalProperties` (boolean) and `items`. An unknown keyword is an error, so the subset cannot be outgrown silently.
 */
final class SchemaCheck
{
    private const KNOWN = ['$schema', '$id', '$defs', '$ref', 'title', 'description', 'oneOf', 'type', 'const', 'enum', 'pattern',
        'required', 'properties', 'additionalProperties', 'items'];

    /** @param array<string, mixed> $root */
    private function __construct(private array $root) {}

    /**
     * Every violation of the value against the schema file, as `path: message` lines; empty when it conforms.
     *
     * @return list<string>
     */
    public static function errors(string $schemaFile, mixed $value): array
    {
        $root = json_decode((string) file_get_contents($schemaFile), true, flags: JSON_THROW_ON_ERROR);

        return (new self($root))->check($root, json_decode(json_encode($value, JSON_THROW_ON_ERROR), false), '$');
    }

    /** @param array<string, mixed> $schema @return list<string> */
    private function check(array $schema, mixed $value, string $path): array
    {
        if ($unknown = array_diff(array_keys($schema), self::KNOWN)) {
            return ["{$path}: unsupported keyword ".implode(', ', $unknown)];
        }
        if (isset($schema['$ref'])) {
            $name = substr($schema['$ref'], strlen('#/$defs/'));

            return $this->check($this->root['$defs'][$name], $value, $path);
        }
        if (isset($schema['oneOf'])) {
            $matches = array_filter($schema['oneOf'], fn (array $option) => $this->check($option, $value, $path) === []);

            return count($matches) === 1 ? [] : ["{$path}: matches ".count($matches).' of the oneOf options, expected exactly 1'];
        }
        if (array_key_exists('const', $schema) && $value !== $schema['const']) {
            return ["{$path}: expected ".json_encode($schema['const'])];
        }
        if (isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            return ["{$path}: ".json_encode($value).' is not one of '.json_encode($schema['enum'])];
        }
        if (isset($schema['type']) && ! in_array(self::typeOf($value), (array) $schema['type'], true)) {
            return ["{$path}: expected ".implode('|', (array) $schema['type']).', got '.self::typeOf($value)];
        }
        if (isset($schema['pattern']) && is_string($value) && preg_match('~'.$schema['pattern'].'~u', $value) !== 1) {
            return ["{$path}: ".json_encode($value)." does not match {$schema['pattern']}"];
        }
        $errors = [];
        if ($value instanceof \stdClass) {
            $fields = get_object_vars($value);
            foreach ($schema['required'] ?? [] as $key) {
                if (! array_key_exists($key, $fields)) {
                    $errors[] = "{$path}.{$key}: required";
                }
            }
            foreach ($fields as $key => $field) {
                if (isset($schema['properties'][$key])) {
                    array_push($errors, ...$this->check($schema['properties'][$key], $field, "{$path}.{$key}"));
                } elseif (($schema['additionalProperties'] ?? true) === false) {
                    $errors[] = "{$path}.{$key}: not in the contract";
                }
            }
        }
        if (is_array($value) && isset($schema['items'])) {
            foreach ($value as $i => $item) {
                array_push($errors, ...$this->check($schema['items'], $item, "{$path}[{$i}]"));
            }
        }

        return $errors;
    }

    private static function typeOf(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            is_bool($value) => 'boolean',
            is_int($value) => 'integer',
            is_float($value) => 'number',
            is_string($value) => 'string',
            is_array($value) => 'array',
            default => 'object',
        };
    }
}
