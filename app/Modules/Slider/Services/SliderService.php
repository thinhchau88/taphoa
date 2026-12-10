<?php

declare(strict_types=1);

namespace App\Modules\Slider\Services;

use App\Modules\Slider\Contracts\SliderDirectory;
use App\Modules\Slider\DTOs\SliderData;
use App\Modules\Slider\Models\Slider;
use App\Shared\Audit\AuditLogger;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

final class SliderService implements SliderDirectory
{
    public function __construct(
        private readonly BusinessTime $time,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return list<SliderData>
     */
    public function listActive(): array
    {
        $now = $this->time->now();

        return Slider::query()
            ->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Slider $s): SliderData => $this->toData($s))
            ->values()
            ->all();
    }

    /**
     * @return list<SliderData>
     */
    public function listAll(): array
    {
        return Slider::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Slider $s): SliderData => $this->toData($s))
            ->values()
            ->all();
    }

    public function find(int $sliderId): ?SliderData
    {
        $slider = Slider::query()->find($sliderId);

        return $slider === null ? null : $this->toData($slider);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, ?int $actorAdminId = null, ?string $actorName = null): SliderData
    {
        $slider = new Slider;
        $this->fill($slider, $attributes);
        $slider->save();

        $this->audit->record(
            module: 'Slider',
            action: 'slider.created',
            auditableType: 'SLIDER',
            auditableId: $slider->id,
            new: ['title' => $slider->title, 'is_active' => $slider->is_active],
            actor: $this->actor($actorAdminId, $actorName),
        );

        return $this->toData($slider);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(int $sliderId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): SliderData
    {
        $slider = Slider::query()->findOrFail($sliderId);
        $old = ['title' => $slider->title, 'is_active' => $slider->is_active, 'link_url' => $slider->link_url];
        $oldImage = $slider->image_path;

        $this->fill($slider, $attributes);
        $slider->save();

        if ($oldImage !== null && $oldImage !== $slider->image_path) {
            $this->deleteImage($oldImage);
        }

        $this->audit->record(
            module: 'Slider',
            action: 'slider.updated',
            auditableType: 'SLIDER',
            auditableId: $slider->id,
            old: $old,
            new: ['title' => $slider->title, 'is_active' => $slider->is_active, 'link_url' => $slider->link_url],
            actor: $this->actor($actorAdminId, $actorName),
        );

        return $this->toData($slider);
    }

    public function delete(int $sliderId, ?int $actorAdminId = null, ?string $actorName = null): void
    {
        $slider = Slider::query()->findOrFail($sliderId);
        $image = $slider->image_path;
        $title = $slider->title;
        $slider->delete();

        if ($image !== null) {
            $this->deleteImage($image);
        }

        $this->audit->record(
            module: 'Slider',
            action: 'slider.deleted',
            auditableType: 'SLIDER',
            auditableId: $sliderId,
            old: ['title' => $title],
            actor: $this->actor($actorAdminId, $actorName),
        );
    }

    /**
     * @param  array<string, mixed>  $a
     */
    private function fill(Slider $slider, array $a): void
    {
        $slider->title = trim((string) $a['title']);
        $slider->subtitle = $this->nullable($a['subtitle'] ?? null);
        $slider->link_url = $this->nullable($a['link_url'] ?? null);
        $slider->button_text = $this->nullable($a['button_text'] ?? null);
        $slider->sort_order = (int) ($a['sort_order'] ?? 0);
        $slider->is_active = (bool) ($a['is_active'] ?? true);
        $slider->starts_at = $a['starts_at'] ?? null;
        $slider->ends_at = $a['ends_at'] ?? null;
        if (isset($a['image_path']) && $a['image_path'] !== '') {
            $slider->image_path = (string) $a['image_path'];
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

    private function toData(Slider $s): SliderData
    {
        return new SliderData(
            id: $s->id,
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
