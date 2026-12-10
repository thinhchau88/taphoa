<?php

declare(strict_types=1);

namespace App\Modules\Slider\Services;

use App\Modules\Slider\Contracts\BannerDirectory;
use App\Modules\Slider\DTOs\BannerData;
use App\Modules\Slider\Models\Banner;
use App\Shared\Audit\AuditLogger;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

final class BannerService implements BannerDirectory
{
    public function __construct(
        private readonly BusinessTime $time,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return list<BannerData>
     */
    public function listActive(string $position): array
    {
        $now = $this->time->now();

        return Banner::query()
            ->where('position', $position)
            ->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Banner $s): BannerData => $this->toData($s))
            ->values()
            ->all();
    }

    /**
     * @return list<BannerData>
     */
    public function listAll(): array
    {
        return Banner::query()
            ->orderBy('position')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Banner $s): BannerData => $this->toData($s))
            ->values()
            ->all();
    }

    public function find(int $bannerId): ?BannerData
    {
        $banner = Banner::query()->find($bannerId);

        return $banner === null ? null : $this->toData($banner);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, ?int $actorAdminId = null, ?string $actorName = null): BannerData
    {
        $banner = new Banner;
        $this->fill($banner, $attributes);
        $banner->save();

        $this->audit->record(
            module: 'Banner',
            action: 'banner.created',
            auditableType: 'BANNER',
            auditableId: $banner->id,
            new: ['title' => $banner->title, 'is_active' => $banner->is_active],
            actor: $this->actor($actorAdminId, $actorName),
        );

        return $this->toData($banner);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(int $bannerId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): BannerData
    {
        $banner = Banner::query()->findOrFail($bannerId);
        $old = ['title' => $banner->title, 'is_active' => $banner->is_active, 'link_url' => $banner->link_url];
        $oldImage = $banner->image_path;

        $this->fill($banner, $attributes);
        $banner->save();

        if ($oldImage !== null && $oldImage !== $banner->image_path) {
            $this->deleteImage($oldImage);
        }

        $this->audit->record(
            module: 'Banner',
            action: 'banner.updated',
            auditableType: 'BANNER',
            auditableId: $banner->id,
            old: $old,
            new: ['title' => $banner->title, 'is_active' => $banner->is_active, 'link_url' => $banner->link_url],
            actor: $this->actor($actorAdminId, $actorName),
        );

        return $this->toData($banner);
    }

    public function delete(int $bannerId, ?int $actorAdminId = null, ?string $actorName = null): void
    {
        $banner = Banner::query()->findOrFail($bannerId);
        $image = $banner->image_path;
        $title = $banner->title;
        $banner->delete();

        if ($image !== null) {
            $this->deleteImage($image);
        }

        $this->audit->record(
            module: 'Banner',
            action: 'banner.deleted',
            auditableType: 'BANNER',
            auditableId: $bannerId,
            old: ['title' => $title],
            actor: $this->actor($actorAdminId, $actorName),
        );
    }

    /**
     * @param  array<string, mixed>  $a
     */
    private function fill(Banner $banner, array $a): void
    {
        $banner->position = (string) $a['position'];
        $banner->title = trim((string) $a['title']);
        $banner->subtitle = $this->nullable($a['subtitle'] ?? null);
        $banner->link_url = $this->nullable($a['link_url'] ?? null);
        $banner->button_text = $this->nullable($a['button_text'] ?? null);
        $banner->sort_order = (int) ($a['sort_order'] ?? 0);
        $banner->is_active = (bool) ($a['is_active'] ?? true);
        $banner->starts_at = $a['starts_at'] ?? null;
        $banner->ends_at = $a['ends_at'] ?? null;
        if (isset($a['image_path']) && $a['image_path'] !== '') {
            $banner->image_path = (string) $a['image_path'];
        }
    }

    private function nullable(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function deleteImage(string $path): void
    {
        Storage::disk(config('filesystems.media_disk', 'public'))->delete($path);
    }

    private function toData(Banner $s): BannerData
    {
        return new BannerData(
            id: $s->id,
            position: $s->position,
            title: $s->title,
            subtitle: $s->subtitle,
            imagePath: $s->image_path,
            linkUrl: $s->link_url,
            buttonText: $s->button_text,
            sortOrder: $s->sort_order,
            isActive: $s->is_active,
            startsAt: $s->starts_at,
            endsAt: $s->ends_at,
        );
    }

    /**
     * @return array{type: string, id?: int, name?: string|null}
     */
    private function actor(?int $adminId, ?string $name): array
    {
        return $adminId === null
            ? ['type' => AuditLogger::ACTOR_SYSTEM]
            : ['type' => AuditLogger::ACTOR_ADMIN, 'id' => $adminId, 'name' => $name];
    }
}
