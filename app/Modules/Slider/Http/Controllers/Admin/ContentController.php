<?php

declare(strict_types=1);

namespace App\Modules\Slider\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Slider\Contracts\BannerDirectory;
use App\Modules\Slider\Contracts\SliderDirectory;
use App\Modules\Slider\Enums\BannerPosition;
use App\Modules\Slider\Http\Requests\ContentItemRequest;
use App\Shared\Contracts\AuthorizableAdmin;
use App\Shared\Support\BusinessTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Admin CRUD for homepage sliders and banners. */
final class ContentController extends Controller
{
    public function __construct(
        private readonly SliderDirectory $sliders,
        private readonly BannerDirectory $banners,
        private readonly BusinessTime $time,
    ) {}

    public function sliderIndex(): View
    {
        return view('admin.slider.index', ['sliders' => $this->sliders->listAll(), 'now' => $this->time->now()]);
    }

    public function sliderCreate(): View
    {
        return view('admin.slider.form', ['slider' => null]);
    }

    public function sliderStore(ContentItemRequest $request): RedirectResponse
    {
        $actor = $this->actor();
        $this->sliders->create($this->attributes($request, 'sliders'), $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.sliders.index')->with('success', 'Đã tạo slider.');
    }

    public function sliderEdit(int $sliderId): View
    {
        $slider = $this->sliders->find($sliderId);
        abort_if($slider === null, 404);

        return view('admin.slider.form', ['slider' => $slider]);
    }

    public function sliderUpdate(ContentItemRequest $request, int $sliderId): RedirectResponse
    {
        abort_if($this->sliders->find($sliderId) === null, 404);
        $actor = $this->actor();
        $this->sliders->update($sliderId, $this->attributes($request, 'sliders'), $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.sliders.index')->with('success', 'Đã cập nhật slider.');
    }

    public function sliderDestroy(int $sliderId): RedirectResponse
    {
        abort_if($this->sliders->find($sliderId) === null, 404);
        $actor = $this->actor();
        $this->sliders->delete($sliderId, $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.sliders.index')->with('success', 'Đã xóa slider.');
    }

    public function bannerIndex(): View
    {
        return view('admin.slider.banners', ['banners' => $this->banners->listAll(), 'now' => $this->time->now()]);
    }

    public function bannerCreate(): View
    {
        return view('admin.slider.banner-form', ['banner' => null, 'positions' => BannerPosition::cases()]);
    }

    public function bannerStore(ContentItemRequest $request): RedirectResponse
    {
        $actor = $this->actor();
        $this->banners->create($this->attributes($request, 'banners'), $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.banners.index')->with('success', 'Đã tạo banner.');
    }

    public function bannerEdit(int $bannerId): View
    {
        $banner = $this->banners->find($bannerId);
        abort_if($banner === null, 404);

        return view('admin.slider.banner-form', ['banner' => $banner, 'positions' => BannerPosition::cases()]);
    }

    public function bannerUpdate(ContentItemRequest $request, int $bannerId): RedirectResponse
    {
        abort_if($this->banners->find($bannerId) === null, 404);
        $actor = $this->actor();
        $this->banners->update($bannerId, $this->attributes($request, 'banners'), $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.banners.index')->with('success', 'Đã cập nhật banner.');
    }

    public function bannerDestroy(int $bannerId): RedirectResponse
    {
        abort_if($this->banners->find($bannerId) === null, 404);
        $actor = $this->actor();
        $this->banners->delete($bannerId, $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.banners.index')->with('success', 'Đã xóa banner.');
    }

    /**
     * Converts the validated form into service attributes: display-timezone dates become UTC and the image is stored.
     *
     * @return array<string, mixed>
     */
    private function attributes(ContentItemRequest $request, string $directory): array
    {
        $data = $request->validated();
        unset($data['image']);

        $data['is_active'] = $request->boolean('is_active');
        $data['starts_at'] = ! empty($data['starts_at']) ? $this->time->fromDisplay((string) $data['starts_at']) : null;
        $data['ends_at'] = ! empty($data['ends_at']) ? $this->time->fromDisplay((string) $data['ends_at']) : null;

        if ($request->hasFile('image')) {
            $stored = $request->file('image')?->store($directory, config('filesystems.media_disk', 'public'));
            $data['image_path'] = $stored ?: null;
        }

        return $data;
    }

    private function actor(): AuthorizableAdmin
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();

        return $actor;
    }
}
