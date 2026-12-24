# 📚 Book Share — Hệ Thống Chia Sẻ & Cho Mượn Sách Vật Lý

Nền tảng web chia sẻ và cho thuê sách vật lý cộng đồng xây dựng bằng **PHP 8 + MySQLi (XAMPP)** với cơ chế phân hạng thành viên theo điểm uy tín, quản lý tồn kho sách mới/cũ, thanh toán VietQR động và bảng điều khiển quản trị chuyên sâu.

---

## ✨ Tính năng nổi bật

### Dành cho Độc giả (User)
- **Khám phá & Lọc sách nâng cao**: Tìm kiếm theo tên sách/tác giả, lọc theo thể loại, tình trạng (*Còn sách / Sách mới / Sách cũ -20%*), sắp xếp theo mới nhất, giá thuê, đánh giá sao và phân trang.
- **Chi tiết sách & Đánh giá chân thực**: Hiển thị giá trị gốc, ước tính tiền cọc theo hạng uy tín hiện tại, danh sách sách cùng thể loại và đánh giá 1–5 sao (chỉ mở cho thành viên đã/đang mượn cuốn sách đó).
- **Hệ thống Điểm Uy Tín (0–100) & Hạng Thành viên**:
  - **Hạng Vàng (80–100 điểm)**: Cọc **15%**, được mượn sách mới & cũ, tối đa **5 cuốn/đơn**.
  - **Hạng Bạc (70–79 điểm)**: Cọc **40%**, mượn sách cũ (-20%), tối đa **3 cuốn/đơn**.
  - **Hạng Đồng (50–69 điểm)**: Cọc **100%**, mượn sách cũ (-20%), tối đa **2 cuốn/đơn**.
  - **Hạn chế (< 50 điểm)**: Tạm khóa đặt mượn mới.
- **Giỏ hàng & Đặt mượn thông minh**: Tự động kiểm tra trùng lịch mượn, validate ngày lấy/trả (1–30 ngày), tính tổng phí thuê + cọc **realtime**, đặt hàng an toàn trong **Database Transaction**.
- **Trang cá nhân 5 tab**: Quản lý đơn đặt sách (xem timeline chi tiết, quét mã **VietQR**, tự hủy đơn khi đang *Chờ xác nhận*), **Danh sách yêu thích (Wishlist)**, **Nhật ký biến động điểm uy tín**, **Thông báo trong ứng dụng**, và **Cập nhật hồ sơ / Đổi mật khẩu**.

### Dành cho Quản trị viên (Admin)
- **Dashboard thống kê trực quan**: KPI tổng quan, biểu đồ doanh thu 12 tháng & tỷ lệ trạng thái đơn hàng (**Chart.js**), Top 5 sách được mượn nhiều nhất.
- **Quản lý Kho sách & Danh mục**: Thêm/Sửa/Xóa sách kèm tồn kho Mới/Cũ riêng biệt, kiểm duyệt upload ảnh an toàn, chặn xóa sách/danh mục đang có dữ liệu liên quan.
- **Quản lý Mượn/Trả & Biên bản trả sách**: Xác nhận nhận cọc, tạo mã VietQR, lập **Biên bản trả sách** (*Nguyên vẹn / Hư hại nhẹ / Mất sách*), tự động tính phí phạt quá hạn, tiền hoàn cọc, tự động cộng/trừ điểm uy tín và **In phiếu mượn/trả**.
- **Báo cáo Doanh thu & Thành viên**: Lọc theo tháng/năm, **Xuất báo cáo CSV/Excel** (UTF-8 BOM), quản lý thành viên và xem lịch sử mượn + nhật ký điểm uy tín.

### Bảo mật đã áp dụng
- Phân quyền tập trung (`requireLogin`, `requireAdmin`) cho toàn bộ khu vực quản trị.
- **Prepared Statements** trên toàn bộ truy vấn SQL chống SQL Injection.
- Băm mật khẩu chuẩn **`password_hash()` / `password_verify()`** (tự động nâng cấp mật khẩu MD5 cũ khi đăng nhập).
- **CSRF Token** bảo vệ mọi biểu mẫu `POST` và loại bỏ thao tác ghi/xóa qua `GET`.
- Escape toàn bộ dữ liệu hiển thị chống **XSS**.
- Kiểm duyệt upload ảnh theo MIME thực tế (`finfo`), giới hạn 3MB, kèm `uploads/.htaccess` chặn thực thi PHP.

---

## 🛠️ Hướng dẫn cài đặt (XAMPP)

1. Đặt mã nguồn vào thư mục `htdocs/book_sharing_system/`.
2. Khởi động **Apache** và **MySQL** trong XAMPP.
3. Import cơ sở dữ liệu từ file [`database/schema.sql`](database/schema.sql) bằng phpMyAdmin hoặc dòng lệnh:
   ```bash
   mysql --default-character-set=utf8mb4 -u root < database/schema.sql
   ```
4. Cấu hình kết nối DB trong [`config/db.php`](config/db.php) nếu mật khẩu `root` của bạn khác mặc định rỗng.
5. Truy cập ứng dụng tại: `http://localhost/book_sharing_system/`

### Tài khoản mẫu (có sẵn trong `database/schema.sql`)
| Vai trò | Tên đăng nhập | Mật khẩu | Điểm uy tín |
| :--- | :--- | :--- | :---: |
| **Admin** | `admin` | `123456` | 100 |
| **User** | `user` | `123456` | 85 |


---

## 🧪 Bộ Kiểm Thử Toàn Diện 7 Cấp Độ & Báo Cáo HTML

Dự án tích hợp sẵn bộ kịch bản kiểm thử tự động bao phủ đầy đủ 7 cấp độ kiểm thử và xuất báo cáo HTML tương tác:

| Cấp độ kiểm thử | File kịch bản | Phạm vi kiểm tra |
| :--- | :--- | :--- |
| **Unit Testing** | `tests/suites/UnitTestSuite.php` | Hàm nghiệp vụ thuần túy, định dạng tiền tệ, 4 hạng uy tín, ngày quá hạn, CSRF, UTF-8, fallback ảnh. |
| **Integration Testing** | `tests/suites/IntegrationTestSuite.php` | Kết nối 10 bảng MySQL, giới hạn điểm `[0..100]` + logs + notifications, tự nâng cấp MD5→bcrypt, quét quá hạn idempotent, khóa ngoại FK. |
| **System / E2E Testing** | `tests/suites/SystemE2ETestSuite.php` | Đăng ký/Đăng nhập, quy chế Hạng Bạc/Vàng, Wishlist, validate ngày, đặt mượn trừ kho, chặn trùng lịch, tự hủy đơn, CRUD danh mục, biên bản trả sách, đánh giá 5⭐, in phiếu & xuất CSV. |
| **Cross-browser Testing** | `tests/suites/CrossBrowserTestSuite.php` | HTML5/UTF-8/Viewport trên 4 User-Agent (Chrome, Firefox, Safari, Edge), prefix `-webkit-`, responsive breakpoints, feature detection JS, HTTP 200 tài nguyên tĩnh. |
| **Performance Testing** | `tests/suites/PerformanceTestSuite.php` | Đo Avg/P95 thời gian phản hồi, dung lượng HTML, chịu tải 15 request liên tiếp, kiểm tra Index MySQL (`EXPLAIN`). |
| **Accessibility Testing** | `tests/suites/AccessibilityTestSuite.php` | Chuẩn WCAG 2.1: `<html lang="vi">`, `<title>`, duy nhất `<h1>`, skip-link, landmark `<main>`/`<nav>`, `alt` ảnh, ARIA labels, `:focus-visible`, `prefers-reduced-motion`. |
| **Security Testing** | `tests/suites/SecurityTestSuite.php` | Chặn truy cập trái phép Admin (anon & user thường), cờ `HttpOnly`/`SameSite=Lax`, SQL Injection, Reflected XSS, CSRF, upload giả mạo PHP & `.htaccess` 403. |

### Cách chạy kiểm thử & xem báo cáo HTML
```bash
php tests/run_all.php
```
Sau khi chạy xong, mở trình duyệt xem báo cáo HTML tương tác tại:
`http://localhost/book_sharing_system/tests/reports/test-report.html`
