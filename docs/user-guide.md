# Hướng dẫn dành cho khách hàng

Tài liệu này dành cho khách mua hàng trên website. Đường dẫn bên dưới là địa chỉ tính từ trang chủ của cửa hàng.

## 1. Đăng ký tài khoản

1. Bấm **Đăng ký** (chân trang hoặc `/register`).
2. Điền **Họ và tên**, **Số điện thoại**, **Email** (không bắt buộc), **Mật khẩu**, **Xác nhận mật khẩu**.
3. Bấm đăng ký. Bạn được đăng nhập ngay.

Quy tắc:
- Số điện thoại và email (nếu nhập) chưa được dùng cho tài khoản khác.
- Mật khẩu từ 8 ký tự, có cả chữ và số.

## 2. Đăng nhập

1. Vào **Đăng nhập** (`/login`).
2. Nhập **Số điện thoại hoặc Email** và **Mật khẩu**. Tick **Ghi nhớ đăng nhập** nếu muốn.
3. Nhập sai quá 5 lần trong 1 phút thì bị tạm khóa, chờ khoảng 1 phút rồi thử lại.

### Quên mật khẩu
1. Ở trang đăng nhập bấm **Quên mật khẩu** (`/forgot-password`).
2. Nhập **email** của tài khoản và gửi. Hệ thống gửi liên kết đặt lại mật khẩu vào email đó.
3. Mở email, bấm liên kết, nhập mật khẩu mới (8 ký tự trở lên, có chữ và số).

> **Chưa có:** khôi phục mật khẩu bằng số điện thoại hoặc Zalo (OTP). Tài khoản đăng ký chỉ bằng số điện thoại mà không có email cần nhờ cửa hàng hỗ trợ.

## 3. Xem và tìm sản phẩm

- **Sản phẩm** (`/san-pham`) có thanh lọc bên trái: **Từ khóa**, **Danh mục**, **Thương hiệu**, **Giá từ / Giá đến**, các thuộc tính, và **Sắp xếp** (Mới nhất, Nổi bật, Giá tăng dần, Giá giảm dần). Bấm **Áp dụng bộ lọc**. Mỗi trang 12 sản phẩm.
- **Khuyến mãi** (`/khuyen-mai`) liệt kê các chương trình đang chạy.
- Trang chi tiết sản phẩm cho thấy giá theo từng đơn vị bán và số lượng còn bán được.
- Giá hiển thị phụ thuộc nhóm khách hàng của bạn (bán lẻ hoặc bán sỉ) và có thể có giá theo số lượng. Nhóm khách do cửa hàng quyết định.

## 4. Giỏ hàng

1. Bấm **Thêm vào giỏ** ở danh sách hoặc trang chi tiết. Không cần đăng nhập để thêm vào giỏ.
2. Vào **Giỏ hàng** (`/gio-hang`): đổi số lượng rồi bấm **Cập nhật**, bấm **Xóa** để bỏ một dòng, hoặc **Xóa toàn bộ giỏ**.
3. Bấm **Tiến hành thanh toán**. Nếu chưa đăng nhập, bạn được yêu cầu đăng nhập (nút **Đăng nhập để đặt hàng**); giỏ hàng được giữ lại sau khi đăng nhập.
4. Số lượng là số nguyên, tối thiểu 1. Hàng không đủ tồn kho sẽ bị từ chối khi đặt.

## 5. Đặt hàng (Thanh toán)

Trang `/thanh-toan` (cần đăng nhập) gồm 3 phần.

**1. Hình thức nhận hàng & Địa chỉ**
- **Giao hàng tận nơi**: điền **Tên người nhận**, **Số điện thoại nhận hàng**, **Địa chỉ giao hàng** (bắt buộc).
- **Nhận tại cửa hàng**: không cần địa chỉ, không tính phí giao.
- **Ghi chú đơn hàng** (tối đa 500 ký tự).

**2. Phương thức thanh toán**

| Phương thức | Khi nào hiện | Cách hoạt động |
|---|---|---|
| Thanh toán khi nhận hàng (COD) | Luôn có | Trả tiền khi nhận hàng. Cửa hàng ghi nhận khi thu tiền. |
| Chuyển khoản ngân hàng | Khi cửa hàng đã cấu hình ngân hàng | Chuyển khoản theo hướng dẫn ở mục 6 sau khi đặt. |
| Ví điện tử MoMo / ZaloPay | Chỉ khi cửa hàng đã bật và cấu hình cổng | Xem ghi chú bên dưới. |
| Mua ghi nợ | Chỉ khi cửa hàng đã duyệt công nợ cho tài khoản của bạn | Tiền được ghi vào công nợ, thanh toán sau với cửa hàng. |

**3. Mã khuyến mãi (nếu có)**: mỗi đơn dùng được **một** mã.
- Mã không áp dụng cho dòng hàng đã có giá sỉ hoặc giá theo số lượng, trừ khi chương trình cho phép cộng dồn.
- Đơn tối thiểu của mã được tính trên các dòng hàng được áp dụng.
- Số tiền giảm không vượt quá giá trị các dòng được áp dụng.
- Nếu mã không hợp lệ hoặc không đủ điều kiện, hệ thống báo lỗi và đơn chưa được tạo.

**Phí giao hàng**: cửa hàng đặt một mức phí cố định. Đơn có tạm tính đạt ngưỡng miễn phí (nếu cửa hàng đặt) thì không mất phí. Phí và tổng dự kiến hiện ở cột bên phải.

Bấm **Xác nhận đặt hàng**. Hệ thống chuyển sang trang chi tiết đơn với mã đơn (ví dụ `ON-261128-0001`). Hàng của bạn được giữ chỗ trong kho từ lúc đặt.

### Ghi chú về MoMo / ZaloPay
- Tiền chỉ được ghi nhận khi cổng thanh toán báo thành công về hệ thống cửa hàng. Việc trình duyệt quay lại website không có nghĩa là đã thanh toán.
- Đơn thanh toán qua ví phải ở trạng thái **Đã thanh toán** thì cửa hàng mới xác nhận và xử lý.
- Đơn chưa thanh toán sau khoảng 15 phút sẽ hết hạn và tự hủy.
- **Chưa có:** trang chi tiết đơn hiện chưa có nút chuyển sang trang thanh toán của ví. Nếu lựa chọn này xuất hiện nhưng bạn không thanh toán được, hãy liên hệ cửa hàng hoặc đặt lại bằng COD / chuyển khoản.

## 6. Thanh toán bằng chuyển khoản

1. Chọn **Chuyển khoản ngân hàng** và đặt hàng.
2. Ở trang chi tiết đơn, mục **Thông tin chuyển khoản** cho biết **Ngân hàng**, **Số tài khoản**, **Chủ tài khoản**, **Số tiền** còn phải trả, và **Nội dung chuyển khoản (bắt buộc)**.
3. Chuyển đúng **số tiền** và ghi đúng **nội dung** (mã gồm tiền tố của cửa hàng và mã đơn, ví dụ `THON2611280001`). Sai nội dung hoặc sai số tiền sẽ làm việc đối chiếu chậm hơn.
4. Đơn chỉ chuyển sang **Đã thanh toán** sau khi nhân viên cửa hàng đối chiếu sao kê và xác nhận đã nhận tiền, có thể mất một khoảng thời gian.

## 7. Theo dõi đơn hàng

- **Khi đã đăng nhập**: **Tài khoản** → **Đơn hàng của tôi** (`/account/orders`), bấm một đơn để xem chi tiết: trạng thái, thanh toán, sản phẩm, lịch sử thanh toán.
- **Tra cứu nhanh** (`/tra-cuu-don-hang`): nhập **Mã đơn hàng**, có thể nhập thêm **Số điện thoại**. Trang hiển thị trạng thái, tiến trình và tình trạng thanh toán.

Trạng thái đơn:

| Trạng thái | Ý nghĩa |
|---|---|
| Chờ xác nhận | Đơn mới, cửa hàng chưa xử lý. Bạn có thể tự hủy. |
| Đã xác nhận | Cửa hàng đã nhận đơn. |
| Đang xử lý | Đang chuẩn bị hàng. |
| Đang giao hàng | Hàng đã giao cho vận chuyển (chỉ có với đơn giao tận nơi). |
| Đã giao hàng | Hàng đã tới nơi. |
| Hoàn tất | Đơn kết thúc. |
| Đã hủy | Đơn bị hủy. |

Trạng thái thanh toán: Chưa thanh toán, Thanh toán một phần, Đã thanh toán, Thanh toán thất bại, Đã hoàn tiền, Hoàn tiền một phần.

## 8. Hủy đơn

1. Vào chi tiết đơn ở **Đơn hàng của tôi**.
2. Nếu đơn đang **Chờ xác nhận**, hiện ô **Lý do hủy** (không bắt buộc) và nút **Hủy đơn hàng**.
3. Từ trạng thái **Đã xác nhận** trở đi bạn không tự hủy được; hãy liên hệ cửa hàng (**Liên hệ** trên menu).

Hàng đã giữ chỗ sẽ được trả lại kho. Nếu bạn đã thanh toán, cửa hàng tạo yêu cầu hoàn tiền và xử lý thủ công.

## 9. Tài khoản của tôi

Vào **Tài khoản** (`/account`):
- **Thông tin cá nhân**: sửa Họ và tên, Số điện thoại, Email (không trùng với tài khoản khác).
- **Sổ địa chỉ giao hàng**: **Thêm địa chỉ mới** (Người nhận, Số điện thoại, Số nhà đường là bắt buộc; Phường/Xã, Quận/Huyện, Tỉnh/TP tùy chọn), đặt làm mặc định hoặc xóa địa chỉ.
- **Đổi mật khẩu** (`/account/password`): nhập mật khẩu hiện tại và mật khẩu mới (8 ký tự trở lên, có chữ và số).

## 10. Xử lý sự cố

| Tình huống | Nguyên nhân thường gặp | Cách xử lý |
|---|---|---|
| Đăng ký báo "đã tồn tại" | Số điện thoại hoặc email đã có tài khoản | Đăng nhập, hoặc dùng **Quên mật khẩu** (qua email) |
| Đăng nhập báo sai nhiều lần rồi bị chặn | Quá 5 lần/phút | Chờ khoảng 1 phút |
| Không nhận được email đặt lại mật khẩu | Sai email, thư vào mục spam, hoặc cửa hàng chưa cấu hình gửi mail | Kiểm tra spam; liên hệ cửa hàng |
| Không thấy lựa chọn chuyển khoản / MoMo / ZaloPay / ghi nợ | Cửa hàng chưa bật, hoặc tài khoản chưa được duyệt công nợ | Chọn COD hoặc liên hệ cửa hàng |
| Đặt hàng báo không đủ hàng | Tồn kho khả dụng ít hơn số lượng chọn | Giảm số lượng hoặc đổi đơn vị bán |
| Mã khuyến mãi bị từ chối | Hết hạn, hết lượt, không đủ đơn tối thiểu, hoặc dòng hàng không thuộc diện áp dụng (ví dụ giá sỉ) | Kiểm tra điều kiện ở trang **Khuyến mãi** |
| Đã chuyển khoản nhưng đơn vẫn "Chưa thanh toán" | Chờ nhân viên đối chiếu, hoặc sai nội dung chuyển khoản | Chờ; nếu quá lâu liên hệ cửa hàng kèm mã đơn và ảnh chuyển khoản |
| Không thấy nút Hủy đơn | Đơn đã qua trạng thái Chờ xác nhận | Liên hệ cửa hàng |
| Tra cứu "Không tìm thấy đơn hàng" | Sai mã đơn hoặc sai số điện thoại | Nhập lại đúng mã đơn |

## 11. Chưa có

- Đổi/trả hàng trực tuyến (website chỉ có trang chính sách đổi trả để đọc).
- Danh sách yêu thích, đánh giá sản phẩm.
- Tự gửi yêu cầu làm khách sỉ (nhóm khách do cửa hàng thay đổi).
- Tự trả nợ công nợ trên website (liên hệ cửa hàng để thu nợ).
- Khôi phục mật khẩu bằng OTP điện thoại / Zalo.
