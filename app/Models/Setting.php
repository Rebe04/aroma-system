<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'value'])]
class Setting extends Model
{
    /**
     * Request-lifetime memo of every key/value pair. Loaded once on first
     * read and invalidated whenever a value is written, so the POS and the
     * RegisterSale action can look up designated supplies without hammering
     * the table per line.
     *
     * @var array<string, string|null>|null
     */
    protected static ?array $memo = null;

    public static function get(string $key, ?string $default = null): ?string
    {
        static::$memo ??= static::query()->pluck('value', 'key')->all();

        return static::$memo[$key] ?? $default;
    }

    public static function set(string $key, ?string $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        static::$memo = null;
    }
}
