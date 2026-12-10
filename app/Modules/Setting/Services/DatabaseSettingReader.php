<?php

declare(strict_types=1);

namespace App\Modules\Setting\Services;

use App\Modules\Setting\Contracts\SettingReader;
use App\Modules\Setting\Models\Setting;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Encryption\Encrypter;

final class DatabaseSettingReader implements SettingReader
{
    private const CACHE_KEY = 'settings.all';

    /** @var array<string, mixed>|null in-memory copy for the current request */
    private ?array $loaded = null;

    public function __construct(
        private readonly Cache $cache,
        private readonly Encrypter $encrypter,
    ) {}

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    public function string(string $key, string $default = ''): string
    {
        $value = $this->get($key);

        return is_scalar($value) ? (string) $value : $default;
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->get($key);

        return is_numeric($value) ? (int) $value : $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->get($key);

        return $value === null ? $default : (bool) $value;
    }

    public function group(string $group): array
    {
        $prefix = $group.'.';
        $result = [];

        foreach ($this->all() as $key => $value) {
            if (str_starts_with($key, $prefix)) {
                $result[substr($key, strlen($prefix))] = $value;
            }
        }

        return $result;
    }

    public function flush(): void
    {
        $this->loaded = null;
        $this->cache->forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, mixed>
     */
    private function all(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }

        // Raw rows are cached (encrypted values stay encrypted at rest in the cache).
        /** @var list<array{group: string, key: string, value: string|null, type: string, is_encrypted: bool}> $rows */
        $rows = $this->cache->rememberForever(self::CACHE_KEY, fn (): array => Setting::query()
            ->get(['group', 'key', 'value', 'type', 'is_encrypted'])
            ->map(fn (Setting $s): array => [
                'group' => $s->group,
                'key' => $s->key,
                'value' => $s->value,
                'type' => $s->type,
                'is_encrypted' => $s->is_encrypted,
            ])
            ->all());

        $settings = [];

        foreach ($rows as $row) {
            $settings[$row['group'].'.'.$row['key']] = $this->cast($row['value'], $row['type'], $row['is_encrypted']);
        }

        return $this->loaded = $settings;
    }

    private function cast(?string $value, string $type, bool $encrypted): mixed
    {
        if ($value === null) {
            return null;
        }

        if ($encrypted) {
            $value = (string) $this->encrypter->decrypt($value, false);
        }

        return match ($type) {
            Setting::TYPE_INT => (int) $value,
            Setting::TYPE_BOOL => in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true),
            Setting::TYPE_JSON => json_decode($value, true),
            default => $value, // STRING and DECIMAL stay strings (no floats)
        };
    }
}
