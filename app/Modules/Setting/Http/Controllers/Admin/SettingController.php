<?php

declare(strict_types=1);

namespace App\Modules\Setting\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Setting\Contracts\SettingManager;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class SettingController extends Controller
{
    public function __construct(private readonly SettingManager $settings) {}

    public function index(): View
    {
        return view('admin.setting.index', ['groups' => $this->settings->listEditable()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'settings' => ['required', 'array'],
            'settings.*' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();

        $values = [];
        foreach ($data['settings'] as $id => $value) {
            $values[(int) $id] = $value;
        }

        $changed = $this->settings->update($values, $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.settings.index')->with('success', $changed > 0 ? "Đã lưu {$changed} thay đổi cài đặt." : 'Không có thay đổi nào.');
    }
}
