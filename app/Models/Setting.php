<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Small key/value store for the admin's own settings (currency, assistant key). */
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    /** Read once per request or queued job (the 'settings' binding is scoped), not once per key. */
    public static function get(string $key, ?string $default = null): ?string
    {
        return app('settings')[$key] ?? $default;
    }

    public static function put(string $key, ?string $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
        if (app()->resolved('settings')) {
            app()->instance('settings', [$key => $value] + app('settings'));
        }
    }
}
