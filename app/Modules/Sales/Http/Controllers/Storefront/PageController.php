<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

final class PageController extends Controller
{
    public function show(string $slug): View
    {
        $pages = [
            'about' => ['title' => 'Giới thiệu cửa hàng', 'content' => 'Cửa hàng tạp hóa cung cấp thực phẩm, đồ uống và nhu yếu phẩm chính hãng mỗi ngày với giá minh bạch và hạn sử dụng rõ ràng.'],
            'contact' => ['title' => 'Liên hệ', 'content' => 'Quý khách có thể liên hệ trực tiếp qua số điện thoại hoặc email hiển thị trên đầu trang để được hỗ trợ đơn hàng và giao nhận.'],
            'faq' => ['title' => 'Câu hỏi thường gặp', 'content' => 'Đơn hàng trực tuyến được giữ hàng ngay khi đặt và giao tận nơi trong ngày. Khách hàng mua sỉ có thể liên hệ quản trị viên để được xét duyệt nhóm giá sỉ.'],
            'shipping' => ['title' => 'Chính sách giao hàng', 'content' => 'Hỗ trợ giao hàng tận nơi hoặc nhận trực tiếp tại cửa hàng. Phí giao hàng được tính tự động tại trang thanh toán.'],
            'returns' => ['title' => 'Chính sách đổi trả', 'content' => 'Hỗ trợ đổi trả với sản phẩm lỗi hoặc giao sai quy cách trong thời gian quy định của cửa hàng.'],
        ];

        abort_if(! isset($pages[$slug]), 404);

        return view('storefront.pages.info', $pages[$slug]);
    }
}
