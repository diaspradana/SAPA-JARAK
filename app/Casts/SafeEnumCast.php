<?php

namespace App\Casts;

use BackedEnum;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class SafeEnumCast implements CastsAttributes
{
    /**
     * @param class-string<BackedEnum> $enumClass
     */
    public function __construct(private string $enumClass)
    {
        if (!enum_exists($enumClass) || !is_subclass_of($enumClass, BackedEnum::class)) {
            throw new InvalidArgumentException("{$enumClass} must be a backed enum.");
        }
    }

    public function get(Model $model, string $key, mixed $value, array $attributes): ?BackedEnum
    {
        if ($value === null) {
            return null;
        }

        $enumClass = $this->enumClass;
        if ($value instanceof BackedEnum) {
            if ($value instanceof $enumClass) {
                return $value;
            }

            $value = $value->value;
        }

        if (is_string($value) || is_int($value)) {
            $enum = $enumClass::tryFrom($value);
            if ($enum !== null) {
                return $enum;
            }
        }

        Log::warning('Unexpected enum value read from the database.', [
            'model' => $model::class,
            'attribute' => $key,
            'value' => $value,
            'enum' => $enumClass,
        ]);

        return null;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value === null) {
            return null;
        }

        $enumClass = $this->enumClass;
        if ($value instanceof BackedEnum) {
            $value = $value->value;
        }

        if (!is_string($value) && !is_int($value)) {
            throw new InvalidArgumentException("The {$key} attribute must be a backed enum or scalar value.");
        }

        $enum = $enumClass::tryFrom($value);
        if ($enum !== null) {
            return $enum->value;
        }

        Log::warning('Unexpected enum value written for a legacy-compatible attribute.', [
            'model' => $model::class,
            'attribute' => $key,
            'value' => $value,
            'enum' => $enumClass,
        ]);

        return $value;
    }
}
