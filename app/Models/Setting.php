<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/**
 * @property int $id
 * @property string $key
 * @property mixed $value
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Setting extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'key',
        'value',
    ];

    /**
     * Settings that are stored encrypted.
     *
     * @var list<string>
     */
    private const array ENCRYPTED = ['telegram_bot_token'];

    /**
     * Container key of the values loaded for the current request or job.
     */
    public const string LOADED_VALUES = 'settings.values';

    /**
     * Bootstrap the model.
     */
    protected static function booted(): void
    {
        static::saved(fn () => app()->forgetInstance(self::LOADED_VALUES));
        static::deleted(fn () => app()->forgetInstance(self::LOADED_VALUES));
    }

    /**
     * Get a setting value by key.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        /** @var Collection<string, mixed> $values */
        $values = app(self::LOADED_VALUES);

        if (! $values->has($key)) {
            return $default;
        }

        $value = $values->get($key);

        if ($value === null || ! in_array($key, self::ENCRYPTED, true)) {
            return $value;
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            Log::error("The setting {$key} cannot be decrypted. Was APP_KEY changed? Enter it again.");

            return $default;
        }
    }

    /**
     * Set a setting value by key.
     */
    public static function set(string $key, mixed $value): void
    {
        if ($value !== null && in_array($key, self::ENCRYPTED, true)) {
            $value = Crypt::encryptString($value);
        }

        static::updateOrCreate(
            ['key' => $key],
            ['value' => $value]
        );
    }

    /**
     * The timezone that expiry reminders and calendar days follow.
     */
    public static function timezone(): string
    {
        return static::get('timezone') ?? 'UTC';
    }

    /**
     * Check if registration is allowed.
     * Registration is allowed if:
     * 1. The registration_enabled setting is true, OR
     * 2. No users exist in the system (initial setup).
     */
    public static function isRegistrationAllowed(): bool
    {
        // Allow registration if no users exist (initial setup)
        if (User::count() === 0) {
            return true;
        }

        // Otherwise, check the setting (defaults to false)
        return filter_var(
            static::get('registration_enabled', false),
            FILTER_VALIDATE_BOOLEAN
        );
    }
}
