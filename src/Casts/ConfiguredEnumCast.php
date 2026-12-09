<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Casts;

use BackedEnum;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Casts an attribute to the enum configured in support-tickets.enums.{name}, so
 * applications can swap in their own enum with additional cases. Values are stored
 * by backing value, and any BackedEnum with a matching value is accepted on write,
 * so assigning the package's own cases keeps working regardless of the configured enum.
 */
class ConfiguredEnumCast implements CastsAttributes
{
    /**
     * @param  class-string<BackedEnum>  $default
     */
    public function __construct(
        protected string $name,
        protected string $default,
    ) {}

    public function get(Model $model, string $key, mixed $value, array $attributes): ?BackedEnum
    {
        return $value === null ? null : $this->enum()::from($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): string|int|null
    {
        if ($value === null) {
            return null;
        }

        $value = $value instanceof BackedEnum ? $value->value : $value;

        return $this->enum()::from($value)->value;
    }

    /**
     * @return class-string<BackedEnum>
     */
    protected function enum(): string
    {
        return config("support-tickets.enums.{$this->name}", $this->default);
    }
}
